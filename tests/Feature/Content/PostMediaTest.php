<?php

use App\Domain\Access\Models\Workspace;
use App\Domain\Access\Services\WorkspaceContext;
use App\Domain\Content\Models\Post;
use App\Domain\Content\Services\PostService;
use App\Domain\Organisation\Services\DepartmentService;
use App\Models\User;
use Database\Seeders\PermissionCatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * News post media: a cover photo, a photo gallery and downloadable
 * documents. Editors upload them in the console; visitors see them on the
 * public article and download the documents of published posts only.
 */

beforeEach(function () {
    Storage::fake('public');
    $this->seed(PermissionCatalogueSeeder::class);

    $this->admin = User::factory()->create();
    app(WorkspaceContext::class)->within(Workspace::platform(), fn () => $this->admin->assignRole(User::SUPER_ADMIN));

    $department = app(DepartmentService::class)->create(['name_en' => 'Media']);
    $this->posts = app(PostService::class);
    $this->post = $this->posts->create([
        'department_id' => $department->id,
        'title_en' => 'DRB championship accredited',
        'body_en' => '<p>The championship is now official.</p>',
    ], $this->admin);
});

it('uploads, replaces and removes the cover photo', function () {
    $this->actingAs($this->admin)
        ->post(route('console.posts.cover', $this->post), ['cover' => UploadedFile::fake()->image('first.jpg', 1600, 900)])
        ->assertRedirect();
    $this->actingAs($this->admin)
        ->post(route('console.posts.cover', $this->post), ['cover' => UploadedFile::fake()->image('second.png', 1200, 600)])
        ->assertRedirect();

    $media = $this->post->fresh()->getMedia('cover');
    expect($media)->toHaveCount(1)
        ->and($media->first()->file_name)->toBe('second.png');

    $this->actingAs($this->admin)->delete(route('console.posts.cover.destroy', $this->post))->assertRedirect();

    expect($this->post->fresh()->getMedia('cover'))->toBeEmpty();
});

it('adds several photos at once and removes one', function () {
    $this->actingAs($this->admin)
        ->post(route('console.posts.photos.store', $this->post), ['photos' => [
            UploadedFile::fake()->image('one.jpg', 1200, 900),
            UploadedFile::fake()->image('two.png', 1200, 900),
        ]])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $photos = $this->post->fresh()->getMedia('photos');
    expect($photos)->toHaveCount(2);

    $this->actingAs($this->admin)
        ->delete(route('console.posts.photos.destroy', [$this->post, $photos->first()->getKey()]))
        ->assertRedirect();

    expect($this->post->fresh()->getMedia('photos'))->toHaveCount(1);
});

it('refuses photos that are not images', function () {
    $this->actingAs($this->admin)
        ->post(route('console.posts.photos.store', $this->post), ['photos' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])
        ->assertSessionHasErrors('photos.0');
});

it('uploads documents with a title and refuses unsafe ones', function () {
    $this->actingAs($this->admin)
        ->post(route('console.posts.documents.store', $this->post), [
            'document' => UploadedFile::fake()->create('statement.pdf', 300, 'application/pdf'),
            'title' => 'Press release',
        ])
        ->assertRedirect();

    expect($this->post->fresh()->getFirstMedia('documents')->name)->toBe('Press release');

    $this->actingAs($this->admin)
        ->post(route('console.posts.documents.store', $this->post), ['document' => UploadedFile::fake()->create('evil.php', 1, 'application/x-php')])
        ->assertSessionHasErrors('document');
});

it('lets only post editors manage media', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('console.posts.photos.store', $this->post), ['photos' => [UploadedFile::fake()->image('a.jpg')]])
        ->assertForbidden();
});

it('refuses deleting a photo of another post', function () {
    $other = $this->posts->create(['department_id' => $this->post->department_id, 'title_en' => 'Other'], $this->admin);
    $photo = $other->addMedia(UploadedFile::fake()->image('a.jpg'))->toMediaCollection('photos');

    $this->actingAs($this->admin)
        ->delete(route('console.posts.photos.destroy', [$this->post, $photo->getKey()]))
        ->assertNotFound();
});

it('shows the body, cover, photos and documents on the public article', function () {
    $this->post->addMedia(UploadedFile::fake()->image('cover.jpg', 1600, 900))->toMediaCollection('cover');
    $this->post->addMedia(UploadedFile::fake()->image('team.jpg', 1200, 900))->toMediaCollection('photos');
    $this->post->addMedia(UploadedFile::fake()->create('statement.pdf', 300, 'application/pdf'))
        ->usingName('Press release')->toMediaCollection('documents');
    $this->posts->publish($this->post, null, $this->admin);

    $this->get('/ar/news/'.$this->post->slug)
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/news/Show')
            ->where('post.body', '<p>The championship is now official.</p>')
            ->whereType('post.cover', 'string')
            ->has('post.photos', 1)
            ->whereType('post.photos.0.full', 'string')
            ->where('post.documents.0.name', 'Press release')
            ->where('post.documents.0.extension', 'pdf'));

    $this->get('/en/news')
        ->assertInertia(fn (Assert $page) => $page->whereType('posts.data.0.image', 'string'));
});

it('lets visitors download documents of published posts only', function () {
    $document = $this->post->addMedia(UploadedFile::fake()->create('statement.pdf', 30, 'application/pdf'))
        ->toMediaCollection('documents');

    $this->get("/en/news/{$this->post->slug}/documents/{$document->getKey()}")->assertNotFound();

    $this->posts->publish($this->post, null, $this->admin);

    $this->get("/en/news/{$this->post->slug}/documents/{$document->getKey()}")
        ->assertOk()
        ->assertDownload('statement.pdf');
});
