<?php

declare(strict_types=1);

namespace App\Modules\Access\Notifications;

use App\Modules\Platform\Notifications\BaseNotification;

/** Una acción masiva avisa una vez con la cuenta, no una vez por usuario. */
class UsersChangedNotification extends BaseNotification
{
    /** @param  'user_updated'|'user_archived'|'user_deleted'  $event  El mismo que avisa de uno solo. */
    public function __construct(
        protected ?string $event,
        private readonly int $count,
    ) {}

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __("access::notifications.{$this->event}_title"),
            'message' => trans_choice("access::notifications.{$this->event}_bulk", $this->count),
            'url' => route('access.users.index'),
            'type' => str_replace('_', '.', (string) $this->event),
        ];
    }
}
