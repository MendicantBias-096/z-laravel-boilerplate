<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\User;
use App\Modules\Platform\Exceptions\RecordInUseException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lo que otro registro usa tampoco se archiva (R59).
 *
 * Usa `sessions` como si un módulo hubiera declarado que apunta a `users`: tiene la
 * columna y no la llave, que es lo que pasa entre dos módulos de negocio.
 */
class UsuarioEnUsoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Dos usos: el segundo, sin filas, no tapa al primero.
        config(['usage.shop' => ['users' => ['sessions.user_id', 'personal_access_tokens.tokenable_id']]]);
        $this->actingAs($this->createAdmin());
    }

    public function test_code_cannot_archive_it(): void
    {
        $user = $this->usedUser();

        $this->assertThrows(fn () => $user->delete(), RecordInUseException::class);

        $this->assertNotSoftDeleted($user);
    }

    /** Negarse a medias sería peor: Spatie le quita los roles antes de borrarlo. */
    public function test_a_refused_delete_leaves_its_roles_in_place(): void
    {
        $user = $this->usedUser()->assignRole('user');

        $this->assertThrows(fn () => $user->forceDelete(), RecordInUseException::class);

        $this->assertSame(['user'], $user->fresh()?->getRoleNames()->all());
    }

    public function test_the_screen_says_why_and_asks_nothing(): void
    {
        $user = $this->usedUser();
        $reason = __('platform::table.in_use.description', ['uses' => __('platform::table.in_use.other').' (2)']);

        Livewire::test(Table::class)
            ->call('confirmDelete', $user->id)
            ->assertNotDispatched('ts-ui:dialog')
            ->assertDispatched('ts-ui:toast', fn (string $event, array $params): bool => $this->says($params, $reason));

        // El diálogo pudo abrirse antes de que alguien lo usara.
        Livewire::test(Table::class)
            ->call('softDelete', $user->id)
            ->assertDispatched('ts-ui:toast', fn (string $event, array $params): bool => $this->says($params, $reason));

        $this->assertNotSoftDeleted($user);
    }

    public function test_a_bulk_delete_keeps_what_is_in_use_and_says_so(): void
    {
        [$used, $free] = [$this->usedUser(), User::factory()->create()];

        Livewire::test(Table::class)
            ->set('selected', [(string) $used->id, (string) $free->id])
            ->call('confirmDeleteSelected')
            ->assertDispatched('ts-ui:dialog', fn (string $event, array $params): bool => $this->says($params, trans_choice('access::users.table.bulk.delete_title', 1))
                && $this->says($params, trans_choice('platform::table.in_use.kept', 1)))
            ->call('deleteSelected');

        $this->assertNotSoftDeleted($used);
        $this->assertSoftDeleted($free);
    }

    public function test_a_selection_all_in_use_asks_nothing(): void
    {
        Livewire::test(Table::class)
            ->set('selected', [(string) $this->usedUser()->id])
            ->call('confirmDeleteSelected')
            ->assertNotDispatched('ts-ui:dialog')
            ->assertDispatched('ts-ui:toast', fn (string $event, array $params): bool => $this->says($params, __('platform::table.in_use.nothing')));
    }

    /** Dos sesiones: el aviso cuenta filas. */
    private function usedUser(): User
    {
        $user = User::factory()->create();

        foreach (['a', 'b'] as $suffix) {
            DB::table('sessions')->insert(['id' => "{$user->id}{$suffix}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => 0]);
        }

        return $user;
    }

    /** @param  array<mixed>  $params */
    private function says(array $params, string $text): bool
    {
        return str_contains((string) json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $text);
    }
}
