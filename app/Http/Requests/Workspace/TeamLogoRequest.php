<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class TeamLogoRequest extends FormRequest
{
    /**
     * A team logo, wherever it is uploaded. Raster images only: SVG can carry
     * scripts that would run on our domain when the file is opened directly.
     *
     * @var list<string>
     */
    public const array FILE_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=128,min_height=128'];

    public function authorize(): bool
    {
        return $this->user()->can('team.settings');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', ...self::FILE_RULES],
        ];
    }
}
