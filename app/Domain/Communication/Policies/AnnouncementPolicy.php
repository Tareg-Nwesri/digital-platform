<?php

namespace App\Domain\Communication\Policies;

use App\Domain\Communication\Models\Announcement;
use App\Domain\Communication\Services\AnnouncementService;
use App\Models\User;

/**
 * Who may post and edit announcements (LLD 12 §4). The super admin passes
 * through Gate::before. Conversations are not gated here: the super admin
 * must not read other people's messages, so ConversationService decides.
 */
class AnnouncementPolicy
{
    public function __construct(private readonly AnnouncementService $announcements) {}

    public function create(User $user): bool
    {
        return $this->announcements->canPost($user);
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $announcement->author_id === $user->getKey()
            && $this->announcements->canPostTo($user, $announcement->audience, $announcement->department_id, $announcement->team_id);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->update($user, $announcement);
    }
}
