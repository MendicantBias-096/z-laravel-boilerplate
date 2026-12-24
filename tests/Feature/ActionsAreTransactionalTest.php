<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Arch\ActionTransactions;
use Tests\TestCase;

/**
 * R22 · Que el vigilante de `Tests\TestCase` ve lo que tiene que ver.
 *
 * Los Actions del proyecto se comprueban solos, cada uno en su prueba.
 */
class ActionsAreTransactionalTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_loose_writes_in_one_call_are_a_violation(): void
    {
        $watcher = $this->watcher();

        new WritesTwice()->handle(insideTransaction: false);

        // Las dos son la misma consulta, así que se nombra una vez.
        $this->assertCount(1, $watcher->violations());
        $this->assertStringContainsString('WritesTwice', $watcher->violations()[0]);
    }

    public function test_writes_in_a_transaction_after_it_or_alone_are_not(): void
    {
        $watcher = $this->watcher();

        new WritesTwice()->handle(insideTransaction: true);
        new WritesOnce()->handle('uno');
        new WritesOnce()->handle('dos');

        $this->assertSame([], $watcher->violations());
        $this->assertDatabaseHas('platform_settings', ['key' => 'aviso']);
    }

    private function watcher(): ActionTransactions
    {
        return new ActionTransactions('/\\\\Writes(Once|Twice)$/');
    }
}

final class WritesOnce
{
    public function handle(string $key): void
    {
        Setting::query()->create(['key' => $key, 'value' => 'x']);
    }
}

final class WritesTwice
{
    public function handle(bool $insideTransaction): void
    {
        $write = function (): void {
            Setting::query()->create(['key' => 'a', 'value' => 'x']);
            Setting::query()->create(['key' => 'b', 'value' => 'x']);
        };

        if (! $insideTransaction) {
            $write();

            return;
        }

        DB::transaction(function () use ($write): void {
            $write();
            DB::afterCommit(fn () => Setting::query()->create(['key' => 'aviso', 'value' => 'x']));
        });
    }
}
