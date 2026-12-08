<?php

namespace Tests\Feature\Clients;

use App\Modules\Clients\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/clients?search= busca por nombre o por los dígitos del teléfono.
 */
class ClientSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsUser();

        Client::factory()->create(['name' => 'Lucía Pereira', 'phone' => '+50374873341']);
        Client::factory()->create(['name' => 'Lucas Quintana', 'phone' => '+50379904507']);
        Client::factory()->create(['name' => 'Miguel Hernando', 'phone' => '+50372218519']);
    }

    public function test_finds_clients_by_partial_name_ignoring_case(): void
    {
        $this->getJson('/api/clients?search=LUC')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.*.name', ['Lucas Quintana', 'Lucía Pereira']);
    }

    public function test_finds_clients_by_name_ignoring_accents(): void
    {
        $this->getJson('/api/clients?search=lucia')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Lucía Pereira']);
    }

    public function test_finds_clients_by_phone_digits_ignoring_format(): void
    {
        $this->getJson('/api/clients?search='.urlencode('7221-8519'))
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Miguel Hernando']);

        $this->getJson('/api/clients?search='.urlencode('+503 7990'))
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Lucas Quintana']);
    }

    public function test_digits_inside_a_name_search_do_not_match_phones(): void
    {
        Client::factory()->create(['name' => 'Taller 7', 'phone' => '+50370000000']);

        $this->getJson('/api/clients?search='.urlencode('Taller 7'))
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Taller 7']);
    }

    public function test_returns_empty_page_when_nothing_matches(): void
    {
        $this->getJson('/api/clients?search=Zacarias')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_like_wildcards_are_searched_literally(): void
    {
        $this->getJson('/api/clients?search=%25')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/clients?search=_')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_empty_or_blank_search_returns_all_clients(): void
    {
        $this->getJson('/api/clients?search=')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->getJson('/api/clients?search='.urlencode('   '))
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_search_combines_with_pagination(): void
    {
        $this->getJson('/api/clients?search=luc&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.*.name', ['Lucía Pereira']);
    }

    public function test_rejects_search_longer_than_100_characters(): void
    {
        $this->getJson('/api/clients?search='.str_repeat('a', 101))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'search')
            ->assertJsonPath(
                'error.details.0.message',
                'El campo búsqueda no puede tener más de 100 caracteres.',
            );
    }
}
