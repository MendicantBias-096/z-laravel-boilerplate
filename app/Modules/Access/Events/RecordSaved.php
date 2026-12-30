<?php

declare(strict_types=1);

namespace App\Modules\Access\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Alguien guardó un usuario o un rol. Va al navegador de quien lo tiene abierto, y dice
 * qué campos cambiaron sin decir a qué.
 */
final class RecordSaved implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    use InteractsWithSockets;

    /**
     * @param  array{id: int, name: string, photo: string|null}  $by
     * @param  list<string>  $fields
     */
    public function __construct(
        private readonly string $channel,
        public readonly array $by,
        public readonly array $fields,
    ) {}

    /** @return list<PresenceChannel> */
    public function broadcastOn(): array
    {
        return [new PresenceChannel($this->channel)];
    }

    public function broadcastAs(): string
    {
        return 'record-saved';
    }
}
