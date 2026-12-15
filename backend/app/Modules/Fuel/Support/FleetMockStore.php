<?php

namespace App\Modules\Fuel\Support;

use App\Modules\Fuel\Exceptions\FleetProviderUnavailableException;
use JsonException;

/**
 * Los archivos del proveedor simulado de la flota: vehicles.json y
 * drivers.json, cada uno con la forma { "data": [ ... ] }, y la marca de
 * caída. Los lee el FakeFleetProvider y los cambia el comando fleet:mock.
 *
 * Si la carpeta todavía no tiene datos, se llena con los iniciales del
 * repositorio (database/data/fleet-mock).
 */
final class FleetMockStore
{
    public const VEHICLES = 'vehicles.json';

    public const DRIVERS = 'drivers.json';

    /** Mientras exista, el proveedor simulado responde como caído. */
    public const DOWN_FLAG = 'caida.flag';

    public function __construct(
        private readonly string $path,
        private readonly string $seedPath,
    ) {}

    public static function fromConfig(): self
    {
        return new self((string) config('fleet.fake.path'), (string) config('fleet.fake.seed_path'));
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Vuelve a los datos iniciales y quita la caída. */
    public function reset(): void
    {
        if (! is_dir($this->path)) {
            mkdir($this->path, 0775, true);
        }

        foreach ([self::VEHICLES, self::DRIVERS] as $file) {
            copy($this->seedPath.DIRECTORY_SEPARATOR.$file, $this->file($file));
        }

        if (is_file($this->file(self::DOWN_FLAG))) {
            unlink($this->file(self::DOWN_FLAG));
        }
    }

    /** Llena la carpeta con los datos iniciales si le falta alguno de los dos archivos. */
    public function ensureInitialized(): void
    {
        if (! is_file($this->file(self::VEHICLES)) || ! is_file($this->file(self::DRIVERS))) {
            $this->reset();
        }
    }

    public function isDown(): bool
    {
        return is_file($this->file(self::DOWN_FLAG));
    }

    public function markDown(): void
    {
        $this->ensureInitialized();
        file_put_contents($this->file(self::DOWN_FLAG), "El proveedor simulado está caído. Quítalo con: php artisan fleet:mock reiniciar\n");
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws FleetProviderUnavailableException
     */
    public function vehicles(): array
    {
        return $this->read(self::VEHICLES);
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws FleetProviderUnavailableException
     */
    public function drivers(): array
    {
        return $this->read(self::DRIVERS);
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function saveVehicles(array $records): void
    {
        $this->write(self::VEHICLES, $records);
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function saveDrivers(array $records): void
    {
        $this->write(self::DRIVERS, $records);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function read(string $file): array
    {
        $this->ensureInitialized();

        $contents = file_get_contents($this->file($file));
        if ($contents === false) {
            throw new FleetProviderUnavailableException("no se pudo leer {$file}.");
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new FleetProviderUnavailableException("{$file} no es un JSON válido.", $e);
        }

        if (! is_array($decoded) || ! isset($decoded['data']) || ! is_array($decoded['data']) || ! array_is_list($decoded['data'])) {
            throw new FleetProviderUnavailableException("{$file} no trae la lista «data».");
        }

        // Un elemento que no es un objeto no se puede leer: queda como registro vacío,
        // que la sincronización omite por incompleto.
        return array_map(fn (mixed $record): array => is_array($record) ? $record : [], $decoded['data']);
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function write(string $file, array $records): void
    {
        $this->ensureInitialized();

        $json = json_encode(
            ['data' => array_values($records)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        file_put_contents($this->file($file), $json."\n", LOCK_EX);
    }

    private function file(string $name): string
    {
        return $this->path.DIRECTORY_SEPARATOR.$name;
    }
}
