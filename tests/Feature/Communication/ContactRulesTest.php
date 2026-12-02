<?php

use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Communication\Services\ContactRules;
use App\Domain\Organisation\Services\DepartmentService;
use App\Domain\Teams\Enums\TeamRole;
use App\Domain\Teams\Models\Tier;
use App\Domain\Teams\Services\TeamMemberService;
use App\Domain\Teams\Services\TeamService;
use App\Models\User;
use Database\Seeders\PermissionCatalogueSeeder;
use Database\Seeders\TierSeeder;

/*
 * LLD 12 §2 (FR-COM-01..05): who may start a conversation with whom.
 */

beforeEach(function () {
    $this->seed([PermissionCatalogueSeeder::class, TierSeeder::class]);

    $this->superAdmin = User::factory()->create(['name_en' => 'Platform Admin']);
    app(WorkspaceContext::class)->within(Workspace::platform(), fn () => $this->superAdmin->assignRole(User::SUPER_ADMIN));
    $this->superAdmin = $this->superAdmin->fresh();

    $departments = app(DepartmentService::class);
    $this->events = $departments->create(['name_en' => 'Events']);
    $this->finance = $departments->create(['name_en' => 'Finance']);

    $this->eventsAdmin = User::factory()->create(['name_en' => 'Events Admin']);
    $this->eventsMember = User::factory()->create(['name_en' => 'Events Member']);
    $this->eventsMember2 = User::factory()->create(['name_en' => 'Events Member Two']);
    $this->financeAdmin = User::factory()->create(['name_en' => 'Finance Admin']);
    $this->financeMember = User::factory()->create(['name_en' => 'Finance Member']);

    $departments->addMember($this->events, $this->eventsAdmin, isAdmin: true);
    $departments->addMember($this->events, $this->eventsMember);
    $departments->addMember($this->events, $this->eventsMember2);
    $departments->addMember($this->finance, $this->financeAdmin, isAdmin: true);
    $departments->addMember($this->finance, $this->financeMember);

    $this->team = app(TeamService::class)->create([
        'name' => 'Falcons',
        'tier_id' => Tier::query()->where('slug', 'starter')->value('id'),
        'department_id' => $this->events->id,
    ], $this->superAdmin);
    $this->captain = User::factory()->create(['name_en' => 'Captain']);
    $this->teamMember = User::factory()->create(['name_en' => 'Team Member']);
    app(TeamMemberService::class)->join($this->team, $this->captain, TeamRole::Captain, $this->superAdmin);
    app(TeamMemberService::class)->join($this->team, $this->teamMember, TeamRole::Member, $this->superAdmin);

    $this->rules = app(ContactRules::class);
});

it('lets the super admin reach anyone', function () {
    foreach ([$this->eventsMember, $this->financeMember, $this->teamMember] as $user) {
        expect($this->rules->canStart($this->superAdmin, $user))->toBeTrue();
    }
});

it('keeps department members inside their own department', function () {
    expect($this->rules->canStart($this->eventsMember, $this->eventsMember2))->toBeTrue()
        ->and($this->rules->canStart($this->eventsMember, $this->eventsAdmin))->toBeTrue()
        ->and($this->rules->canStart($this->eventsMember, $this->financeMember))->toBeFalse()
        ->and($this->rules->canStart($this->eventsMember, $this->financeAdmin))->toBeFalse()
        ->and($this->rules->canStart($this->eventsMember, $this->superAdmin))->toBeFalse()
        ->and($this->rules->canStart($this->eventsMember, $this->captain))->toBeFalse();
});

it('lets department admins reach their department and the admins of other departments only', function () {
    expect($this->rules->canStart($this->eventsAdmin, $this->eventsMember))->toBeTrue()
        ->and($this->rules->canStart($this->eventsAdmin, $this->financeAdmin))->toBeTrue()
        ->and($this->rules->canStart($this->eventsAdmin, $this->superAdmin))->toBeTrue()
        ->and($this->rules->canStart($this->eventsAdmin, $this->financeMember))->toBeFalse();
});

it('lets team members reach teammates and captains reach their supervising department admins', function () {
    expect($this->rules->canStart($this->teamMember, $this->captain))->toBeTrue()
        ->and($this->rules->canStart($this->teamMember, $this->eventsAdmin))->toBeFalse()
        ->and($this->rules->canStart($this->captain, $this->eventsAdmin))->toBeTrue()
        ->and($this->rules->canStart($this->captain, $this->eventsMember))->toBeFalse()
        ->and($this->rules->canStart($this->captain, $this->financeAdmin))->toBeFalse()
        ->and($this->rules->canStart($this->eventsAdmin, $this->captain))->toBeTrue()
        ->and($this->rules->canStart($this->financeAdmin, $this->captain))->toBeFalse();
});

it('never offers inactive or no-login accounts, or the user themself', function () {
    $this->eventsMember2->update(['is_active' => false]);

    expect($this->rules->canStart($this->eventsMember, $this->eventsMember2->fresh()))->toBeFalse()
        ->and($this->rules->canStart($this->eventsMember, $this->eventsMember))->toBeFalse();
});

it('offers nobody to a user with no memberships', function () {
    $loner = User::factory()->create();

    expect($this->rules->contacts($loner)->count())->toBe(0);
});
