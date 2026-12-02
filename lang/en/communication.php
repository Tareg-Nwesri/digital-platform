<?php

return [
    'audience' => [
        'everyone' => 'Everyone',
    ],
    'errors' => [
        'recipients_missing' => 'Choose at least one person who can receive messages.',
        'not_allowed' => 'You cannot start a conversation with :name.',
        'audience_not_allowed' => 'You cannot post an announcement to this audience.',
    ],
    'flash' => [
        'published' => 'Announcement published.',
        'published_emailed' => 'Announcement published. E-mails are on their way.',
        'updated' => 'Announcement updated.',
        'deleted' => 'Announcement deleted.',
    ],
    'mail' => [
        'subject' => 'Announcement: :title',
        'intro' => 'A new announcement for :audience:',
        'action' => 'Open announcements',
    ],
];
