<?php

namespace App\Shared\Support;

use Illuminate\Http\Response;
use RuntimeException;

/**
 * Archivo CSV para Excel: UTF-8 con BOM, para que lea bien las tildes, y con
 * el separador de listas de la configuración regional (csv.separator).
 */
final class Csv
{
    private const BOM = "\u{FEFF}";

    /** Con estos caracteres al inicio, Excel toma un texto como fórmula. */
    private const FORMULA_PREFIXES = "=+-@\t\r";

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|null>>  $rows
     */
    public static function download(string $filename, array $headings, iterable $rows): Response
    {
        return new Response(self::content($headings, $rows), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|null>>  $rows
     */
    public static function content(array $headings, iterable $rows): string
    {
        $stream = fopen('php://temp', 'r+') ?: throw new RuntimeException('No se pudo preparar el CSV.');
        fwrite($stream, self::BOM);

        foreach ([$headings, ...$rows] as $row) {
            fputcsv($stream, array_map(self::cell(...), $row), (string) config('csv.separator'), '"', '', "\r\n");
        }

        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    /** Los números quedan tal cual, también los negativos; un texto que parece fórmula, como texto. */
    private static function cell(string|int|null $value): string
    {
        $value = (string) $value;
        $risky = $value !== '' && ! is_numeric($value) && str_contains(self::FORMULA_PREFIXES, $value[0]);

        return $risky ? "'{$value}" : $value;
    }
}
