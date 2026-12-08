<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_QUESTION = 'Contraseña (mínimo 8 caracteres)';

    /**
     * @param  array{name?: string, email?: string, password?: string, confirmation?: string}  $answers
     */
    private function runCommand(array $answers = []): PendingCommand
    {
        $password = $answers['password'] ?? 'clave-segura-1';

        return $this->artisan('users:create')
            ->expectsQuestion('Nombre', $answers['name'] ?? 'Ana Gómez')
            ->expectsQuestion('Correo electrónico', $answers['email'] ?? 'ana@taller.test')
            ->expectsQuestion(self::PASSWORD_QUESTION, $password)
            ->expectsQuestion('Repite la contraseña', $answers['confirmation'] ?? $password);
    }

    public function test_creates_user_with_hashed_password(): void
    {
        $this->runCommand(['email' => '  Ana@Taller.TEST '])
            ->expectsOutput('Usuario creado: Ana Gómez <ana@taller.test>.')
            ->assertSuccessful();

        $user = User::query()->sole();
        $this->assertSame('ana@taller.test', $user->email);
        $this->assertNotSame('clave-segura-1', $user->password);
        $this->assertTrue(Hash::check('clave-segura-1', $user->password));
    }

    public function test_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'ana@taller.test']);

        $this->runCommand(['email' => 'ANA@taller.test'])
            ->expectsOutput('Ya existe un usuario con ese correo electrónico.')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 1);
    }

    public function test_rejects_short_password(): void
    {
        $this->runCommand(['password' => 'corta'])
            ->expectsOutput('La contraseña debe tener al menos 8 caracteres.')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 0);
    }

    public function test_rejects_mismatched_confirmation(): void
    {
        $this->runCommand(['confirmation' => 'otra-clave-1'])
            ->expectsOutput('Las contraseñas no coinciden.')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 0);
    }

    public function test_rejects_missing_name_and_invalid_email(): void
    {
        $this->runCommand(['name' => '', 'email' => 'no-es-correo'])
            ->expectsOutput('El campo nombre es obligatorio.')
            ->expectsOutput('El correo electrónico no es válido.')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 0);
    }
}
