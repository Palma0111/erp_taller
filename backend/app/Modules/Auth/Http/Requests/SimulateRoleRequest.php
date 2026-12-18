<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Enums\Role;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class SimulateRoleRequest extends ApiFormRequest
{
    /** Solo root, también durante una simulación, para poder pasar a otro rol. */
    public function authorize(): bool
    {
        return (bool) $this->user()->is_root;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['role' => ['required', Rule::enum(Role::class)]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['role' => 'rol'];
    }

    public function role(): Role
    {
        return Role::from($this->validated('role'));
    }
}
