<?php

declare(strict_types=1);

namespace App\Modules\Access\Notifications;

use App\Modules\Platform\Notifications\BaseNotification;

/** Alguien salió de la lista: se archivó o se eliminó. */
class UserDeletedNotification extends BaseNotification
{
    /** @param  'user_deleted'|'user_archived'  $event */
    public function __construct(
        private readonly string $userName,
        protected ?string $event = 'user_deleted',
    ) {}

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __("access::notifications.{$this->event}_title"),
            'message' => __("access::notifications.{$this->event}_message", [
                'name' => $this->userName,
            ]),
            'url' => route('access.users.index'),
            'type' => str_replace('_', '.', (string) $this->event),
        ];
    }
}
