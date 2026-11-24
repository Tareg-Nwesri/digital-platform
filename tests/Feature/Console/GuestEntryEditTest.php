<?php

use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Events\Enums\RegistrationStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\EventCategory;
use App\Domain\Events\Models\EventRegistration;
use App\Domain\Events\Services\RegistrationService;
use App\Domain\Organisation\Services\DepartmentService;
use App\Domain\Teams\Models\Team;
use App\Domain\Teams\Services\TeamMemberService;
use App\Models\User;
use Database\Seeders\PermissionCatalogueSeeder;
use Database\Seeders\TierSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Organisers correct entries that teams sent through the public
 * registration form: team, category, contact, robot and members.
 */

beforeEach(function () {
    Storage::fake('public');
    $this->seed([PermissionCatalogueSeeder::class, TierSeeder::class]);
    Carbon::setTestNow('2027-02-01 10:00:00');

    $this->department = app(DepartmentService::class)->create(['name_en' => 'Events']);
    $this->event = Event::factory()->for($this->department)->open()->create([
        'slug' => 'robot-cup',
        'starts_at' => '2027-03-10 08:00:00',
        'ends_at' => '2027-03-10 18:00:00',
        'registration_opens_at' => '2027-01-15 00:00:00',
        'registration_closes_at' => '2027-03-01 00:00:00',
    ]);
    $this->junior = EventCategory::factory()->for($this->event)->create(['name_en' => 'Junior', 'members_min' => 2, 'members_max' => 3, 'age_min' => 10, 'age_max' => 15]);
    $this->senior = EventCategory::factory()->for($this->event)->create(['name_en' => 'Senior', 'members_min' => 1, 'members_max' => 4]);

    $this->post('/en/events/robot-cup/register', [
        'category_id' => $this->junior->getKey(),
        'team_name' => 'Desert Foxes',
        'city' => 'Tripoli',
        'contact_name' => 'Salma Ali',
        'contact_email' => 'salma@example.com',
        'contact_phone' => '+218 91 123 4567',
        'robot_name' => 'Fox One',
        'members' => [
            ['name' => 'Omar Salem', 'birthdate' => '2014-05-01'],
            ['name' => 'Huda Salem', 'birthdate' => '2013-09-20'],
        ],
    ])->assertRedirect();

    $this->registration = EventRegistration::query()->sole();
    $this->organiser = User::factory()->create();
    app(WorkspaceContext::class)->within(Workspace::platform(), fn () => $this->organiser->assignRole(User::SUPER_ADMIN));
    $this->organiser = $this->organiser->fresh();
});

/**
 * The entry as the edit form sends it back, with changes on top.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function editedEntry(array $overrides = []): array
{
    $members = test()->registration->members()->orderBy('users.id')->get();

    return array_replace([
        'category_id' => test()->junior->getKey(),
        'team_name' => 'Desert Foxes',
        'city' => 'Tripoli',
        'contact_name' => 'Salma Ali',
        'contact_email' => 'salma@example.com',
        'contact_phone' => '+218 91 123 4567',
        'robot_name' => 'Fox One',
        'members' => $members->map(fn (User $member): array => [
            'id' => $member->getKey(),
            'name' => $member->name_en,
            'birthdate' => $member->birthdate->toDateString(),
        ])->all(),
    ], $overrides);
}

it('gives the organisers the entry as it was sent', function () {
    $this->actingAs($this->organiser)->get(route('console.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('registrations.0.edit.teamName', 'Desert Foxes')
            ->where('registrations.0.edit.robotName', 'Fox One')
            ->where('registrations.0.edit.contact.editable', true)
            ->where('registrations.0.edit.categoryLocked', false)
            ->has('registrations.0.edit.members', 2)
            ->where('registrations.0.edit.members.0.birthdate', '2014-05-01'));
});

it('saves corrections to the team, contact, robot, category and logo', function () {
    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), editedEntry([
            'category_id' => $this->senior->getKey(),
            'team_name' => 'Desert Falcons',
            'city' => 'Misrata',
            'contact_name' => 'Salma A. Ali',
            'contact_email' => 'salma.ali@example.com',
            'contact_phone' => '+218 92 000 1111',
            'robot_name' => 'Falcon One',
            'logo' => UploadedFile::fake()->image('falcons.png', 300, 300),
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $registration = $this->registration->fresh();
    $team = $registration->team;
    $captain = app(TeamMemberService::class)->captain($team);

    expect($team->name)->toBe('Desert Falcons')
        ->and($team->location)->toBe('Misrata')
        ->and($team->getMedia('logo'))->toHaveCount(1)
        ->and($registration->category_id)->toBe($this->senior->getKey())
        ->and($registration->robots->pluck('name')->all())->toBe(['Falcon One'])
        ->and($captain->email)->toBe('salma.ali@example.com')
        ->and($captain->phone)->toBe('+218 92 000 1111')
        ->and($captain->name_en)->toBe('Salma A. Ali');
});

it('renames, adds and removes members', function () {
    $entry = editedEntry();
    $entry['members'][0]['name'] = 'Omar S. Salem';
    $dropped = $entry['members'][1]['id'];
    $entry['members'][1] = ['name' => 'Laila Salem', 'birthdate' => '2015-01-10'];

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), $entry)
        ->assertSessionHasNoErrors();

    $registration = $this->registration->fresh();
    expect($registration->members->pluck('name_en')->sort()->values()->all())->toBe(['Laila Salem', 'Omar S. Salem'])
        ->and($registration->team->hasMember(User::query()->findOrFail($dropped)))->toBeFalse();
});

it('refreshes the member list of an approved entry and locks its category', function () {
    app(RegistrationService::class)->approve($this->registration, null, $this->organiser);

    $entry = editedEntry();
    $entry['members'][0]['name'] = 'Omar S. Salem';

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), $entry)
        ->assertSessionHasNoErrors();

    expect(collect($this->registration->fresh()->members_snapshot)->pluck('name')->all())->toContain('Omar S. Salem');

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), editedEntry(['category_id' => $this->senior->getKey()]))
        ->assertSessionHasErrors('category_id');
});

it('leaves an existing account’s contact details alone', function () {
    $captain = app(TeamMemberService::class)->captain($this->registration->team);
    $captain->forceFill(['password' => 'secret-password'])->save();

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), editedEntry(['contact_email' => 'someone@example.com']))
        ->assertSessionHasNoErrors();

    expect($captain->fresh()->email)->toBe('salma@example.com');
});

it('refuses a name another entry already uses and a member count the category does not allow', function () {
    $other = Team::factory()->create(['name' => 'Sand Hawks']);
    EventRegistration::query()->create([
        'event_id' => $this->event->getKey(), 'category_id' => $this->junior->getKey(), 'team_id' => $other->getKey(),
        'source' => 'applied', 'status' => RegistrationStatus::Pending,
    ]);

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), editedEntry(['team_name' => 'sand hawks']))
        ->assertSessionHasErrors('team_name');

    $entry = editedEntry();
    $entry['members'] = [$entry['members'][0]];

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), $entry)
        ->assertSessionHasErrors('members');
});

it('is closed to people who cannot edit the event and to entries that are no longer open', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('console.registrations.update', $this->registration), editedEntry())
        ->assertForbidden();

    app(RegistrationService::class)->reject($this->registration, 'Incomplete', $this->organiser);

    $this->actingAs($this->organiser)
        ->post(route('console.registrations.update', $this->registration), editedEntry())
        ->assertSessionHasErrors('registration');
});
