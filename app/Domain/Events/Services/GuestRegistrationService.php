<?php

namespace App\Domain\Events\Services;

use App\Domain\Events\Enums\RegistrationSource;
use App\Domain\Events\Enums\RegistrationStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\EventCategory;
use App\Domain\Events\Models\EventRegistration;
use App\Domain\Teams\Enums\TeamRole;
use App\Domain\Teams\Models\Team;
use App\Domain\Teams\Services\TeamMemberService;
use App\Domain\Teams\Services\TeamService;
use App\Domain\Work\Enums\RobotStatus;
use App\Domain\Work\Services\RobotService;
use App\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A visitor registers a new team for an open public event. The team is
 * created pending, with the contact person as captain and the members as
 * offline members; the entry waits for the organisers. Approving it
 * activates the team (RegistrationService::approve).
 */
final class GuestRegistrationService
{
    public function __construct(
        private readonly TeamService $teams,
        private readonly TeamMemberService $members,
        private readonly RobotService $robots,
        private readonly EntryRules $rules,
    ) {}

    /**
     * @param  array{team_name: string, city: string, contact_name: string, contact_email: string, contact_phone: string, robot_name?: string|null, logo?: UploadedFile|null, members: list<array{name: string, birthdate: string}>}  $data
     */
    public function register(Event $event, EventCategory $category, array $data): EventRegistration
    {
        if ($category->event_id !== $event->getKey()) {
            throw DomainRuleViolation::with(['category_id' => __('events.errors.category_mismatch')]);
        }

        return DB::transaction(function () use ($event, $category, $data): EventRegistration {
            $locked = Event::query()->lockForUpdate()->findOrFail($event->getKey());
            $teamName = Str::squish($data['team_name']);

            if ($this->nameTaken($locked, $teamName)) {
                throw DomainRuleViolation::with(['team_name' => __('events.errors.team_name_registered')]);
            }

            $team = $this->teams->create([
                'name' => $teamName,
                'location' => Str::squish($data['city']),
                'department_id' => $locked->department_id,
            ], approved: false);

            $contact = $this->contact($data);
            $this->members->join($team, $contact, TeamRole::Captain, $contact);

            $memberIds = [];

            foreach ($data['members'] as $member) {
                $name = Str::squish($member['name']);
                $memberIds[] = $this->members->addWithoutLogin($team, [
                    'name_en' => $name,
                    'name_ar' => $name,
                    'birthdate' => $member['birthdate'],
                ], TeamRole::Member, $contact)->getKey();
            }

            $violations = $this->rules->check($locked, $category, $team, User::query()->whereKey($memberIds)->get()->all(), EntryContext::guest());

            if ($violations !== []) {
                throw DomainRuleViolation::with(['registration' => implode(' ', array_map(fn (RuleViolation $violation): string => $violation->message, $violations))]);
            }

            if (($data['logo'] ?? null) instanceof UploadedFile) {
                $team->addMedia($data['logo'])->toMediaCollection('logo');
            }

            $registration = EventRegistration::query()->create([
                'event_id' => $locked->getKey(),
                'category_id' => $category->getKey(),
                'team_id' => $team->getKey(),
                'source' => RegistrationSource::Public,
                'status' => RegistrationStatus::Pending,
                'applied_by' => $contact->getKey(),
            ]);
            $registration->members()->sync($memberIds);

            if (filled($data['robot_name'] ?? null)) {
                $robot = $this->robots->create($team, ['name' => Str::squish((string) $data['robot_name']), 'status' => RobotStatus::Building->value], $contact);
                $registration->robots()->attach($robot->getKey());
            }

            activity('events')->performedOn($registration)->causedBy($contact)
                ->withProperties(['event_id' => $locked->getKey(), 'team_id' => $team->getKey(), 'category_id' => $category->getKey(), 'status' => RegistrationStatus::Pending->value])
                ->event('registration.public')
                ->log('Registration from the public site');

            return $registration;
        });
    }

