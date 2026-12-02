<?php

use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Communication\Enums\ConversationType;
use App\Domain\Communication\Models\Conversation;
use App\Domain\Communication\Services\ConversationService;
use App\Domain\Organisation\Services\DepartmentService;
use App\Models\User;
use Database\Seeders\PermissionCatalogueSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * LLD 12 §3 (FR-COM-01..05): starting conversations, replying, channels
 * and unread counts.
 */

beforeEach(function () {
    $this->seed(PermissionCatalogueSeeder::class);

    $this->superAdmin = User::factory()->create(['name_en' => 'Platform Admin']);
    app(WorkspaceContext::class)->within(Workspace::platform(), fn () => $this->superAdmin->assignRole(User::SUPER_ADMIN));
    $this->superAdmin = $this->superAdmin->fresh();

    $departments = app(DepartmentService::class);
    $this->events = $departments->create(['name_en' => 'Events']);
    $this->finance = $departments->create(['name_en' => 'Finance']);

    $this->ali = User::factory()->create(['name_en' => 'Ali']);
    $this->sara = User::factory()->create(['name_en' => 'Sara']);
    $this->omar = User::factory()->create(['name_en' => 'Omar']);
    $this->outsider = User::factory()->create(['name_en' => 'Outsider']);

    $departments->addMember($this->events, $this->ali);
    $departments->addMember($this->events, $this->sara);
    $departments->addMember($this->events, $this->omar);
    $departments->addMember($this->finance, $this->outsider);
});

it('starts a direct conversation and reuses it next time', function () {
    $this->actingAs($this->ali)
        ->post(route('messages.store'), ['recipients' => [$this->sara->id], 'body' => 'Hello Sara'])
        ->assertRedirect();

    $conversation = Conversation::query()->where('type', ConversationType::Direct)->sole();

    $this->actingAs($this->ali)
        ->post(route('messages.store'), ['recipients' => [$this->sara->id], 'body' => 'Again'])
        ->assertRedirect(route('messages.show', $conversation));

    expect(Conversation::query()->where('type', ConversationType::Direct)->count())->toBe(1)
        ->and($conversation->messages()->count())->toBe(2);
});

it('starts a group conversation with a title', function () {
    $this->actingAs($this->ali)
        ->post(route('messages.store'), ['recipients' => [$this->sara->id, $this->omar->id], 'title' => 'Robot day', 'body' => 'Plan?'])
        ->assertRedirect();

    $group = Conversation::query()->where('type', ConversationType::Group)->sole();

    expect($group->title)->toBe('Robot day')
        ->and($group->participants()->count())->toBe(3);
});

it('refuses recipients outside the sender reach', function () {
    $this->actingAs($this->ali)
        ->post(route('messages.store'), ['recipients' => [$this->outsider->id], 'body' => 'Hi'])
        ->assertSessionHasErrors('recipients');

    expect(Conversation::query()->count())->toBe(0);
});

it('lets a member reply to a conversation the super admin started', function () {
    $conversation = app(ConversationService::class)->start($this->superAdmin, [$this->outsider->id], 'Welcome');

    $this->actingAs($this->outsider)
        ->post(route('messages.reply', $conversation), ['body' => 'Thank you'])
        ->assertRedirect(route('messages.show', $conversation));

    expect($conversation->messages()->count())->toBe(2);
});

it('hides conversations from non-participants, the super admin included', function () {
    $conversation = app(ConversationService::class)->start($this->ali, [$this->sara->id], 'Private');

    $this->actingAs($this->omar)->get(route('messages.show', $conversation))->assertNotFound();
    $this->actingAs($this->omar)->post(route('messages.reply', $conversation), ['body' => 'x'])->assertNotFound();
    $this->actingAs($this->superAdmin)->get(route('messages.show', $conversation))->assertNotFound();
});

it('gives every department a channel that follows membership', function () {
    $this->actingAs($this->ali)
        ->get(route('messages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('messages/Index')
            ->where('conversations', fn ($rows) => collect($rows)->contains(fn ($row) => $row['type'] === 'department' && $row['title'] === 'Events')));

    $channel = Conversation::query()->where('department_id', $this->events->id)->sole();

    $this->actingAs($this->sara)->post(route('messages.reply', $channel), ['body' => 'Hi all'])->assertRedirect();
    $this->actingAs($this->outsider)->get(route('messages.show', $channel))->assertNotFound();

    app(DepartmentService::class)->removeMember($this->events, $this->sara);

    $this->actingAs($this->sara)->get(route('messages.show', $channel))->assertNotFound();
});

it('counts unread messages until the conversation is opened', function () {
    $conversation = app(ConversationService::class)->start($this->ali, [$this->sara->id], 'One');
    app(ConversationService::class)->send($conversation, $this->ali, 'Two');

    $this->actingAs($this->sara)
        ->get(route('messages.index'))
        ->assertInertia(fn (Assert $page) => $page->where('inbox.messages', 2));

    $this->actingAs($this->sara)
        ->get(route('messages.show', $conversation))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inbox.messages', 0)
            ->where('thread.title', 'Ali')
            ->has('thread.messages', 2));

    expect(app(ConversationService::class)->unreadTotal($this->ali))->toBe(0);
});

it('lists only reachable people as contacts', function () {
    $this->actingAs($this->ali)
        ->get(route('messages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('contacts')
            ->reloadOnly('contacts', fn (Assert $reload) => $reload
                ->where('contacts', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['Omar', 'Sara'])));
});
