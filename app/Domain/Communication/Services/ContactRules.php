<?php

namespace App\Domain\Communication\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Who may start a conversation with whom (LLD 12 §2, FR-COM-01..05):
 *
 * - the super admin reaches anyone;
 * - department admins reach their own departments, the admins of every
 *   department, the super admins, and the captains/coaches of the teams
 *   their departments supervise;
 * - department members reach their own departments only;
 * - team members reach their teammates; captains and coaches also reach
 *   the admins of their team's supervising department.
 *
 * Replies inside an existing conversation are never limited by these rules.
 */
final class ContactRules
{
    public function __construct(private readonly MembershipScope $scope) {}

    public function canStart(User $from, User $to): bool
    {
        if ($from->is($to) || ! $to->is_active || ! $to->can_login) {
            return false;
        }

        return $this->contacts($from)->whereKey($to->getKey())->exists();
    }

    /**
     * Every user $user may start a conversation with.
     *
     * @return Builder<User>
     */
    public function contacts(User $user): Builder
    {
        $query = User::query()
            ->whereKeyNot($user->getKey())
            ->where('is_active', true)
            ->where('can_login', true);

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $departmentIds = $this->scope->departmentIds($user);
        $adminDepartmentIds = $this->scope->adminDepartmentIds($user);
        $teamIds = $this->scope->teamIds($user);
        $supervisingIds = $this->scope->supervisingDepartmentIds($this->scope->teamIdsWithRole($user));

        $rules = [];

        if ($departmentIds !== []) {
            $rules[] = fn (Builder $q) => $q->orWhereExists(fn (QueryBuilder $sub) => $this->departmentMembership($sub)
                ->whereIn('department_members.department_id', $departmentIds));
        }

        if ($adminDepartmentIds !== []) {
            $superAdminIds = $this->scope->superAdminIds();

            $rules[] = fn (Builder $q) => $q->orWhereExists(fn (QueryBuilder $sub) => $this->departmentMembership($sub)
                ->where('department_members.is_admin', true));
            $rules[] = fn (Builder $q) => $q->orWhereIn('users.id', $superAdminIds);
            $rules[] = fn (Builder $q) => $q->orWhereExists(fn (QueryBuilder $sub) => $this->leadsTeams($sub)
                ->whereIn('teams.department_id', $adminDepartmentIds));
        }

        if ($teamIds !== []) {
            $rules[] = fn (Builder $q) => $q->orWhereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')
                ->from('team_members')
                ->whereColumn('team_members.user_id', 'users.id')
                ->whereIn('team_members.team_id', $teamIds));
        }

        if ($supervisingIds !== []) {
            $rules[] = fn (Builder $q) => $q->orWhereExists(fn (QueryBuilder $sub) => $this->departmentMembership($sub)
                ->where('department_members.is_admin', true)
                ->whereIn('department_members.department_id', $supervisingIds));
        }

        if ($rules === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($rules): void {
            foreach ($rules as $rule) {
                $rule($q);
            }
        });
    }

    private function departmentMembership(QueryBuilder $sub): QueryBuilder
    {
        return $sub->selectRaw('1')
            ->from('department_members')
            ->join('departments', 'departments.id', '=', 'department_members.department_id')
            ->whereNull('departments.deleted_at')
            ->whereColumn('department_members.user_id', 'users.id');
    }

    private function leadsTeams(QueryBuilder $sub): QueryBuilder
    {
        return $sub->selectRaw('1')
            ->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('teams', 'teams.workspace_id', '=', 'model_has_roles.workspace_id')
            ->whereIn('roles.name', MembershipScope::LEAD_ROLES)
            ->whereNull('teams.deleted_at')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereColumn('model_has_roles.model_id', 'users.id');
    }
}
