<?php

namespace Tests\Feature\Database;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Support\Decimal;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_users_it_creates_nothing(): void
    {
        $this->seed(ProductSeeder::class);

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_catalog_stock_comes_from_entries_by_the_first_user(): void
    {
        $first = User::factory()->create();
        User::factory()->create();

        $this->seed(ProductSeeder::class);

        $this->assertDatabaseCount('products', 10);
        foreach (Product::query()->with('movements')->get() as $product) {
            $sum = Decimal::sum($product->movements->pluck('quantity'));
            $this->assertSame($sum, $product->stock, $product->code);
        }

        $entries = StockMovement::query()->get();
        $this->assertCount(9, $entries);
        $this->assertTrue($entries->every(fn (StockMovement $m): bool => $m->type === StockMovementType::Entry
            && $m->created_by === $first->id
            && $m->reason === 'Existencia inicial'));
    }

    public function test_catalog_includes_products_at_or_below_their_minimum(): void
    {
        User::factory()->create();

        $this->seed(ProductSeeder::class);

        $atOrBelow = Product::query()->whereColumn('stock', '<=', 'min_stock')->pluck('code')->sort()->values()->all();
        $this->assertSame(['BD-4001', 'FAI-3001', 'RF-G01'], $atOrBelow);
        $this->assertSame('0.00', Product::query()->where('code', 'BD-4001')->value('stock'));
    }

    public function test_it_does_not_add_products_twice(): void
    {
        User::factory()->create();

        $this->seed(ProductSeeder::class);
        $this->seed(ProductSeeder::class);

        $this->assertDatabaseCount('products', 10);
        $this->assertDatabaseCount('stock_movements', 9);
    }
}
