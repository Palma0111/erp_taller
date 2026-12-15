<?php

namespace Tests\Feature\Fuel;

use Illuminate\Support\Facades\File;

/**
 * Cada prueba usa su propia carpeta temporal para la API simulada, para no
 * tocar storage/app/fleet-mock.
 */
trait UsesFleetMockFolder
{
    protected string $mockPath;

    protected function setUpFleetMockFolder(): void
    {
        $this->mockPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'erp-fleet-mock-'.bin2hex(random_bytes(6));
        config(['fleet.provider' => 'fake', 'fleet.fake.path' => $this->mockPath]);
    }

    protected function tearDownFleetMockFolder(): void
    {
        File::deleteDirectory($this->mockPath);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function mockRecords(string $file): array
    {
        return json_decode((string) file_get_contents($this->mockPath.DIRECTORY_SEPARATOR.$file), true)['data'];
    }

    /**
     * @param  list<mixed>  $records
     */
    protected function writeMockRecords(string $file, array $records): void
    {
        File::ensureDirectoryExists($this->mockPath);
        file_put_contents($this->mockPath.DIRECTORY_SEPARATOR.$file, json_encode(['data' => $records]));
    }
}
