<?php

namespace App\Domain\Communication\Models;

use App\Domain\Communication\Enums\AnnouncementAudience;
use App\Domain\Organisation\Models\Department;
use App\Domain\Teams\Models\Team;
use App\Models\User;
use App\Support\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property AnnouncementAudience $audience
 * @property int|null $department_id
 * @property int|null $team_id
 * @property string $title_en
 * @property string|null $title_ar
 * @property string $body_en
 * @property string|null $body_ar
 * @property bool $is_pinned
 * @property bool $send_email
 * @property Carbon|null $published_at
 * @property int|null $author_id
 * @property-read Department|null $department
 * @property-read Team|null $team
 * @property-read User|null $author
 */
#[Fillable([
    'audience', 'department_id', 'team_id', 'title_en', 'title_ar', 'body_en', 'body_ar',
    'is_pinned', 'send_email', 'published_at', 'author_id',
])]
class Announcement extends Model
{
    use HasLocalizedFields, LogsActivity, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'is_pinned' => 'boolean',
            'send_email' => 'boolean',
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
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    /**
     * The audience in words: "Everyone", a department or a team name.
     */
    public function audienceLabel(): string
    {
        return match ($this->audience) {
            AnnouncementAudience::Everyone => __('communication.audience.everyone'),
            AnnouncementAudience::Department => (string) $this->department?->localized('name'),
            AnnouncementAudience::Team => (string) $this->team?->name,
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('communication')
            ->logOnly(['audience', 'department_id', 'team_id', 'title_en', 'title_ar', 'is_pinned'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
