<?php

namespace App\Http\Requests\Communication;

use App\Domain\Communication\Enums\AnnouncementAudience;
use App\Domain\Communication\Models\Announcement;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The shape of an announcement. Whether the author may post to the chosen
 * audience is checked by AnnouncementService (LLD 12 §4).
 */
class AnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $announcement = $this->route('announcement');

        return $announcement instanceof Announcement
            ? $this->user()->can('update', $announcement)
            : $this->user()->can('create', Announcement::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'audience' => ['required', Rule::in(AnnouncementAudience::values())],
            'department_id' => ['nullable', 'required_if:audience,department', 'integer'],
            'team_id' => ['nullable', 'required_if:audience,team', 'integer'],
            'title_en' => ['required', 'string', 'max:160'],
            'title_ar' => ['nullable', 'string', 'max:160'],
            'body_en' => ['required', 'string', 'max:5000'],
            'body_ar' => ['nullable', 'string', 'max:5000'],
            'is_pinned' => ['boolean'],
            'send_email' => ['boolean'],
        ];
    }
}
