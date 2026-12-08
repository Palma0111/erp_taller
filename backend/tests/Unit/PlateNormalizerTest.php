<?php

namespace Tests\Unit;

use App\Modules\Vehicles\Support\PlateNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlateNormalizerTest extends TestCase
{
    #[DataProvider('plates')]
    public function test_normalizes_plate(string $input, string $expected): void
    {
        $this->assertSame($expected, PlateNormalizer::normalize($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function plates(): array
    {
        return [
            'ya normalizada' => ['P123456', 'P123456'],
            'minúsculas' => ['p123456', 'P123456'],
            'con espacios' => ['P 123 456', 'P123456'],
            'con guiones' => ['P-123-456', 'P123456'],
            'mezcla de todo' => [' p-123 456 ', 'P123456'],
            'tabulación' => ["P\t123456", 'P123456'],
            'guiones seguidos' => ['AB--12', 'AB12'],
            'solo separadores' => [' - ', ''],
        ];
    }
}
