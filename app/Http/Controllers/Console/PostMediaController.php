<?php

namespace App\Http\Controllers\Console;

use App\Domain\Content\Models\Post;
use App\Http\Controllers\Controller;
use App\Http\Requests\Console\StorePostCoverRequest;
use App\Http\Requests\Console\StorePostDocumentRequest;
use App\Http\Requests\Console\StorePostPhotosRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * A news post's cover photo, photo gallery and downloadable documents.
 */
class PostMediaController extends Controller
{
    public function cover(StorePostCoverRequest $request, Post $post): RedirectResponse
    {
        $post->addMediaFromRequest('cover')->toMediaCollection('cover');
        $this->log($post, $request, 'post.cover_changed');

        return $this->done('cover_saved');
    }

    public function destroyCover(Request $request, Post $post): RedirectResponse
    {
        $this->authorize('update', $post);
        $post->clearMediaCollection('cover');
        $this->log($post, $request, 'post.cover_removed');

        return $this->done('cover_removed');
    }

    public function storePhotos(StorePostPhotosRequest $request, Post $post): RedirectResponse
    {
        /** @var list<UploadedFile> $photos */
        $photos = $request->file('photos');

        foreach ($photos as $photo) {
            $post->addMedia($photo)
                ->usingName(pathinfo($photo->getClientOriginalName(), PATHINFO_FILENAME))
                ->sanitizingFileName(fn (string $name): string => (Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'photo').'.'.Str::lower($photo->getClientOriginalExtension()))
                ->toMediaCollection('photos');
        }

        $this->log($post, $request, 'post.photos_added', ['count' => (string) count($photos)]);

        return $this->done('photos_saved');
    }

    public function destroyPhoto(Request $request, Post $post, int $media): RedirectResponse
    {
        $this->authorize('update', $post);
        $post->media()->where('collection_name', 'photos')->findOrFail($media)->delete();
        $this->log($post, $request, 'post.photo_removed');

        return $this->done('photo_removed');
    }

    public function storeDocument(StorePostDocumentRequest $request, Post $post): RedirectResponse
    {
        $file = $request->file('document');
        $title = filled($request->input('title'))
            ? Str::squish((string) $request->input('title'))
            : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $post->addMediaFromRequest('document')
            ->usingName($title)
            ->sanitizingFileName(fn (string $name): string => (Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'document').'.'.Str::lower($file->getClientOriginalExtension()))
            ->toMediaCollection('documents');
        $this->log($post, $request, 'post.document_added', ['name' => $title]);

        return $this->done('document_saved');
    }

    public function destroyDocument(Request $request, Post $post, int $media): RedirectResponse
    {
        $this->authorize('update', $post);
        $document = $post->media()->where('collection_name', 'documents')->findOrFail($media);
        $document->delete();
        $this->log($post, $request, 'post.document_removed', ['name' => $document->name]);

        return $this->done('document_removed');
    }

    /**
     * @param  array<string, string>  $properties
     */
    private function log(Post $post, Request $request, string $name, array $properties = []): void
    {
        activity('content')->performedOn($post)->causedBy($request->user())
            ->withProperties($properties)->event($name)->log(Str::headline(Str::after($name, 'post.')));
    }

    private function done(string $key): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('content.flash.'.$key)]);

        return back();
    }
}
