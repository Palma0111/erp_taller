<?php

namespace App\Modules\Auth\Support;

/**
 * Regla única de las contraseñas: el comando users:create, el alta de
 * usuarios, la contraseña que asigna el administrador y Mi cuenta.
 */
final class PasswordRules
{
    public const MIN_LENGTH = 8;

    public const MAX_LENGTH = 255;

    /**
     * Contraseña nueva, con su confirmación (password_confirmation).
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:'.self::MAX_LENGTH, 'confirmed'];
    }
}
