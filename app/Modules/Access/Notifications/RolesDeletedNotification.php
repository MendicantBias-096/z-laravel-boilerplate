<?php

declare(strict_types=1);

namespace App\Modules\Access\Notifications;

use App\Modules\Platform\Notifications\BaseNotification;

/** Al borrar varios se avisa una vez con la cuenta, no una vez por rol. */
class RolesDeletedNotification extends BaseNotification
{
    protected ?string $event = 'role_deleted';

    public function __construct(
        private readonly int $count,
    ) {}

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('access::notifications.role_deleted_title'),
            'message' => trans_choice('access::notifications.role_deleted_bulk', $this->count),
            'url' => route('access.roles.index'),
            'type' => 'role.deleted',
        ];
    }
}
