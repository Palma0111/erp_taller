<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Mi cuenta: cada usuario cambia su contraseña (Issue #53).
 */
class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const CURRENT = 'clave-actual-1';

    private const NEW = 'clave-nueva-1';

    /**
     * @param  array<string, mixed>  $override
     */
    private function change(array $override = []): TestResponse
    {
        return $this->putJson('/api/auth/password', [
            'current_password' => self::CURRENT,
            'password' => self::NEW,
            'password_confirmation' => self::NEW,
            ...$override,
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function roles(): array
    {
        return array_combine(
            array_map(fn (Role $role): string => $role->value, Role::cases()),
            array_map(fn (Role $role): array => [$role->value], Role::cases()),
        );
    }

    #[DataProvider('roles')]
    public function test_every_role_changes_the_own_password(string $role): void
    {
        $user = User::factory()->role(Role::from($role))->create(['password' => self::CURRENT]);
        Sanctum::actingAs($user);

        $this->change()->assertNoContent();

        $this->assertTrue(Hash::check(self::NEW, $user->refresh()->password));
    }

    public function test_other_sessions_of_the_user_are_closed(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT]);
        $other = User::factory()->create();
        Sanctum::actingAs($user);
        DB::table('sessions')->insert([
            ['id' => 'otra-del-usuario', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'de-otro-usuario', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->change()->assertNoContent();

        $this->assertSame(['de-otro-usuario'], DB::table('sessions')->pluck('id')->all());
    }

    public function test_wrong_current_password_is_rejected_on_its_field(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT]);
        Sanctum::actingAs($user);

        $this->change(['current_password' => 'no-es-esta'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'current_password')
            ->assertJsonPath('error.details.0.message', 'La contraseña actual no es correcta.');

        $this->assertTrue(Hash::check(self::CURRENT, $user->refresh()->password));
    }

    public function test_new_password_must_differ_from_the_current_one(): void
    {
        Sanctum::actingAs(User::factory()->create(['password' => self::CURRENT]));

        $this->change(['password' => self::CURRENT, 'password_confirmation' => self::CURRENT])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'password')
            ->assertJsonPath('error.details.0.message', 'La contraseña nueva debe ser distinta de la actual.');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidChanges(): array
    {
        return [
            'sin contraseña actual' => [['current_password' => ''], 'current_password'],
            'sin contraseña nueva' => [['password' => '', 'password_confirmation' => ''], 'password'],
            'nueva corta' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password'],
            'confirmación distinta' => [['password_confirmation' => 'otra-clave-1'], 'password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidChanges')]
    public function test_validates_the_payload(array $override, string $field): void
    {
        Sanctum::actingAs(User::factory()->create(['password' => self::CURRENT]));

        $this->change($override)
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', $field);
    }

    public function test_requires_an_active_session(): void
    {
        $this->change()->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');

        Sanctum::actingAs(User::factory()->inactive()->create(['password' => self::CURRENT]));
        $this->change()->assertUnauthorized()->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
    }
}
