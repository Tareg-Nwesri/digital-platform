<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\PostStatus;
use App\Domain\Organisation\Models\Department;
use App\Models\User;
use App\Support\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property int $id
 * @property int $department_id
 * @property string $slug
 * @property string $title_en
 * @property string|null $title_ar
 * @property string|null $excerpt_en
 * @property string|null $excerpt_ar
 * @property string|null $body_en
 * @property string|null $body_ar
 * @property PostStatus $status
 * @property Carbon|null $published_at
 * @property int|null $author_id
 * @property int|null $approved_by
 * @property-read Department $department
 */
#[Fillable([
    'department_id', 'slug', 'title_en', 'title_ar', 'excerpt_en', 'excerpt_ar', 'body_en', 'body_ar',
    'status', 'published_at', 'author_id', 'approved_by',
])]
class Post extends Model implements HasMedia
{
    use HasLocalizedFields, InteractsWithMedia, LogsActivity, SoftDeletes;

    /**
     * Files readers may download from the article.
     *
     * @var list<string>
     */
    public const DOCUMENT_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip'];

    public const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * The most photos one article may carry in its gallery.
     */
    public const MAX_PHOTOS = 30;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);

        $this->addMediaCollection('photos')
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);

        $this->addMediaCollection('documents');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('wide')
            ->fit(Fit::Crop, 1600, 640)
            ->format('webp')
            ->nonQueued()
            ->performOnCollections('cover');

        $this->addMediaConversion('card')
            ->fit(Fit::Crop, 800, 420)
            ->format('webp')
            ->nonQueued()
            ->performOnCollections('cover');

        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 600, 450)
            ->format('webp')
            ->nonQueued()
            ->performOnCollections('photos');

        $this->addMediaConversion('large')
            ->fit(Fit::Max, 1920, 1920)
            ->format('webp')
            ->nonQueued()
            ->performOnCollections('photos');
    }

    public function coverUrl(string $conversion = 'wide'): ?string
    {
        $cover = $this->getFirstMedia('cover');

        return $cover?->getUrl($cover->hasGeneratedConversion($conversion) ? $conversion : '');
    }

    /**
     * The gallery photos in upload order.
     *
     * @return list<array{id: int, caption: string|null, thumb: string, full: string}>
     */
    public function photoList(): array
    {
        return $this->getMedia('photos')
            ->map(fn (Media $media): array => [
                'id' => $media->getKey(),
                'caption' => $media->getCustomProperty('caption'),
                'thumb' => $media->getUrl($media->hasGeneratedConversion('thumb') ? 'thumb' : ''),
                'full' => $media->getUrl($media->hasGeneratedConversion('large') ? 'large' : ''),
            ])
            ->values()
            ->all();
    }

    /**
     * The downloadable documents, oldest first, with a link built by $url.
     *
     * @param  \Closure(Media): string  $url
     * @return list<array{id: int, name: string, extension: string, size: int, url: string}>
     */
    public function documentList(\Closure $url): array
    {
        return $this->getMedia('documents')
            ->map(fn (Media $media): array => [
                'id' => $media->getKey(),
                'name' => $media->name,
                'extension' => strtolower(pathinfo($media->file_name, PATHINFO_EXTENSION)),
                'size' => (int) $media->size,
                'url' => $url($media),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Published and due (the public site, phase 4).
     *
     * @param  Builder<Post>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('status', PostStatus::Published)->where('published_at', '<=', now());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('content')
            ->logOnly(['title_en', 'title_ar', 'status', 'published_at', 'department_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
