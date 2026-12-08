<?php

namespace App\Modules\Clients\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Clients\Http\Requests\ListClientsRequest;
use App\Modules\Clients\Http\Requests\StoreClientRequest;
use App\Modules\Clients\Http\Requests\UpdateClientRequest;
use App\Modules\Clients\Http\Resources\ClientResource;
use App\Modules\Clients\Services\ClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Recibe las peticiones de clientes y delega en ClientService.
 */
class ClientController extends Controller
{
    public function __construct(private readonly ClientService $clients) {}

    public function index(ListClientsRequest $request): AnonymousResourceCollection
    {
        return ClientResource::collection(
            $this->clients->list($request->perPage(), $request->search()),
        );
    }

    public function store(StoreClientRequest $request): JsonResponse
    {
        return ClientResource::make($this->clients->create($request->validated()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $client): ClientResource
    {
        return ClientResource::make($this->clients->get($client));
    }

    public function update(UpdateClientRequest $request, int $client): ClientResource
    {
        return ClientResource::make($this->clients->update($client, $request->validated()));
    }

    public function destroy(int $client): Response
    {
        $this->clients->delete($client);

        return response()->noContent();
    }
}
