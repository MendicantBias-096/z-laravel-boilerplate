<?php

declare(strict_types=1);

namespace App\Modules\Platform\Tests\Feature\Notifications;

use App\Modules\Access\Models\User;
use App\Modules\Platform\Livewire\Notifications\Index;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PaginacionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Con más de una página la pantalla entera reventaba: pedía el paginador
     * de TallStackUI 3, una vista que la versión 4 ya no trae (ZBLP-21).
     */
    public function test_the_list_renders_when_there_is_more_than_one_page(): void
    {
        $user = $this->createAdmin();
        $this->actingAs($user);

        foreach (range(1, 26) as $number) {
            $this->notify($user, $number);
        }

        Livewire::test(Index::class)
            ->assertSee('Aviso 01')
            ->assertDontSee('Aviso 26')
            ->call('nextPage')
            ->assertSee('Aviso 26')
            ->assertDontSee('Aviso 01');
    }

    public function test_more_rows_do_not_mean_more_queries(): void
    {
        $user = $this->createAdmin();
        $this->actingAs($user);

        $this->assertQueriesDoNotGrowWithRows(Index::class, fn (int $number) => $this->notify($user, $number));
    }

    private function notify(User $user, int $number): void
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid7(),
            'type' => 'aviso-de-prueba',
            'data' => ['title' => sprintf('Aviso %02d', $number), 'message' => 'Texto'],
            'created_at' => now()->subMinutes($number),
        ]);
    }
}
