<?php

namespace App\Domain\Communication\Services;

use App\Domain\Communication\Enums\AnnouncementAudience;
use App\Domain\Communication\Models\Announcement;
use App\Domain\Communication\Notifications\AnnouncementPublishedNotification;
use App\Domain\Organisation\Models\Department;
use App\Domain\Teams\Enums\TeamRole;
use App\Domain\Teams\Enums\TeamStatus;
use App\Domain\Teams\Models\Team;
use App\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Announcements scoped to everyone, a department (and the teams it
 * supervises) or one team (LLD 12 §4, FR-COM-06..10).
 */
final class AnnouncementService
{
    public function __construct(private readonly MembershipScope $scope) {}

    /**
     * The audiences a user may post to, for the form and for validation.
     *
     * @return array{everyone: bool, departments: list<array{id: int, name: string}>, teams: list<array{id: int, name: string}>}
     */
    public function audiencesFor(User $user): array
    {
        $isSuperAdmin = $user->isSuperAdmin();
        $adminDepartmentIds = $this->scope->adminDepartmentIds($user);

        $departments = Department::query()
            ->when(! $isSuperAdmin, fn (Builder $q) => $q->whereKey($adminDepartmentIds))
            ->orderBy('name_en')
            ->get()
            ->map(fn (Department $department): array => ['id' => (int) $department->getKey(), 'name' => (string) $department->localized('name')])
            ->values()
            ->all();

        $teams = Team::query()
            ->where('status', '!=', TeamStatus::Archived)
            ->when(! $isSuperAdmin, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereKey($this->scope->teamIdsWithRole($user, [TeamRole::Captain->value]))
                ->orWhereIn('department_id', $adminDepartmentIds === [] ? [0] : $adminDepartmentIds)))
            ->orderBy('name')
            ->get()
            ->map(fn (Team $team): array => ['id' => (int) $team->getKey(), 'name' => $team->name])
            ->values()
            ->all();