    /**
     * Organisers correct a guest entry: the team's name, city and logo, the
     * category (until the entry is approved), the contact person, the robot
     * and the members. Members kept by id are updated, new rows are added
     * as offline members and dropped rows leave the entry and the team.
     * An approved entry gets a fresh member snapshot.
     *
     * @param  array{category_id: int, team_name: string, city: string, contact_name: string, contact_email: string, contact_phone: string, robot_name?: string|null, logo?: UploadedFile|null, remove_logo?: bool, members: list<array{id?: int|null, name: string, birthdate?: string|null}>}  $data
     */
    public function update(EventRegistration $registration, array $data, User $by): EventRegistration
    {
        if ($registration->source !== RegistrationSource::Public || ! in_array($registration->status, RegistrationStatus::active(), true)) {
            throw DomainRuleViolation::with(['registration' => __('events.errors.entry_not_editable')]);
        }

        return DB::transaction(function () use ($registration, $data, $by): EventRegistration {
            $registration = EventRegistration::query()->lockForUpdate()->findOrFail($registration->getKey());
            $event = $registration->event;
            $team = $registration->team;
            $teamName = Str::squish($data['team_name']);

            if ($this->nameTaken($event, $teamName, except: $registration)) {
                throw DomainRuleViolation::with(['team_name' => __('events.errors.team_name_registered')]);
            }

            $categoryId = (int) $data['category_id'];

            if ($categoryId !== $registration->category_id) {
                if (! in_array($registration->status, [RegistrationStatus::Pending, RegistrationStatus::Waitlisted], true)) {
                    throw DomainRuleViolation::with(['category_id' => __('events.errors.category_locked')]);
                }

                $category = EventCategory::query()->findOrFail($categoryId);

                if ($category->event_id !== $event->getKey()) {
                    throw DomainRuleViolation::with(['category_id' => __('events.errors.category_mismatch')]);
                }

                $registration->category_id = $categoryId;
            }

            $team->update(['name' => $teamName, 'location' => Str::squish($data['city'])]);
            $this->updateLogo($team, $data);
            $captain = $this->members->captain($team);

            if ($captain !== null) {
                $this->updateContact($captain, $data);
            }

            $memberIds = $this->syncMembers($registration, $team, $data['members'], $captain ?? $by);
            $registration->members()->sync($memberIds);
            $this->syncRobot($registration, $team, $data['robot_name'] ?? null, $by);

            if ($registration->status === RegistrationStatus::Approved) {
                $registration->members_snapshot = $this->snapshot($registration->fresh(['members']), $team);
            }

            $registration->save();

            activity('events')->performedOn($registration)->causedBy($by)
                ->withProperties(['event_id' => $event->getKey(), 'team_id' => $team->getKey(), 'category_id' => $registration->category_id])
                ->event('registration.edited')
                ->log('Registration details edited');

            return $registration;
        });
    }

    /**
     * Whether the organisers may change the contact's name, email and phone:
     * only for a login this form created and nobody has activated yet. A
     * reused account belongs to its owner.
     */
    public function contactEditable(User $contact): bool
    {
        return $contact->password === null;
    }

    /**
     * @param  array{logo?: UploadedFile|null, remove_logo?: bool}  $data
     */
    private function updateLogo(Team $team, array $data): void
    {
        if (($data['logo'] ?? null) instanceof UploadedFile) {
            $team->addMedia($data['logo'])->toMediaCollection('logo');
        } elseif ($data['remove_logo'] ?? false) {
            $team->clearMediaCollection('logo');
        }
    }

