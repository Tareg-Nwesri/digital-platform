<?php

namespace App\Http\Controllers\Console;

use App\Domain\Events\Enums\RegistrationSource;
use App\Domain\Events\Enums\RegistrationStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\EventCategory;
use App\Domain\Events\Models\EventRegistration;
use App\Domain\Events\Services\GuestRegistrationService;
use App\Domain\Events\Services\RegistrationService;
use App\Domain\Teams\Models\Team;
use App\Domain\Teams\Services\TeamMemberService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Console\AddEventTeamRequest;
use App\Http\Requests\Console\ApproveRegistrationRequest;
use App\Http\Requests\Console\RejectRegistrationRequest;
use App\Http\Requests\Console\UpdateGuestEntryRequest;
use App\Models\User;
use App\Support\Tables\LogoArchive;
use App\Support\Tables\TableExport;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Organiser decisions on event entries (LLD 06 §7).
 */
class EventRegistrationController extends Controller
{
    public function __construct(private readonly RegistrationService $registrations) {}

    public function store(AddEventTeamRequest $request, Event $event): RedirectResponse
    {
        $data = $request->validated();

        $registration = $this->registrations->addByOrganiser(
            $event,
            EventCategory::query()->findOrFail($data['category_id']),
            Team::query()->findOrFail($data['team_id']),
            array_map('intval', $data['member_ids']),
            (bool) ($data['as_invite'] ?? false),
            $data['override_reason'] ?? null,
            $request->user(),
        );

        return $this->done(match ($registration->status) {
            RegistrationStatus::Invited => 'team_invited',
            RegistrationStatus::Waitlisted => 'team_waitlisted',
            default => 'team_added',
        });
    }

    public function approve(ApproveRegistrationRequest $request, EventRegistration $registration): RedirectResponse
    {
        $result = $this->registrations->approve($registration, $request->validated('override_reason'), $request->user());

        return $this->done($result->status === RegistrationStatus::Waitlisted ? 'team_waitlisted' : 'approved');
    }

    public function reject(RejectRegistrationRequest $request, EventRegistration $registration): RedirectResponse
    {
        $this->registrations->reject($registration, $request->validated('reason'), $request->user());

        return $this->done('rejected');
    }

    public function update(UpdateGuestEntryRequest $request, EventRegistration $registration, GuestRegistrationService $guests): RedirectResponse
    {
        $guests->update($registration, $request->validated(), $request->user());

        return $this->done('entry_updated');
    }

    public function waitlist(Request $request, EventRegistration $registration): RedirectResponse
    {
        $this->authorize('review', $registration->event);

        $this->registrations->waitlist($registration, $request->user());

        return $this->done('team_waitlisted');
    }

    public function withdraw(Request $request, EventRegistration $registration): RedirectResponse
    {
        $this->authorize('update', $registration->event);

        $this->registrations->withdraw($registration, $request->user(), byOrganiser: true);

        return $this->done('withdrawn');
    }

    public function restore(Request $request, EventRegistration $registration): RedirectResponse
    {
        $this->authorize('review', $registration->event);

        $this->registrations->restore($registration, $request->user());

        return $this->done('restored');
    }

    /**
     * Only the super admin may delete an entry, and only from the archive.
     */
    public function destroy(Request $request, EventRegistration $registration): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $this->registrations->delete($registration, $request->user());

        return $this->done('deleted');
    }

    /**
     * The event's entries as CSV or Excel. `view` picks the active list
     * (default) or the archive; `status` and `category` narrow it like the page.
     */
    public function export(Request $request, Event $event, TeamMemberService $members): BinaryFileResponse
    {
        $this->authorize('view', $event);

        $archived = $request->query('view') === 'archived';

        $rows = $this->listed($request, $event)
            ->with(['team', 'category', 'members', 'robots'])
            ->orderBy('id')
            ->get()
            ->map(function (EventRegistration $registration) use ($members): array {
                $captain = $registration->source === RegistrationSource::Public ? $members->captain($registration->team) : null;
                $names = $registration->members_snapshot !== null
                    ? array_column($registration->members_snapshot, 'name')
                    : $registration->members->map(fn (User $member): string => (string) $member->name)->all();

                return [
                    $registration->team->name,
                    (string) $registration->category->localized('name'),
                    $registration->status->label(),
                    $registration->source->value,
                    $registration->team->location,
                    $captain?->name,
                    $captain?->phone,
                    $captain?->email,
                    implode(', ', $registration->robots->pluck('name')->all()),
                    implode(', ', $names),
                    count($names),
                    $registration->waitlist_position,
                    $registration->decision_note,
                    $registration->created_at?->toDateString(),
                ];
            })
            ->all();

        $basename = sprintf('%s-entries%s-%s', $event->slug, $archived ? '-archived' : '', now()->toDateString());

        return TableExport::download((string) $request->query('format', 'csv'), $basename, [
            'team', 'category', 'status', 'source', 'city', 'contact_name', 'contact_phone', 'contact_email',
            'robots', 'members', 'members_count', 'waitlist_position', 'decision_note', 'registered_at',
        ], $rows);
    }

    /**
     * The logos of the teams on the list on screen, as one ZIP.
     */
    public function logos(Request $request, Event $event): BinaryFileResponse
    {
        $this->authorize('view', $event);

        $teams = $this->listed($request, $event)->with('team.media')->orderBy('id')->get()->pluck('team');
        $archived = $request->query('view') === 'archived';

        return LogoArchive::download($teams, sprintf('%s-logos%s', $event->slug, $archived ? '-archived' : ''));
    }

    /**
     * The entries the page lists for the query: `view` (active or archived),
     * then the optional `status` and `category` filters.
     *
     * @return HasMany<EventRegistration, Event>
     */
    private function listed(Request $request, Event $event): HasMany
    {
        $archived = $request->query('view') === 'archived';
        $status = RegistrationStatus::tryFrom((string) $request->query('status'));
        $categoryId = $request->integer('category');

        return $event->registrations()
            ->when($archived, fn ($query) => $query->whereNotIn('status', RegistrationStatus::active()))
            ->when(! $archived, fn ($query) => $query->whereIn('status', RegistrationStatus::active()))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($categoryId > 0, fn ($query) => $query->where('category_id', $categoryId));
    }

    public function promote(Request $request, Event $event): RedirectResponse
    {
        $this->authorize('review', $event);

        $promoted = $this->registrations->promoteFromWaitlist($event, $request->user());

        if ($promoted === null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('events.flash.nothing_to_promote')]);

            return back();
        }

        return $this->done('promoted', ['team' => $promoted->team->name]);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function done(string $key, array $replace = []): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('events.flash.'.$key, $replace)]);

        return back();
    }
}