        return ['everyone' => $isSuperAdmin, 'departments' => $departments, 'teams' => $teams];
    }

    public function canPost(User $user): bool
    {
        $audiences = $this->audiencesFor($user);

        return $audiences['everyone'] || $audiences['departments'] !== [] || $audiences['teams'] !== [];
    }

    public function canPostTo(User $user, AnnouncementAudience $audience, ?int $departmentId, ?int $teamId): bool
    {
        $audiences = $this->audiencesFor($user);

        return match ($audience) {
            AnnouncementAudience::Everyone => $audiences['everyone'],
            AnnouncementAudience::Department => in_array($departmentId, array_column($audiences['departments'], 'id'), true),
            AnnouncementAudience::Team => in_array($teamId, array_column($audiences['teams'], 'id'), true),
        };
    }

    /**
     * Published announcements the user is in the audience of, plus their own.
     *
     * @return Builder<Announcement>
     */
    public function visibleTo(User $user): Builder
    {
        $query = Announcement::query()->whereNotNull('published_at')->where('published_at', '<=', now());

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $teamIds = $this->scope->teamIds($user);
        $departmentIds = array_values(array_unique([
            ...$this->scope->departmentIds($user),
            ...$this->scope->supervisingDepartmentIds($teamIds),
        ]));

        return $query->where(function (Builder $q) use ($user, $teamIds, $departmentIds): void {
            $q->where('audience', AnnouncementAudience::Everyone)
                ->orWhere('author_id', $user->getKey());

            if ($departmentIds !== []) {
                $q->orWhere(fn (Builder $w) => $w->where('audience', AnnouncementAudience::Department)->whereIn('department_id', $departmentIds));
            }

            if ($teamIds !== []) {
                $q->orWhere(fn (Builder $w) => $w->where('audience', AnnouncementAudience::Team)->whereIn('team_id', $teamIds));
            }
        });
    }

    /**
     * @return Builder<Announcement>
     */
    public function unreadFor(User $user): Builder
    {
        return $this->visibleTo($user)
            ->where(fn (Builder $q) => $q->whereNull('author_id')->orWhere('author_id', '!=', $user->getKey()))
            ->whereDoesntHave('readers', fn (Builder $q) => $q->whereKey($user->getKey()));
    }

    public function banner(User $user): ?Announcement
    {
        return $this->unreadFor($user)->where('is_pinned', true)->latest('published_at')->first();
    }

    /**
     * @param  iterable<int>  $announcementIds
     */
    public function markRead(User $user, iterable $announcementIds): void
    {
        $rows = collect($announcementIds)
            ->map(fn (int $id): array => ['announcement_id' => $id, 'user_id' => $user->getKey(), 'read_at' => now()])
            ->values()
            ->all();

        if ($rows !== []) {
            DB::table('announcement_reads')->insertOrIgnore($rows);
        }
    }

    /**
     * @param  array{audience: string, department_id?: int|null, team_id?: int|null, title_en: string, title_ar?: string|null, body_en: string, body_ar?: string|null, is_pinned?: bool, send_email?: bool}  $data
     */
    public function publish(array $data, User $by): Announcement
    {
        $announcement = DB::transaction(fn (): Announcement => Announcement::query()->create([
            ...$this->attributes($data, $by),
            'send_email' => (bool) ($data['send_email'] ?? false),
            'published_at' => now(),
            'author_id' => $by->getKey(),
        ]));

        if ($announcement->send_email) {
            $this->recipients($announcement)
                ->chunkById(200, fn (Collection $users) => Notification::send($users, new AnnouncementPublishedNotification($announcement)));
        }

        return $announcement;
    }

    /**
     * Edits never send e-mail again.
     *
     * @param  array{audience: string, department_id?: int|null, team_id?: int|null, title_en: string, title_ar?: string|null, body_en: string, body_ar?: string|null, is_pinned?: bool}  $data
     */
    public function update(Announcement $announcement, array $data, User $by): Announcement
    {
        $announcement->update($this->attributes($data, $by));

        return $announcement;
    }

    public function delete(Announcement $announcement): void
    {
        $announcement->delete();
    }

    /**
     * Everyone in the audience who can receive mail, except the author.
     *
     * @return Builder<User>
     */
    public function recipients(Announcement $announcement): Builder
    {
        $query = User::query()
            ->where('is_active', true)
            ->where('can_login', true)
            ->whereNotNull('email')
            ->when($announcement->author_id !== null, fn (Builder $q) => $q->whereKeyNot($announcement->author_id));

        return match ($announcement->audience) {
            AnnouncementAudience::Everyone => $query,
            AnnouncementAudience::Department => $query->where(fn (Builder $q) => $q
                ->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('department_members')
                    ->whereColumn('department_members.user_id', 'users.id')
                    ->where('department_members.department_id', $announcement->department_id))
                ->orWhereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('team_members')
                    ->join('teams', 'teams.id', '=', 'team_members.team_id')
                    ->whereColumn('team_members.user_id', 'users.id')
                    ->where('teams.department_id', $announcement->department_id))),
            AnnouncementAudience::Team => $query->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('team_members')
                ->whereColumn('team_members.user_id', 'users.id')
                ->where('team_members.team_id', $announcement->team_id)),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $by): array
    {
        $audience = AnnouncementAudience::from((string) $data['audience']);
        $departmentId = $audience === AnnouncementAudience::Department ? (int) ($data['department_id'] ?? 0) : null;
        $teamId = $audience === AnnouncementAudience::Team ? (int) ($data['team_id'] ?? 0) : null;

        if (! $this->canPostTo($by, $audience, $departmentId, $teamId)) {
            throw DomainRuleViolation::with(['audience' => __('communication.errors.audience_not_allowed')]);
        }

        return [
            'audience' => $audience,
            'department_id' => $departmentId,
            'team_id' => $teamId,
            'title_en' => $data['title_en'],
            'title_ar' => $data['title_ar'] ?? null,
            'body_en' => $data['body_en'],
            'body_ar' => $data['body_ar'] ?? null,
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
        ];
    }
}
