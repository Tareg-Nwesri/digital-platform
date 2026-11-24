<?php

namespace App\Http\Requests\Console;

use App\Domain\Events\Models\EventCategory;
use App\Domain\Events\Models\EventRegistration;
use App\Http\Requests\Workspace\TeamLogoRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Organisers correcting a team's entry from the public registration form.
 * The fields match RegisterTeamRequest; member counts follow the chosen
 * category.
 */
class UpdateGuestEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->registration()->event);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = $this->category();

        return [
            'category_id' => ['required', 'integer', Rule::exists('event_categories', 'id')->where('event_id', $this->registration()->event_id)],
            'team_name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'logo' => ['nullable', ...TeamLogoRequest::FILE_RULES],
            'remove_logo' => ['boolean'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'string', 'email', 'max:190'],
            'contact_phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
            'robot_name' => ['nullable', 'string', 'max:120'],
            'members' => ['required', 'array', 'min:'.($category->members_min ?? 1), 'max:'.($category->members_max ?? 10)],
            'members.*.id' => ['nullable', 'integer'],
            'members.*.name' => ['required', 'string', 'max:120'],
            'members.*.birthdate' => ['required_without:members.*.id', 'nullable', 'date', 'before:today', 'after:1900-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'category_id' => __('public.register.category'),
            'team_name' => __('public.register.team_name'),
            'city' => __('public.register.city'),
            'logo' => __('public.register.logo'),
            'contact_name' => __('public.register.contact_name'),
            'contact_email' => __('public.register.contact_email'),
            'contact_phone' => __('public.register.contact_phone'),
            'robot_name' => __('public.register.robot_name'),
            'members' => __('public.register.members'),
            'members.*.name' => __('public.register.member_name'),
            'members.*.birthdate' => __('public.register.member_birthdate'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $count = __('public.register.members_count', [
            'min' => $this->category()->members_min ?? 1,
            'max' => $this->category()->members_max ?? 10,
        ]);

        return [
            'members.min' => $count,
            'members.max' => $count,
            'contact_phone.regex' => __('public.register.phone_format'),
        ];
    }

    public function registration(): EventRegistration
    {
        /** @var EventRegistration $registration */
        $registration = $this->route('registration');

        return $registration;
    }

    private function category(): ?EventCategory
    {
        return once(fn (): ?EventCategory => EventCategory::query()
            ->whereKey($this->integer('category_id'))
            ->where('event_id', $this->registration()->event_id)
            ->first());
    }
}
