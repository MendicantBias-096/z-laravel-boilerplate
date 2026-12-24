<?php

declare(strict_types=1);

namespace App\Modules\Platform\Notifications;

use App\Modules\Platform\Services\NotificationsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

abstract class BaseNotification extends Notification
{
    use Queueable;

    /**
     * Evento que el módulo declara en su `Config/notifications.php`.
     * Si se define, los canales se resuelven automáticamente desde el config.
     */
    protected ?string $event = null;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        if ($this->event) {
            return NotificationsService::channelsFor($this->event);
        }

        return ['database'];
    }

    /** @return array<string, mixed> */
    abstract public function toDatabase(object $notifiable): array;
}