    /**
     * @param  array{contact_name: string, contact_email: string, contact_phone: string}  $data
     */
    private function updateContact(User $captain, array $data): void
    {
        if (! $this->contactEditable($captain)) {
            return;
        }

        $email = Str::lower(trim($data['contact_email']));

        if ($email !== $captain->email && User::query()->where('email', $email)->whereKeyNot($captain->getKey())->exists()) {
            throw DomainRuleViolation::with(['contact_email' => __('events.errors.contact_email_taken')]);
        }

        $name = Str::squish($data['contact_name']);
        $captain->forceFill([
            'name_en' => $name,
            'name_ar' => $name,
            'email' => $email,
            'phone' => trim($data['contact_phone']),
        ])->save();
    }

    /**
     * @param  list<array{id?: int|null, name: string, birthdate?: string|null}>  $rows
     * @return list<int>
     */
    private function syncMembers(EventRegistration $registration, Team $team, array $rows, User $by): array
    {
        $current = $registration->members()->get()->keyBy(fn (User $member): int => $member->getKey());
        $kept = [];

        foreach ($rows as $row) {
            $name = Str::squish($row['name']);
            $member = isset($row['id']) ? $current->get((int) $row['id']) : null;

            if ($member === null) {
                $kept[] = $this->members->addWithoutLogin($team, ['name_en' => $name, 'name_ar' => $name, 'birthdate' => $row['birthdate']], TeamRole::Member, $by)->getKey();

                continue;
            }

            if (! $member->can_login) {
                $member->forceFill(['name_en' => $name, 'name_ar' => $name, 'birthdate' => $row['birthdate'] ?? $member->birthdate])->save();
            }

            $kept[] = $member->getKey();
        }

        foreach ($current->except($kept) as $dropped) {
            if (! $dropped->can_login && $this->members->roleOf($team, $dropped) !== TeamRole::Captain) {
                $this->members->remove($team, $dropped, $by);
            }
        }

        return $kept;
    }

    private function syncRobot(EventRegistration $registration, Team $team, ?string $name, User $by): void
    {
        $name = filled($name) ? Str::squish((string) $name) : null;
        $robot = $registration->robots()->first();

        if ($name === null) {
            if ($robot !== null) {
                $registration->robots()->detach($robot->getKey());
            }

            return;
        }

        if ($robot !== null) {
            $this->robots->update($robot, ['name' => $name], $by);

            return;
        }

        $robot = $this->robots->create($team, ['name' => $name, 'status' => RobotStatus::Building->value], $by);
        $registration->robots()->attach($robot->getKey());
    }

    /**
     * @return list<array{user_id: int, name: string, age: int|null, role: string|null}>
     */
    private function snapshot(EventRegistration $registration, Team $team): array
    {
        $startDate = $registration->event->localStartDate();

        return $registration->members->sortBy('id')
            ->map(fn (User $member): array => [
                'user_id' => $member->getKey(),
                'name' => $member->name_en,
                'age' => $member->ageOn($startDate),
                'role' => $this->members->roleOf($team, $member)?->value,
            ])
            ->values()
            ->all();
    }

    /**
     * The contact person becomes the captain. A known email reuses that
     * account; otherwise a login without a password is created, which the
     * person activates through "forgot password" once the team is approved.
     *
     * @param  array{contact_name: string, contact_email: string, contact_phone: string}  $data
     */
    private function contact(array $data): User
    {
        $email = Str::lower(trim($data['contact_email']));
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->phone === null) {
                $existing->forceFill(['phone' => trim($data['contact_phone'])])->save();
            }

            return $existing;
        }

        $name = Str::squish($data['contact_name']);

        return User::query()->create([
            'name_en' => $name,
            'name_ar' => $name,
            'email' => $email,
            'phone' => trim($data['contact_phone']),
            'password' => null,
            'can_login' => true,
            'locale' => app()->getLocale(),
        ]);
    }

    private function nameTaken(Event $event, string $name, ?EventRegistration $except = null): bool
    {
        return $event->registrations()->active()
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->whereHas('team', fn ($query) => $query->whereRaw('LOWER(name) = ?', [Str::lower($name)]))
            ->exists();
    }
}
