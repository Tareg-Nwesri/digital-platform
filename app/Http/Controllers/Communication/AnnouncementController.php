<?php

namespace App\Http\Controllers\Communication;

use App\Domain\Communication\Models\Announcement;
use App\Domain\Communication\Services\AnnouncementService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communication\AnnouncementRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The announcement feed and the form to post one (LLD 12 §4).
 */
class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $announcements) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $unreadIds = $this->announcements->unreadFor($user)->pluck('id')->all();

        $page = $this->announcements->visibleTo($user)
            ->with(['author', 'department', 'team'])
            ->orderByDesc('is_pinned')
            ->latest('published_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $this->announcements->markRead($user, array_intersect($page->getCollection()->modelKeys(), $unreadIds));

        return Inertia::render('announcements/Index', [
            'announcements' => $page->through(fn (Announcement $announcement): array => [
                ...$this->row($announcement),
                'isNew' => in_array($announcement->getKey(), $unreadIds, true),
                'canEdit' => $user->can('update', $announcement),
            ]),
            'canCreate' => $user->can('create', Announcement::class),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Announcement::class);

        return Inertia::render('announcements/Form', [
            'announcement' => null,
            'audiences' => $this->announcements->audiencesFor($request->user()),
        ]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        $announcement = $this->announcements->publish($request->validated(), $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __($announcement->send_email ? 'communication.flash.published_emailed' : 'communication.flash.published'),
        ]);

        return to_route('announcements.index');
    }

    public function edit(Request $request, Announcement $announcement): Response
    {
        $this->authorize('update', $announcement);

        return Inertia::render('announcements/Form', [
            'announcement' => [
                'id' => $announcement->getKey(),
                'audience' => $announcement->audience->value,
                'department_id' => $announcement->department_id,
                'team_id' => $announcement->team_id,
                'title_en' => $announcement->title_en,
                'title_ar' => $announcement->title_ar,
                'body_en' => $announcement->body_en,
                'body_ar' => $announcement->body_ar,
                'is_pinned' => $announcement->is_pinned,
            ],
            'audiences' => $this->announcements->audiencesFor($request->user()),
        ]);
    }

    public function update(AnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $this->announcements->update($announcement, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('communication.flash.updated')]);

        return to_route('announcements.index');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorize('delete', $announcement);

        $this->announcements->delete($announcement);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('communication.flash.deleted')]);

        return to_route('announcements.index');
    }

    /**
     * Dismiss the banner: mark one announcement read.
     */
    public function read(Request $request, Announcement $announcement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->announcements->visibleTo($user)->whereKey($announcement->getKey())->exists(), 404);

        $this->announcements->markRead($user, [$announcement->getKey()]);

        return back();
    }

    /**
     * @return array{id: int, title: string, body: string, audience: string, author: string|null, isPinned: bool, publishedAt: string|null}
     */
    private function row(Announcement $announcement): array
    {
        return [
            'id' => $announcement->getKey(),
            'title' => (string) $announcement->localized('title'),
            'body' => (string) $announcement->localized('body'),
            'audience' => $announcement->audienceLabel(),
            'author' => $announcement->author instanceof User ? $announcement->author->name : null,
            'isPinned' => $announcement->is_pinned,
            'publishedAt' => $announcement->published_at?->toIso8601String(),
        ];
    }
}
