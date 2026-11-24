<?php

namespace App\Http\Requests\Console;

use App\Http\Requests\Workspace\TeamLogoRequest as WorkspaceTeamLogoRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A team's logo, changed from the organisation console by staff who may
 * edit the team.
 */
class TeamLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('team'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', ...WorkspaceTeamLogoRequest::FILE_RULES],
        ];
    }
}
