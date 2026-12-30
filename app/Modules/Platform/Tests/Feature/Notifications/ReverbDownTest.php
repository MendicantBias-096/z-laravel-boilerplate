<?php

declare(strict_types=1);

namespace App\Modules\Platform\Tests\Feature\Notifications;

use App\Modules\Platform\Events\NewNotification;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class ReverbDownTest extends TestCase
{
    /** El dato ya se guardó: que la campana no se entere no es un error. */
    public function test_a_notice_that_cannot_be_sent_does_not_break_the_request(): void
    {
        $reverb = new class extends NullBroadcaster
        {
            public int $attempts = 0;

            public function broadcast(array $channels, $event, array $payload = []): void
            {
                $this->attempts++;

                throw new BroadcastException('Reverb no responde.');
            }
        };
        config(['broadcasting.default' => 'down', 'broadcasting.connections.down' => ['driver' => 'down']]);
        Broadcast::extend('down', fn (): Broadcaster => $reverb);

        broadcast(new NewNotification(1, ['title' => 'Rol actualizado']));

        $this->assertSame(1, $reverb->attempts);
    }
}
