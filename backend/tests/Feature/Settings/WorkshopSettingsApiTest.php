<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Datos del taller por la API (Issue #54).
 */
class WorkshopSettingsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Ana Admin']);
        Sanctum::actingAs($this->admin);
    }

    /**
     * @return array<string, string>
     */
    private static function fullData(): array
    {
        return [
            'trade_name' => 'Taller P&P',
            'legal_name' => 'Servicios Automotrices P&P, S.A. de C.V.',
            'nit' => '0614-123456-102-3',
            'nrc' => '123456-7',
            'economic_activity' => 'Reparación mecánica de automotores',
            'address' => 'Calle El Progreso 123, San Salvador',
            'phone' => '+50322223333',
            'email' => ' Contacto@TallerPP.test ',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data): TestResponse
    {
        return $this->putJson('/api/settings/workshop', $data);
    }

    // --- GET ----------------------------------------------------------------

    public function test_before_configuring_every_field_is_empty(): void
    {
        $data = $this->getJson('/api/settings/workshop')->assertOk()->json('data');

        $this->assertNotNull($data['updated_at']);
        unset($data['updated_at']);
        $this->assertSame([
            'trade_name' => null,
            'legal_name' => null,
            'nit' => null,
            'nrc' => null,
            'economic_activity' => null,
            'address' => null,
            'phone' => null,
            'email' => null,
            'configured' => false,
            'updated_by' => null,
        ], $data);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function roles(): array
    {
        $roles = [];
        foreach (Role::cases() as $role) {
            $roles[$role->value] = [$role->value];
        }

        return $roles;
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_settings(string $role): void
    {
        $this->save(self::fullData())->assertOk();
        Sanctum::actingAs(User::factory()->role(Role::from($role))->create());

        $this->getJson('/api/settings/workshop')
            ->assertOk()
            ->assertJsonPath('data.trade_name', 'Taller P&P')
            ->assertJsonPath('data.configured', true);
    }

    public function test_reading_requires_a_session(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/settings/workshop')->assertUnauthorized();
    }

    // --- PUT ----------------------------------------------------------------

    public function test_admin_saves_normalized_data_and_who_changed_it(): void
    {
        $this->save(self::fullData())
            ->assertOk()
            ->assertJsonPath('data.trade_name', 'Taller P&P')
            ->assertJsonPath('data.legal_name', 'Servicios Automotrices P&P, S.A. de C.V.')
            ->assertJsonPath('data.nit', '06141234561023')
            ->assertJsonPath('data.nrc', '1234567')
            ->assertJsonPath('data.economic_activity', 'Reparación mecánica de automotores')
            ->assertJsonPath('data.address', 'Calle El Progreso 123, San Salvador')
            ->assertJsonPath('data.phone', '+50322223333')
            ->assertJsonPath('data.email', 'contacto@tallerpp.test')
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.updated_by', ['id' => $this->admin->id, 'name' => 'Ana Admin']);

        $this->assertDatabaseHas('workshop_settings', ['nit' => '06141234561023', 'updated_by' => $this->admin->id]);
    }

    public function test_a_nine_digit_dui_is_accepted_as_nit(): void
    {
        $this->save([...self::fullData(), 'nit' => '01234567-8'])
            ->assertOk()
            ->assertJsonPath('data.nit', '012345678');
    }

    public function test_saving_replaces_everything_and_omitted_fields_become_empty(): void
    {
        $this->save(self::fullData())->assertOk();

        $this->save(['trade_name' => 'Taller Nuevo'])
            ->assertOk()
            ->assertJsonPath('data.trade_name', 'Taller Nuevo')
            ->assertJsonPath('data.nit', null)
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.address', null);
    }

    public function test_there_is_always_a_single_row(): void
    {
        $this->save(self::fullData())->assertOk();
        $this->save(['trade_name' => 'Otro nombre'])->assertOk();
        $this->save(self::fullData())->assertOk();

        $this->assertSame(1, DB::table('workshop_settings')->count());
    }

    public function test_a_missing_row_comes_back_empty_and_single(): void
    {
        DB::table('workshop_settings')->delete();

        $this->getJson('/api/settings/workshop')
            ->assertOk()
            ->assertJsonPath('data.configured', false);
        $this->save(self::fullData())->assertOk();

        $this->assertSame([1], DB::table('workshop_settings')->pluck('id')->all());
    }

    public function test_the_last_editor_is_recorded(): void
    {
        $this->save(self::fullData())->assertOk();

        $other = User::factory()->create(['name' => 'Beto Admin']);
        Sanctum::actingAs($other);

        $this->save(self::fullData())
            ->assertOk()
            ->assertJsonPath('data.updated_by.name', 'Beto Admin');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string|null}>
     */
    public static function invalidData(): array
    {
        return [
            'sin nombre comercial' => [['trade_name' => ''], 'trade_name', 'El campo nombre comercial es obligatorio.'],
            'nombre largo' => [['trade_name' => str_repeat('a', 151)], 'trade_name', null],
            'razón social larga' => [['legal_name' => str_repeat('a', 201)], 'legal_name', null],
            'NIT corto' => [['nit' => '0614-1234'], 'nit', 'El NIT debe tener 14 dígitos, o 9 si es un DUI.'],
            'NIT de 10 dígitos' => [['nit' => '0123456789'], 'nit', null],
            'NIT con letras' => [['nit' => '0614-12345A-102-3'], 'nit', null],
            'NRC de un dígito' => [['nrc' => '7'], 'nrc', 'El NRC debe tener de 2 a 8 dígitos.'],
            'NRC largo' => [['nrc' => '123456789'], 'nrc', null],
            'giro largo' => [['economic_activity' => str_repeat('a', 151)], 'economic_activity', null],
            'dirección larga' => [['address' => str_repeat('a', 256)], 'address', null],
            'teléfono con letras' => [['phone' => '2222-ABCD'], 'phone', 'El teléfono solo puede contener dígitos y un signo + al inicio.'],
            'correo inválido' => [['email' => 'taller@'], 'email', null],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidData')]
    public function test_validates_each_field(array $override, string $field, ?string $message): void
    {
        $response = $this->save([...self::fullData(), ...$override])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', $field);

        if ($message !== null) {
            $response->assertJsonPath('error.details.0.message', $message);
        }

        $this->getJson('/api/settings/workshop')->assertJsonPath('data.configured', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonAdminRoles(): array
    {
        return ['recepción' => ['reception'], 'mecánico' => ['mechanic'], 'encargado de inventario' => ['inventory_manager'], 'despachador' => ['fuel_dispatcher']];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_the_administrator_saves(string $role): void
    {
        Sanctum::actingAs(User::factory()->role(Role::from($role))->create());

        $this->save(self::fullData())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->getJson('/api/settings/workshop')->assertJsonPath('data.configured', false);
    }

    public function test_settings_cannot_be_created_or_deleted(): void
    {
        $this->getJson('/api/settings/workshop')->assertOk();

        $this->postJson('/api/settings/workshop', self::fullData())->assertStatus(405);
        $this->deleteJson('/api/settings/workshop')->assertStatus(405);

        $this->assertSame(1, DB::table('workshop_settings')->count());
    }
}
