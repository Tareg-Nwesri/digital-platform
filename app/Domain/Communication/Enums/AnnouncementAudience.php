<?php

namespace App\Domain\Communication\Enums;

enum AnnouncementAudience: string
{
    case Everyone = 'everyone';
    case Department = 'department';
    case Team = 'team';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
