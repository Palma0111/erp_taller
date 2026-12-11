<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Http\Requests\ListUsersRequest;
use App\Modules\Auth\Http\Requests\SetUserPasswordRequest;
use App\Modules\Auth\Http\Requests\StoreUserRequest;
use App\Modules\Auth\Http\Requests\UpdateUserRequest;
use App\Modules\Auth\Http\Resources\ManagedUserResource;
use App\Modules\Auth\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Gestión de usuarios, solo para el administrador. No hay borrado: un
 * usuario se desactiva.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    /** Roles que se pueden asignar, con su nombre y lo que hacen. */
    public function roles(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (Role $role): array => [
            'value' => $role->value,
            'label' => $role->label(),
            'description' => $role->description(),
        ], Role::cases())]);
    }

    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        return ManagedUserResource::collection(
            $this->users->list($request->perPage(), $request->search(), $request->includeInactive()),
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->users->create(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password'),
            Role::from($request->validated('role')),
        );

        return ManagedUserResource::make($user->refresh())
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $user): ManagedUserResource
    {
        return ManagedUserResource::make($this->users->get($user));
    }

    public function update(UpdateUserRequest $request, int $user): ManagedUserResource
    {
        return ManagedUserResource::make($this->users->update($user, $request->validated(), $request->user()));
    }

    public function setPassword(SetUserPasswordRequest $request, int $user): ManagedUserResource
    {
        return ManagedUserResource::make($this->users->setPassword($user, $request->password(), $request->user()));
    }
}
