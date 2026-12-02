<?php

namespace App\Domain\Communication\Services;

use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Teams\Enums\TeamRole;
use App\Domain\Teams\Models\Team;
use App\Models\User;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Answers "where does this user belong" in plain id lists, so messaging and
 * announcement rules can be written as single queries (LLD 12 §2).
 */
final class MembershipScope
{
    /**
     * Team roles that lead a team and may reach its supervising department.
     *
     * @var list<string>
     */
    public const LEAD_ROLES = [TeamRole::Captain->value, TeamRole::Coach->value];

    public function __construct(private readonly WorkspaceContext $context) {}

    /**
     * @return list<int>
     */
    public function departmentIds(User $user): array
    {
        return $this->ids(DB::table('department_members')->where('user_id', $user->getKey()), 'department_id');
    }

    /**
     * @return list<int>
     */
    public function adminDepartmentIds(User $user): array
    {
        return $this->ids(DB::table('department_members')->where('user_id', $user->getKey())->where('is_admin', true), 'department_id');
    }

    /**
     * @return list<int>
     */
    public function teamIds(User $user): array
    {
        return $this->ids(DB::table('team_members')->where('user_id', $user->getKey()), 'team_id');
    }

    /**
     * Teams the user leads, optionally limited to some team roles.
     *
     * @param  list<string>  $roles
     * @return list<int>
     */
    public function teamIdsWithRole(User $user, array $roles = self::LEAD_ROLES): array
    {
        return $this->ids(
            $this->teamRoleAssignments($roles)
                ->where('model_has_roles.model_type', $user->getMorphClass())
                ->where('model_has_roles.model_id', $user->getKey()),
            'teams.id',
        );
    }

    /**
     * Departments that supervise the given teams.
     *
     * @param  list<int>  $teamIds
     * @return list<int>
     */
    public function supervisingDepartmentIds(array $teamIds): array
    {
        if ($teamIds === []) {
            return [];
        }

        return $this->ids(Team::query()->whereKey($teamIds)->whereNotNull('department_id')->toBase(), 'department_id');
    }

    /**
     * @return list<int>
     */
    public function superAdminIds(): array
    {
        return $this->context->within(
            Workspace::platform(),
            fn (): array => array_map('intval', User::role(User::SUPER_ADMIN)->pluck('users.id')->all()),
        );
    }

    /**
     * Role assignments in team workspaces joined to their team.
     *
     * @param  list<string>  $roles
     */
    public function teamRoleAssignments(array $roles = self::LEAD_ROLES): QueryBuilder
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('teams', 'teams.workspace_id', '=', 'model_has_roles.workspace_id')
            ->whereIn('roles.name', $roles)
            ->whereNull('teams.deleted_at');
    }

    /**
     * @return list<int>
     */
    private function ids(QueryBuilder $query, string $column): array
    {
        return array_values(array_unique(array_map('intval', $query->pluck($column)->all())));
    }
}
