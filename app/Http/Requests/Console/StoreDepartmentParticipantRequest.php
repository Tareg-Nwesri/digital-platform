<?php

namespace App\Http\Requests\Console;

use App\Domain\Access\Enums\DepartmentRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add participant" (LLD 02 §6a): an existing user by id, or a new person
 * by name and e-mail. Only the super admin may add another admin.
 */
class StoreDepartmentParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageMembers', $this->route('department'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $roles = $this->user()->isSuperAdmin()
            ? DepartmentRole::values()
            : [DepartmentRole::Member->value];

        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'name_en' => ['nullable', 'required_without:user_id', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:user_id', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::in($roles)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => __('access.invitations.invalid_role'),
        ];
    }

    public function isAdminRole(): bool
    {
        return $this->validated('role') === DepartmentRole::Admin->value;
    }
}
