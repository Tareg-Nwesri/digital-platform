<?php

namespace App\Http\Middleware;

use App\Domain\Access\Services\Navigation;
use App\Domain\Access\Services\WorkspaceProps;
use App\Domain\Communication\Services\AnnouncementService;
use App\Domain\Communication\Services\ConversationService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Spatie\Honeypot\Honeypot;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
            'auth' => fn (): array => [
                'user' => $request->user(),
                'impersonating' => $this->impersonating(),
                'workspaces' => app(WorkspaceProps::class)->switcher($request->user()),
            ],
            'workspace' => fn (): ?array => app(WorkspaceProps::class)->workspace(),
            'can' => fn (): array => app(WorkspaceProps::class)->can($request->user()),
            'features' => fn (): array => app(WorkspaceProps::class)->features(),
            'nav' => fn (): array => app(Navigation::class)->for($request->user()),
            'inbox' => fn (): ?array => $this->inbox($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'honeypot' => fn (): array => (new Honeypot(config('honeypot')))->toArray(),
            'turnstile' => fn (): array => [
                'enabled' => (bool) config('turnstile.enabled'),
                'siteKey' => config('turnstile.sitekey'),
            ],
        ];
    }

    /**
     * Unread counts for the sidebar badges and the pinned announcement
     * banner (LLD 12 §5). Refreshed by the messages page's poll.
     *
     * @return array{messages: int, announcements: int, banner: array{id: int, title: string, body: string}|null}|null
     */
    private function inbox(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $announcements = app(AnnouncementService::class);
        $banner = $announcements->banner($user);

        return [
            'messages' => app(ConversationService::class)->unreadTotal($user),
            'announcements' => $announcements->unreadFor($user)->count(),
            'banner' => $banner === null ? null : [
                'id' => $banner->getKey(),
                'title' => (string) $banner->localized('title'),
                'body' => Str::limit((string) $banner->localized('body'), 200),
            ],
        ];
    }

    /**
     * Data for the "acting as" banner while the super admin impersonates someone.
     *
     * @return array{originalName: string}|null
     */
    private function impersonating(): ?array
    {
        $manager = app('impersonate');

        if (! $manager->isImpersonating()) {
            return null;
        }

        $original = User::query()->find($manager->getImpersonatorId());

        return $original === null ? null : ['originalName' => $original->name];
    }
}
