<?php

namespace App\Domain\Communication\Services;

use App\Domain\Communication\Enums\ConversationType;
use App\Domain\Communication\Models\Conversation;
use App\Domain\Communication\Models\Message;
use App\Domain\Organisation\Models\Department;
use App\Domain\Teams\Enums\TeamStatus;
use App\Domain\Teams\Models\Team;
use App\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Direct and group conversations plus one channel per department and team
 * (LLD 12 §3). Channel access follows current membership, never stored rows.
 */
final class ConversationService
{
    public function __construct(
        private readonly ContactRules $rules,
        private readonly MembershipScope $scope,
    ) {}

    /**
     * Start (or reuse, for one recipient) a conversation and send the first message.
     *
     * @param  list<int>  $recipientIds
     */
    public function start(User $from, array $recipientIds, string $body, ?string $title = null): Conversation
    {
        $recipients = User::query()->whereKey(array_values(array_unique($recipientIds)))->get();

        if ($recipients->isEmpty() || $recipients->count() !== count(array_unique($recipientIds))) {
            throw DomainRuleViolation::with(['recipients' => __('communication.errors.recipients_missing')]);
        }

        foreach ($recipients as $recipient) {
            if (! $this->rules->canStart($from, $recipient)) {
                throw DomainRuleViolation::with(['recipients' => __('communication.errors.not_allowed', ['name' => $recipient->name])]);
            }
        }

        return DB::transaction(function () use ($from, $recipients, $body, $title): Conversation {
            $conversation = $recipients->count() === 1
                ? $this->direct($from, $recipients->first())
                : $this->group($from, $recipients, $title);

            $this->send($conversation, $from, $body);

            return $conversation;
        });
    }

    public function send(Conversation $conversation, User $author, string $body): Message
    {
        return DB::transaction(function () use ($conversation, $author, $body): Message {
            $message = $conversation->messages()->create([
                'user_id' => $author->getKey(),
                'body' => trim($body),
            ]);

            $conversation->forceFill(['last_message_at' => $message->created_at])->save();
            $this->markRead($conversation, $author);

            return $message;
        });
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        $lastId = $conversation->messages()->max('id');

        $conversation->participants()->syncWithoutDetaching([
            $user->getKey() => ['last_read_message_id' => $lastId],
        ]);
    }

    public function canView(Conversation $conversation, User $user): bool
    {
        return match ($conversation->type) {
            ConversationType::Department => $conversation->department !== null && $conversation->department->hasMember($user),
            ConversationType::Team => $conversation->team !== null && $conversation->team->hasMember($user),
            default => $conversation->hasParticipant($user),
        };
    }

    /**
     * Every conversation the user may open, channels included.
     *
     * @return Builder<Conversation>
     */
    public function visibleTo(User $user): Builder
    {
        $departmentIds = $this->scope->departmentIds($user);
        $teamIds = $this->scope->teamIds($user);

        return Conversation::query()->where(function (Builder $query) use ($user, $departmentIds, $teamIds): void {
            $query->where(fn (Builder $q) => $q
                ->whereIn('type', [ConversationType::Direct, ConversationType::Group])
                ->whereHas('participants', fn (Builder $p) => $p->whereKey($user->getKey())));

            if ($departmentIds !== []) {
                $query->orWhere(fn (Builder $q) => $q->where('type', ConversationType::Department)->whereIn('department_id', $departmentIds));
            }

            if ($teamIds !== []) {
                $query->orWhere(fn (Builder $q) => $q->where('type', ConversationType::Team)->whereIn('team_id', $teamIds));
            }
        });
    }

    /**
     * Make sure each of the user's departments and active teams has its channel.
     */
    public function ensureChannels(User $user): void
    {
        foreach ($this->scope->departmentIds($user) as $departmentId) {
            Conversation::query()->firstOrCreate(
                ['type' => ConversationType::Department, 'department_id' => $departmentId],
            );
        }

        $teamIds = Team::query()
            ->whereKey($this->scope->teamIds($user))
            ->where('status', '!=', TeamStatus::Archived)
            ->pluck('id');

        foreach ($teamIds as $teamId) {
            Conversation::query()->firstOrCreate(
                ['type' => ConversationType::Team, 'team_id' => $teamId],
            );
        }
    }

    /**
     * Unread messages per conversation, from other people only.
     *
     * @param  list<int>  $conversationIds
     * @return array<int, int>
     */
    public function unreadCounts(User $user, array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return Message::query()
            ->leftJoin('conversation_participants as reader', function ($join) use ($user): void {
                $join->on('reader.conversation_id', '=', 'messages.conversation_id')
                    ->where('reader.user_id', '=', $user->getKey());
            })
            ->whereIn('messages.conversation_id', $conversationIds)
            ->where(fn (Builder $q) => $q->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->getKey()))
            ->whereRaw('messages.id > COALESCE(reader.last_read_message_id, 0)')
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, COUNT(*) as unread')
            ->pluck('unread', 'messages.conversation_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function unreadTotal(User $user): int
    {
        $ids = array_map('intval', $this->visibleTo($user)->pluck('id')->all());

        return array_sum($this->unreadCounts($user, $ids));
    }

    /**
     * The conversation's name for this viewer: the channel, the title, or the other people.
     */
    public function titleFor(Conversation $conversation, User $viewer): string
    {
        return match ($conversation->type) {
            ConversationType::Department => (string) $conversation->department?->localized('name'),
            ConversationType::Team => (string) $conversation->team?->name,
            default => filled($conversation->title)
                ? (string) $conversation->title
                : $this->others($conversation, $viewer)->pluck('name')->join(', '),
        };
    }

    /**
     * @return Collection<int, User>
     */
    public function others(Conversation $conversation, User $viewer): Collection
    {
        return $conversation->participants->reject(fn (User $user): bool => $user->is($viewer))->values();
    }

    private function direct(User $from, User $to): Conversation
    {
        $existing = Conversation::query()
            ->where('type', ConversationType::Direct)
            ->whereHas('participants', fn (Builder $q) => $q->whereKey($from->getKey()))
            ->whereHas('participants', fn (Builder $q) => $q->whereKey($to->getKey()))
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $conversation = Conversation::query()->create([
            'type' => ConversationType::Direct,
            'created_by' => $from->getKey(),
        ]);

        $conversation->participants()->attach([
            $from->getKey() => ['joined_at' => now()],
            $to->getKey() => ['joined_at' => now()],
        ]);

        return $conversation;
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function group(User $from, Collection $recipients, ?string $title): Conversation
    {
        $conversation = Conversation::query()->create([
            'type' => ConversationType::Group,
            'title' => filled($title) ? trim((string) $title) : null,
            'created_by' => $from->getKey(),
        ]);

        $conversation->participants()->attach(
            $recipients->push($from)->mapWithKeys(fn (User $user): array => [$user->getKey() => ['joined_at' => now()]])->all(),
        );

        return $conversation;
    }
}
