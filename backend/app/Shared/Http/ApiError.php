<?php

namespace App\Shared\Http;

use Illuminate\Http\JsonResponse;

/**
 * Construye el formato de error uniforme de la API:
 * { "error": { "code": "...", "message": "...", "details": [] } }
 */
final class ApiError
{
    /**
     * @param  list<array<string, mixed>>  $details
     * @param  array<string, string>  $headers
     */
    public static function response(
        string $code,
        string $message,
        int $status,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ], $status, $headers);
    }

    /**
     * Aplana los errores de validación a una lista de { field, message }.
     *
     * @param  array<string, list<string>>  $errors
     * @return list<array{field: string, message: string}>
     */
    public static function validationDetails(array $errors): array
    {
        $details = [];

        foreach ($errors as $field => $messages) {
            foreach ($messages as $message) {
                $details[] = ['field' => $field, 'message' => $message];
            }
        }

        return $details;
    }
}
