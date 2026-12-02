<?php

namespace App\Domain\Communication\Enums;

enum ConversationType: string
{
    case Direct = 'direct';
    case Group = 'group';
    case Department = 'department';
    case Team = 'team';

    /**
     * Channels belong to a department or team; access follows membership.
     */
    public function isChannel(): bool
    {
        return in_array($this, [self::Department, self::Team], true);
    }
}
