<?php

namespace App\Http\Controllers\Communication;

use App\Domain\Communication\Models\Conversation;
use App\Domain\Communication\Models\Message;
use App\Domain\Communication\Services\ContactRules;
use App\Domain\Communication\Services\ConversationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communication\ReplyRequest;
use App\Http\Requests\Communication\StartConversationRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Internal messaging (LLD 12 §3). Conversations are never opened through
 * Gate: the super admin may message anyone but not read other people's
 * conversations, so ConversationService::canView decides and answers 404.
 */
class MessageController extends Controller
{
    private const THREAD_LIMIT = 100;

    public function __construct(
        private readonly ConversationService $conversations,
        private readonly ContactRules $rules,
    ) {}

    public function index(Request $request): Response
    {
        return $this->page($request->user(), null);
    }

    public function show(Request $request, Conversation $conversation): Response
    {
        $user = $request->user();
        abort_unless($this->conversations->canView($conversation, $user), 404);

        $this->conversations->markRead($conversation, $user);

        return $this->page($user, $conversation);
    }

    public function store(StartConversationRequest $request): RedirectResponse
    {
        $conversation = $this->conversations->start(
            $request->user(),
            array_map('intval', $request->validated('recipients')),
            (string) $request->validated('body'),
            $request->validated('title'),
        );

        return to_route('messages.show', $conversation);
    }

    public function reply(ReplyRequest $request, Conversation $conversation): RedirectResponse
    {
        abort_unless($this->conversations->canView($conversation, $request->user()), 404);

        $this->conversations->send($conversation, $request->user(), (string) $request->validated('body'));

        return to_route('messages.show', $conversation);
    }

    private function page(User $user, ?Conversation $current): Response
    {
        $this->conversations->ensureChannels($user);

        return Inertia::render('messages/Index', [
            'conversations' => fn (): array => $this->list($user),
            'thread' => fn (): ?array => $current === null ? null : $this->thread($current, $user),
            'contacts' => Inertia::optional(fn (): array => $this->rules->contacts($user)
                ->orderBy('name_en')
                ->limit(500)
                ->get()
                ->map(fn (User $contact): array => ['id' => $contact->getKey(), 'name' => $contact->name, 'email' => $contact->email])
                ->all()),
        ]);
    }

    /**
     * @return list<array{id: int, type: string, title: string, preview: string|null, lastMessageAt: string|null, unread: int}>
     */
    private function list(User $user): array
    {
        $conversations = $this->conversations->visibleTo($user)
            ->with(['participants', 'department', 'team'])
            ->orderByRaw('last_message_at IS NULL')
            ->orderByDesc('last_message_at')
            ->orderBy('id')
            ->get();

        $ids = $conversations->modelKeys();
        $unread = $this->conversations->unreadCounts($user, $ids);
        $latest = Message::query()
            ->whereIn('id', Message::query()->selectRaw('MAX(id)')->whereIn('conversation_id', $ids)->groupBy('conversation_id'))
            ->get()
            ->keyBy('conversation_id');

        return $conversations->map(fn (Conversation $conversation): array => [
            'id' => $conversation->getKey(),
            'type' => $conversation->type->value,
            'title' => $this->conversations->titleFor($conversation, $user),
            'preview' => ($message = $latest->get($conversation->getKey())) ? Str::limit($message->body, 80) : null,
            'lastMessageAt' => $conversation->last_message_at?->toIso8601String(),
            'unread' => $unread[$conversation->getKey()] ?? 0,
        ])->values()->all();
    }

    /**
     * @return array{id: int, type: string, title: string, members: list<string>, messages: list<array{id: int, body: string, author: string|null, mine: bool, sentAt: string|null}>}
     */
    private function thread(Conversation $conversation, User $user): array
    {
        $conversation->loadMissing(['participants', 'department', 'team']);

        $messages = $conversation->messages()
            ->with('author')
            ->latest('id')
            ->limit(self::THREAD_LIMIT)
            ->get()
            ->reverse()
            ->map(fn (Message $message): array => [
                'id' => $message->getKey(),
                'body' => $message->body,
                'author' => $message->author?->name,
                'mine' => $message->user_id === $user->getKey(),
                'sentAt' => $message->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'id' => $conversation->getKey(),
            'type' => $conversation->type->value,
            'title' => $this->conversations->titleFor($conversation, $user),
            'members' => $conversation->type->isChannel()
                ? []
                : $conversation->participants->pluck('name')->values()->all(),
            'messages' => $messages,
        ];
    }
}
