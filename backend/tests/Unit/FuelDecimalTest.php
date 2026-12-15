<?php

namespace Tests\Unit;

use App\Modules\Fuel\Support\FuelDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FuelDecimalTest extends TestCase
{
    /**
     * @return iterable<string, array{string|int, string}>
     */
    public static function gallons(): iterable
    {
        yield 'rellena a 3 decimales' => ['1.5', '1.500'];
        yield 'entero' => [3, '3.000'];
        yield 'mitad exacta redondea arriba' => ['1.0005', '1.001'];
        yield 'menos de la mitad redondea abajo' => ['1.0004', '1.000'];
        yield 'negativo: la mitad se aleja del cero' => ['-1.0005', '-1.001'];
    }

    #[DataProvider('gallons')]
    public function test_gallons_have_3_decimals(string|int $value, string $expected): void
    {
        $this->assertSame($expected, FuelDecimal::gallons($value));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function money(): iterable
    {
        yield 'rellena a 4 decimales' => ['3.5', '3.5000'];
        yield 'mitad exacta redondea arriba' => ['3.81245', '3.8125'];
        yield 'menos de la mitad redondea abajo' => ['3.81244', '3.8124'];
    }

    #[DataProvider('money')]
    public function test_money_has_4_decimals(string $value, string $expected): void
    {
        $this->assertSame($expected, FuelDecimal::money($value));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function totals(): iterable
    {
        yield 'exacto' => ['10.000', '3.8125', '38.1250'];
        yield '12.345 × 3.9876 = 49.226922 redondea abajo' => ['12.345', '3.9876', '49.2269'];
        yield 'mitad exacta redondea arriba: 0.5 × 0.0001' => ['0.500', '0.0001', '0.0001'];
        yield 'negativo: la mitad se aleja del cero' => ['-0.500', '0.0001', '-0.0001'];
        yield 'galones cero' => ['0.000', '3.9876', '0.0000'];
        yield 'topes de la API, sin desbordar DECIMAL(14,4)' => ['999999.999', '9999.9999', '9999999890.0000'];
    }

    #[DataProvider('totals')]
    public function test_total_is_gallons_times_cost_with_4_decimals(string $gallons, string $cost, string $expected): void
    {
        $this->assertSame($expected, FuelDecimal::total($gallons, $cost));
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function averages(): iterable
    {
        yield 'tanque vacío: toma el costo de la entrada' => ['0.000', '0.0000', '100.000', '3.5', '3.5000'];
        yield 'tanque vacío con costo viejo: lo ignora' => ['0.000', '3.2000', '100.000', '4.0000', '4.0000'];
        yield '1000 a 3.80 y 500 a 4.10 = 3.90' => ['1000.000', '3.8000', '500.000', '4.1000', '3.9000'];
        yield '100 a 3 y 200 a 4 = 3.6666… redondea arriba' => ['100.000', '3.0000', '200.000', '4.0000', '3.6667'];
        yield 'mitad exacta redondea arriba: 1 a 1 y 1 a 1.0001' => ['1.000', '1.0000', '1.000', '1.0001', '1.0001'];
        yield 'entrada gratis baja el promedio' => ['300.000', '4.0000', '100.000', '0', '3.0000'];
    }

    #[DataProvider('averages')]
    public function test_weighted_average_cost(string $stock, string $average, string $quantity, string $cost, string $expected): void
    {
        $this->assertSame($expected, FuelDecimal::weightedAverage($stock, $average, $quantity, $cost));
    }

    public function test_readable_drops_trailing_zeros(): void
    {
        $this->assertSame('3', FuelDecimal::readable('3.000'));
        $this->assertSame('1.5', FuelDecimal::readable('1.500'));
        $this->assertSame('120', FuelDecimal::readable('120'));
    }
}
