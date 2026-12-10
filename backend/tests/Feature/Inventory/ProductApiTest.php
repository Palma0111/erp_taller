<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * API del catálogo de productos (Issue #42).
 */
class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private const PRODUCT_JSON_STRUCTURE = [
        'id', 'code', 'name', 'description', 'unit', 'cost', 'price', 'min_stock', 'stock', 'low_stock',
        'is_active', 'created_at', 'updated_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsUser();
    }

    // --- GET /api/products ------------------------------------------------

    public function test_index_returns_active_products_ordered_by_name(): void
    {
        Product::factory()->create(['name' => 'Filtro de aire']);
        Product::factory()->create(['name' => 'Aceite 5W-30']);
        Product::factory()->inactive()->create(['name' => 'Bujía descontinuada']);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => self::PRODUCT_JSON_STRUCTURE],
                'links',
                'meta' => ['current_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.*.name', ['Aceite 5W-30', 'Filtro de aire']);
    }

    public function test_index_can_include_inactive_products(): void
    {
        Product::factory()->create(['name' => 'Aceite 5W-30']);
        Product::factory()->inactive()->create(['name' => 'Bujía descontinuada']);

        $this->getJson('/api/products?include_inactive=1')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Aceite 5W-30', 'Bujía descontinuada'])
            ->assertJsonPath('data.1.is_active', false);
    }

    public function test_index_filters_products_at_or_below_their_minimum(): void
    {
        $below = $this->stocked(['name' => 'A bajo mínimo', 'min_stock' => '5'], '2');
        $atMinimum = $this->stocked(['name' => 'B en el mínimo', 'min_stock' => '3'], '3');
        $this->stocked(['name' => 'C con existencia', 'min_stock' => '3'], '10');

        $this->getJson('/api/products?low_stock=1')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$below->id, $atMinimum->id])
            ->assertJsonPath('data.0.low_stock', true);

        $this->getJson('/api/products?low_stock=0')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.2.low_stock', false);
    }

    public function test_index_searches_by_code_or_name_ignoring_case_and_accents(): void
    {
        $battery = Product::factory()->create(['code' => 'BAT-001', 'name' => 'Batería 12V']);
        $filter = Product::factory()->create(['code' => 'FA-2001', 'name' => 'Filtro de aire']);
        Product::factory()->create(['code' => 'AC-5W30', 'name' => 'Aceite 5W-30']);

        $this->getJson('/api/products?search=bateria')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$battery->id]);

        $this->getJson('/api/products?search=fa-20')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$filter->id]);
    }

    public function test_index_searches_like_wildcards_as_text(): void
    {
        Product::factory()->create(['name' => 'Aceite 5W-30']);

        $this->getJson('/api/products?search=%25')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public static function invalidFilters(): iterable
    {
        yield 'bajo mínimo no booleano' => ['low_stock=si', 'low_stock'];
        yield 'incluir desactivados no booleano' => ['include_inactive=todos', 'include_inactive'];
        yield 'búsqueda demasiado larga' => ['search='.str_repeat('a', 101), 'search'];
        yield 'página cero' => ['page=0', 'page'];
    }

    #[DataProvider('invalidFilters')]
    public function test_index_rejects_invalid_filters(string $query, string $field): void
    {
        $this->assertValidationError($this->getJson("/api/products?{$query}"), $field);
    }

    // --- POST /api/products -----------------------------------------------

    public function test_store_creates_a_product_with_normalized_code_and_no_stock(): void
    {
        $this->postJson('/api/products', $this->payload(['code' => ' pf-1001 ']))
            ->assertCreated()
            ->assertJsonStructure(['data' => self::PRODUCT_JSON_STRUCTURE])
            ->assertJsonPath('data.code', 'PF-1001')
            ->assertJsonPath('data.price', '35.50')
            ->assertJsonPath('data.min_stock', '2.00')
            ->assertJsonPath('data.stock', '0.00')
            ->assertJsonPath('data.cost', '0.00')
            ->assertJsonPath('data.low_stock', true)
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('products', ['code' => 'PF-1001', 'stock' => '0.00']);
    }

    public function test_store_keeps_the_inner_spaces_of_a_manufacturer_code(): void
    {
        $this->postJson('/api/products', $this->payload(['code' => ' 90915 yzzd1 ']))
            ->assertCreated()
            ->assertJsonPath('data.code', '90915 YZZD1');
    }

    public function test_store_ignores_stock_and_cost_in_the_body(): void
    {
        $this->postJson('/api/products', $this->payload(['stock' => '50', 'cost' => '20.00']))
            ->assertCreated()
            ->assertJsonPath('data.stock', '0.00')
            ->assertJsonPath('data.cost', '0.00');

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_store_defaults_the_minimum_to_zero(): void
    {
        $payload = $this->payload();
        unset($payload['min_stock']);

        $this->postJson('/api/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.min_stock', '0.00');
    }

    public function test_store_rejects_a_repeated_code_with_its_field(): void
    {
        Product::factory()->create(['code' => 'PF-1001']);

        $this->postJson('/api/products', $this->payload(['code' => 'pf-1001']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'PRODUCT_CODE_TAKEN')
            ->assertJsonPath('error.details.0.field', 'code')
            ->assertJsonPath('error.message', 'Ya existe un producto con el código PF-1001.');

        $this->assertDatabaseCount('products', 1);
    }

    public static function invalidPayloads(): iterable
    {
        yield 'sin código' => [['code' => ''], 'code'];
        yield 'código con símbolos' => [['code' => 'PF#1001'], 'code'];
        yield 'código que termina en guion' => [['code' => 'PF1-'], 'code'];
        yield 'código con separadores seguidos' => [['code' => 'PF  1001'], 'code'];
        yield 'código demasiado largo' => [['code' => str_repeat('A', 31)], 'code'];
        yield 'sin nombre' => [['name' => ''], 'name'];
        yield 'nombre demasiado largo' => [['name' => str_repeat('a', 151)], 'name'];
        yield 'sin unidad' => [['unit' => ''], 'unit'];
        yield 'sin precio' => [['price' => null], 'price'];
        yield 'precio negativo' => [['price' => '-1'], 'price'];
        yield 'precio con 3 decimales' => [['price' => '1.005'], 'price'];
        yield 'precio fuera de la columna' => [['price' => '10000000000'], 'price'];
        yield 'mínimo negativo' => [['min_stock' => '-1'], 'min_stock'];
        yield 'activo no booleano' => [['is_active' => 'si'], 'is_active'];
    }

    #[DataProvider('invalidPayloads')]
    public function test_store_validates_the_payload(array $override, string $field): void
    {
        $this->assertValidationError($this->postJson('/api/products', $this->payload($override)), $field);
        $this->assertDatabaseCount('products', 0);
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        $this->postJson('/api/products', $this->payload(['price' => '1.005', 'code' => 'PF_1']))
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'price', 'message' => 'El precio puede tener como máximo 2 decimales.'])
            ->assertJsonFragment([
                'field' => 'code',
                'message' => 'El código solo puede contener letras y números, separados por un espacio, guion, punto o diagonal.',
            ]);
    }

    // --- GET /api/products/{id} -------------------------------------------

    public function test_show_returns_the_product(): void
    {
        $product = $this->stocked(['code' => 'PF-1001', 'min_stock' => '2'], '7.5');

        $this->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.code', 'PF-1001')
            ->assertJsonPath('data.stock', '7.50')
            ->assertJsonPath('data.low_stock', false);
    }

    public function test_show_returns_404_for_a_missing_product(): void
    {
        $this->assertProductNotFound($this->getJson('/api/products/999999'));
    }

    // --- PUT /api/products/{id} -------------------------------------------

    public function test_update_replaces_the_product_and_keeps_stock_and_cost(): void
    {
        $product = $this->stocked(['code' => 'PF-1001', 'description' => 'Delanteras'], '4', '20.00');

        $this->putJson("/api/products/{$product->id}", $this->payload([
            'code' => 'pf-1001-b',
            'name' => 'Pastillas cerámicas',
            'price' => '42.00',
            'is_active' => true,
            'stock' => '100',
            'cost' => '1.00',
        ]))
            ->assertOk()
            ->assertJsonPath('data.code', 'PF-1001-B')
            ->assertJsonPath('data.name', 'Pastillas cerámicas')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.price', '42.00')
            ->assertJsonPath('data.stock', '4.00')
            ->assertJsonPath('data.cost', '20.00');
    }

    public function test_update_can_deactivate_and_reactivate_a_product(): void
    {
        $product = Product::factory()->create();

        $this->putJson("/api/products/{$product->id}", $this->payload(['is_active' => false]))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->putJson("/api/products/{$product->id}", $this->payload(['is_active' => true]))
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_update_requires_is_active_so_omitting_it_does_not_reactivate(): void
    {
        $product = Product::factory()->inactive()->create();

        $this->assertValidationError($this->putJson("/api/products/{$product->id}", $this->payload()), 'is_active');
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_update_resets_omitted_optional_fields(): void
    {
        $product = Product::factory()->create(['description' => 'Algo', 'min_stock' => '4']);
        $payload = $this->payload(['is_active' => true]);
        unset($payload['min_stock']);

        $this->putJson("/api/products/{$product->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.min_stock', '0.00');
    }

    public function test_update_keeps_its_own_code_but_rejects_another_products_code(): void
    {
        $product = Product::factory()->create(['code' => 'PF-1001']);
        Product::factory()->create(['code' => 'PF-1002']);

        $this->putJson("/api/products/{$product->id}", $this->payload(['code' => 'PF-1001', 'is_active' => true]))
            ->assertOk();

        $this->putJson("/api/products/{$product->id}", $this->payload(['code' => 'pf-1002', 'is_active' => true]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'PRODUCT_CODE_TAKEN');

        $this->assertSame('PF-1001', $product->fresh()->code);
    }

    public function test_update_returns_404_for_a_missing_product(): void
    {
        $this->assertProductNotFound($this->putJson('/api/products/999999', $this->payload(['is_active' => true])));
    }

    // --- Sin DELETE ni sesión ---------------------------------------------

    public function test_products_cannot_be_deleted(): void
    {
        $product = Product::factory()->create();

        $this->deleteJson("/api/products/{$product->id}")
            ->assertMethodNotAllowed()
            ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');

        $this->assertModelExists($product);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function inventoryRoutes(): array
    {
        return [
            'listar productos' => ['GET', '/api/products'],
            'crear producto' => ['POST', '/api/products'],
            'ver producto' => ['GET', '/api/products/{product}'],
            'actualizar producto' => ['PUT', '/api/products/{product}'],
            'registrar entrada' => ['POST', '/api/products/{product}/entries'],
            'ajustar existencia' => ['POST', '/api/products/{product}/adjustments'],
            'ver historial' => ['GET', '/api/products/{product}/movements'],
        ];
    }

    #[DataProvider('inventoryRoutes')]
    public function test_routes_require_a_session_and_change_nothing(string $method, string $uri): void
    {
        $this->app['auth']->forgetGuards();
        $product = Product::factory()->create();
        $before = $product->fresh()->getAttributes();

        $this->json($method, str_replace('{product}', (string) $product->id, $uri), [
            ...$this->payload(['name' => 'Cambio sin sesión', 'is_active' => true]),
            'quantity' => '5',
            'unit_cost' => '1.00',
            'counted_stock' => '9',
            'reason' => 'Sin sesión',
        ])
            ->assertUnauthorized()
            ->assertExactJson([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'No autenticado.', 'details' => []],
            ]);

        $this->assertDatabaseCount('products', 1);
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseCount('stock_movements', 0);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [
            'code' => 'PF-1001',
            'name' => 'Pastillas de freno delanteras',
            'unit' => 'juego',
            'price' => '35.50',
            'min_stock' => '2',
            ...$override,
        ];
    }

    /**
     * Producto con existencia registrada como entrada, para que cuadre con su historial.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function stocked(array $attributes, string $stock, string $unitCost = '10.00'): Product
    {
        $product = Product::factory()->create($attributes);

        if (bccomp($stock, '0', 2) > 0) {
            app(StockService::class)->registerEntry($product->id, $stock, $unitCost, null, $this->user->id);
        }

        return $product->fresh();
    }

    private function assertProductNotFound(TestResponse $response): void
    {
        $response->assertNotFound()->assertJsonPath('error.code', 'PRODUCT_NOT_FOUND');
    }

    private function assertValidationError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => $field]);
    }
}
