<?php

namespace Tests\Unit;

use App\Shared\Support\Decimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function products(): iterable
    {
        yield '0.1 × 3, que en flotante da 0.30000000000000004' => ['0.10', '3.00', '0.30'];
        yield '1.25 × 19.99 = 24.9875 redondea arriba' => ['1.25', '19.99', '24.99'];
        yield 'mitad exacta redondea arriba: 0.5 × 0.01' => ['0.50', '0.01', '0.01'];
        yield 'menos de la mitad redondea abajo: 0.25 × 0.01' => ['0.25', '0.01', '0.00'];
        yield '2.5 × 1.01 = 2.525 redondea arriba' => ['2.50', '1.01', '2.53'];
        yield 'cantidad cero' => ['0.00', '35.50', '0.00'];
        yield 'montos máximos de las columnas, sin desbordar' => ['99999999.99', '9999999999.99', '999999999899000000.00'];
    }

    #[DataProvider('products')]
    public function test_multiply_rounds_half_up_to_two_decimals(string $a, string $b, string $expected): void
    {
        $this->assertSame($expected, Decimal::multiply($a, $b));
    }

    public function test_sum_is_exact(): void
    {
        // En flotante, 0.1 + 0.2 da 0.30000000000000004.
        $this->assertSame('0.30', Decimal::sum(['0.10', '0.20']));
        $this->assertSame('100.00', Decimal::sum(array_fill(0, 1000, '0.10')));
    }

    public function test_sum_of_nothing_is_zero(): void
    {
        $this->assertSame('0.00', Decimal::sum([]));
    }
}
