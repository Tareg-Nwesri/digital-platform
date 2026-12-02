<?php

use App\Domain\Access\Models\Invitation;
use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Notifications\SetPasswordNotification;
use App\Domain\Access\Services\InvitationService;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Organisation\Services\DepartmentService;
use App\Models\User;
use Database\Seeders\PermissionCatalogueSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * LLD 02 §6a (FR-DEP-12/13): "Add participant" puts an existing account
 * into a department, or creates the account and e-mails a set-password link.
 */

beforeEach(function () {
    $this->seed(PermissionCatalogueSeeder::class);
    Notification::fake();

    $this->superAdmin = User::factory()->withTwoFactor()->create();
    app(WorkspaceContext::class)->within(Workspace::platform(), fn () => $this->superAdmin->assignRole(User::SUPER_ADMIN));
    $this->superAdmin = $this->superAdmin->fresh();

    $this->events = app(DepartmentService::class)->create(['name_en' => 'Events']);
    $this->admin = User::factory()->withTwoFactor()->create(['name_en' => 'Events Lead']);
    $this->member = User::factory()->create(['name_en' => 'Salma Ali']);
    app(DepartmentService::class)->addMember($this->events, $this->admin, isAdmin: true);
    app(DepartmentService::class)->addMember($this->events, $this->member);

    $this->existing = User::factory()->create(['name_en' => 'Karim Existing', 'email' => 'karim@example.test']);
});

it('offers active non-members as candidates when the dialog opens', function () {
    $this->actingAs($this->admin)
        ->get(route('console.departments.show', $this->events->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('candidates')
            ->reloadOnly('candidates', fn (Assert $reload) => $reload
                ->where('candidates', fn ($rows) => collect($rows)->pluck('id')->contains($this->existing->id)
                    && ! collect($rows)->pluck('id')->contains($this->member->id))));
});

it('adds an existing user directly', function () {
    $this->actingAs($this->admin)
        ->post(route('console.departments.members.store', $this->events->slug), [
            'user_id' => $this->existing->id,
            'role' => 'department-member',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->events->hasMember($this->existing))->toBeTrue();
    Notification::assertNothingSent();
});

it('treats a known e-mail as that existing user', function () {
    $this->actingAs($this->admin)->post(route('console.departments.members.store', $this->events->slug), [
        'name_en' => 'Whatever',
        'email' => 'KARIM@example.test',
        'role' => 'department-member',
    ])->assertSessionHasNoErrors();

    expect($this->events->hasMember($this->existing))->toBeTrue()
        ->and(User::query()->where('email', 'karim@example.test')->count())->toBe(1);
});

it('creates an account for someone new and sends a set-password link', function () {
    $this->actingAs($this->admin)->post(route('console.departments.members.store', $this->events->slug), [
        'name_en' => 'New Person',
        'name_ar' => 'شخص جديد',
        'email' => 'new@example.test',
        'role' => 'department-member',
    ])->assertSessionHasNoErrors();

    $created = User::query()->where('email', 'new@example.test')->sole();

    expect($this->events->hasMember($created))->toBeTrue()
        ->and($created->can_login)->toBeTrue()
        ->and($created->email_verified_at)->toBeNull();
    Notification::assertSentTo($created, SetPasswordNotification::class);
});

it('verifies the e-mail once the new person sets a password', function () {
    $created = User::factory()->unverified()->create(['email' => 'fresh@example.test']);
    $token = Password::broker()->createToken($created);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'fresh@example.test',
        'password' => 'A-very-long-password-123!',
        'password_confirmation' => 'A-very-long-password-123!',
    ])->assertSessionHasNoErrors();

    expect($created->fresh()->email_verified_at)->not->toBeNull();
});

it('revokes a pending invitation for the person added', function () {
    app(InvitationService::class)->invite($this->events->workspace, 'karim@example.test', 'department-member', $this->admin);

    $this->actingAs($this->admin)->post(route('console.departments.members.store', $this->events->slug), [
        'user_id' => $this->existing->id,
        'role' => 'department-member',
    ]);

    expect(Invitation::query()->pending()->count())->toBe(0);
});

it('refuses someone already in the department', function () {
    $this->actingAs($this->admin)->post(route('console.departments.members.store', $this->events->slug), [
        'user_id' => $this->member->id,
        'role' => 'department-member',
    ])->assertSessionHasErrors('user');
});

it('lets only the super admin add an admin', function () {
    $this->actingAs($this->admin)->post(route('console.departments.members.store', $this->events->slug), [
        'user_id' => $this->existing->id,
        'role' => 'department-admin',
    ])->assertSessionHasErrors('role');

    $this->actingAs($this->superAdmin)->post(route('console.departments.members.store', $this->events->slug), [
        'user_id' => $this->existing->id,
        'role' => 'department-admin',
    ])->assertSessionHasNoErrors();

    expect($this->events->isAdmin($this->existing))->toBeTrue();
});

it('is forbidden to plain members', function () {
    $this->actingAs($this->member)->post(route('console.departments.members.store', $this->events->slug), [
        'user_id' => $this->existing->id,
        'role' => 'department-member',
    ])->assertForbidden();
});
