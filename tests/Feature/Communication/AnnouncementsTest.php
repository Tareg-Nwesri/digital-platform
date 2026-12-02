<?php

use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Communication\Enums\AnnouncementAudience;
use App\Domain\Communication\Models\Announcement;
use App\Domain\Communication\Notifications\AnnouncementPublishedNotification;
use App\Domain\Communication\Services\AnnouncementService;
use App\Domain\Organisation\Services\DepartmentService;
use App\Domain\Teams\Enums\TeamRole;
use App\Domain\Teams\Models\Tier;
use App\Domain\Teams\Services\TeamMemberService;
use App\Domain\Teams\Services\TeamService;
use App\Models\User;
use Database\Seeders\PermissionCatalogueSeeder;
use Database\Seeders\TierSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * LLD 12 §4 (FR-COM-06..10): who posts to which audience, who sees it,
 * optional e-mail and read tracking.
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
    $this->financeMember = User::factory()->create(['name_en' => 'Finance Member']);
    $departments->addMember($this->events, $this->eventsAdmin, isAdmin: true);
    $departments->addMember($this->events, $this->eventsMember);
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
});

function announcementPayload(array $overrides = []): array
{
    return [
        'audience' => 'everyone',
        'title_en' => 'Workshop on Saturday',
        'body_en' => 'Bring your robots.',
        'is_pinned' => false,
        'send_email' => false,
        ...$overrides,
    ];
}

it('lets only the super admin post to everyone', function () {
    $this->actingAs($this->eventsAdmin)
        ->post(route('announcements.store'), announcementPayload())
        ->assertSessionHasErrors('audience');

    $this->actingAs($this->superAdmin)
        ->post(route('announcements.store'), announcementPayload())
        ->assertRedirect(route('announcements.index'));

    expect(Announcement::query()->count())->toBe(1);
});

it('lets department admins post to their department and its teams only', function () {
    $this->actingAs($this->eventsAdmin)
        ->post(route('announcements.store'), announcementPayload(['audience' => 'department', 'department_id' => $this->events->id]))
        ->assertRedirect();
    $this->actingAs($this->eventsAdmin)
        ->post(route('announcements.store'), announcementPayload(['audience' => 'team', 'team_id' => $this->team->id]))
        ->assertRedirect();
    $this->actingAs($this->eventsAdmin)
        ->post(route('announcements.store'), announcementPayload(['audience' => 'department', 'department_id' => $this->finance->id]))
        ->assertSessionHasErrors('audience');

    expect(Announcement::query()->count())->toBe(2);
});

it('lets captains post to their team and forbids plain members', function () {
    $this->actingAs($this->captain)
        ->post(route('announcements.store'), announcementPayload(['audience' => 'team', 'team_id' => $this->team->id]))
        ->assertRedirect();

    $this->actingAs($this->teamMember)->get(route('announcements.create'))->assertForbidden();
    $this->actingAs($this->eventsMember)
        ->post(route('announcements.store'), announcementPayload(['audience' => 'department', 'department_id' => $this->events->id]))
        ->assertForbidden();
});

it('shows each audience only to its members', function () {
    $service = app(AnnouncementService::class);
    $department = $service->publish(announcementPayload(['audience' => 'department', 'department_id' => $this->events->id, 'title_en' => 'Dept']), $this->eventsAdmin);
    $team = $service->publish(announcementPayload(['audience' => 'team', 'team_id' => $this->team->id, 'title_en' => 'Team']), $this->captain);
    $everyone = $service->publish(announcementPayload(['title_en' => 'All']), $this->superAdmin);

    $visible = fn (User $user): array => $service->visibleTo($user)->pluck('id')->sort()->values()->all();

    expect($visible($this->eventsMember))->toBe([$department->id, $everyone->id])
        ->and($visible($this->teamMember))->toBe([$department->id, $team->id, $everyone->id])
        ->and($visible($this->financeMember))->toBe([$everyone->id]);
});

it('e-mails the audience only when asked', function () {
    Notification::fake();

    $this->actingAs($this->eventsAdmin)->post(route('announcements.store'), announcementPayload([
        'audience' => 'department', 'department_id' => $this->events->id,
    ]));
    Notification::assertNothingSent();

    $this->actingAs($this->eventsAdmin)->post(route('announcements.store'), announcementPayload([
        'audience' => 'department', 'department_id' => $this->events->id, 'send_email' => true,
    ]));

    Notification::assertSentTo([$this->eventsMember, $this->captain, $this->teamMember], AnnouncementPublishedNotification::class);
    Notification::assertNotSentTo([$this->eventsAdmin, $this->financeMember], AnnouncementPublishedNotification::class);
});

it('tracks reads, shows the pinned banner and clears it on dismiss', function () {
    $pinned = app(AnnouncementService::class)->publish(announcementPayload(['is_pinned' => true]), $this->superAdmin);

    $this->actingAs($this->eventsMember)
        ->get(route('messages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inbox.announcements', 1)
            ->where('inbox.banner.id', $pinned->id));

    $this->actingAs($this->eventsMember)->post(route('announcements.read', $pinned))->assertRedirect();

    $this->actingAs($this->eventsMember)
        ->get(route('announcements.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('announcements/Index')
            ->where('announcements.data.0.isNew', false)
            ->where('inbox.announcements', 0)
            ->where('inbox.banner', null));
});

it('marks announcements read when the feed is opened', function () {
    app(AnnouncementService::class)->publish(announcementPayload(), $this->superAdmin);

    $this->actingAs($this->financeMember)
        ->get(route('announcements.index'))
        ->assertInertia(fn (Assert $page) => $page->where('announcements.data.0.isNew', true));

    expect(app(AnnouncementService::class)->unreadFor($this->financeMember)->count())->toBe(0);
});

it('lets the author edit and delete, and nobody else', function () {
    $announcement = app(AnnouncementService::class)->publish(
        announcementPayload(['audience' => 'department', 'department_id' => $this->events->id]),
        $this->eventsAdmin,
    );

    $this->actingAs($this->eventsMember)->get(route('announcements.edit', $announcement))->assertForbidden();

    $this->actingAs($this->eventsAdmin)
        ->put(route('announcements.update', $announcement), announcementPayload(['audience' => 'department', 'department_id' => $this->events->id, 'title_en' => 'Changed']))
        ->assertRedirect();
    expect($announcement->fresh()->title_en)->toBe('Changed');

    $this->actingAs($this->eventsAdmin)->delete(route('announcements.destroy', $announcement))->assertRedirect();
    expect(Announcement::query()->count())->toBe(0)
        ->and(AnnouncementAudience::Department)->toBe($announcement->audience);
});
