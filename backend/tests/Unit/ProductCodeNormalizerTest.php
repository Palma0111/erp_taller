<?php

namespace Tests\Unit;

use App\Modules\Inventory\Support\ProductCodeNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductCodeNormalizerTest extends TestCase
{
    #[DataProvider('codes')]
    public function test_normalizes_code(string $input, string $expected): void
    {
        $this->assertSame($expected, ProductCodeNormalizer::normalize($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function codes(): array
    {
        return [
            'ya normalizado' => ['FIL-123', 'FIL-123'],
            'minúsculas' => ['fil-123', 'FIL-123'],
            'espacios a los lados' => ['  FIL-123  ', 'FIL-123'],
            'tabulación y salto de línea' => ["\tFIL-123\n", 'FIL-123'],
            'conserva guiones y espacios internos' => ['90915 yzzd1-a', '90915 YZZD1-A'],
            'letras con tilde' => ['ñandú-1', 'ÑANDÚ-1'],
        ];
    }
}
