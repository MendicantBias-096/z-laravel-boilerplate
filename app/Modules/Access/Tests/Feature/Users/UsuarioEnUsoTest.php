<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\User;
use App\Modules\Platform\Exceptions\RecordInUseException;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Eliminar tiene dos desenlaces, y el diálogo dice antes cuál toca (R59). */
class UsuarioEnUsoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Además de `audits`, un segundo uso sin filas no tapa al primero.
        config(['usage.shop' => ['users' => ['sessions.user_id']]]);
        $this->actingAs($this->createAdmin());
    }

    /** Negarse a medias sería peor: Spatie le quita los roles antes de borrarlo. */
    public function test_a_refused_erase_leaves_its_roles_in_place(): void
    {
        $user = $this->archivedAuthor()->assignRole('user');

        $this->assertThrows(fn () => $user->forceDelete(), RecordInUseException::class);

        $this->assertSame(['user'], $user->fresh()?->getRoleNames()->all());
    }

    public function test_who_did_something_is_deleted_but_the_row_stays(): void
    {
        $user = $this->archivedAuthor();

        Livewire::test(Table::class)
            ->set('status', 'archivados')
            ->call('confirmDelete', $user->id)
            ->assertDispatched('ts-ui:dialog', $this->says(__('platform::table.dialog.delete.in_use', ['uses' => __('platform::table.in_use.audits').' (2)'])))
            ->call('delete', $user->id)
            ->assertViewHas('users', fn ($users): bool => $users->isEmpty());

        $this->assertSoftDeleted($user);
    }

    public function test_who_did_nothing_is_erased(): void
    {
        $user = User::factory()->create();
        $user->archive();

        Livewire::test(Table::class)
            ->call('confirmDelete', $user->id)
            ->assertDispatched('ts-ui:dialog', $this->says(__('platform::table.dialog.delete.unused')))
            ->call('delete', $user->id);

        $this->assertModelMissing($user);
    }

    public function test_a_bulk_delete_says_how_many_are_in_use(): void
    {
        [$used, $free] = [$this->archivedAuthor(), User::factory()->create()];
        $free->archive();

        Livewire::test(Table::class)
            ->set('status', 'archivados')
            ->set('selected', [(string) $used->id, (string) $free->id])
            ->call('confirmDeleteSelected')
            ->assertDispatched('ts-ui:dialog', $this->says(trans_choice('platform::table.dialog.delete.bulk_in_use', 1)))
            ->call('deleteSelected');

        $this->assertSoftDeleted($used);
        $this->assertModelMissing($free);
    }

    /** Con dos acciones suyas en el historial: el diálogo cuenta filas. */
    private function archivedAuthor(): User
    {
        $user = User::factory()->create();
        $user->archive();
        $audit = ['user_type' => 'user', 'user_id' => $user->id, 'event' => 'updated', 'auditable_type' => 'role', 'auditable_id' => 1];
        DB::table('audits')->insert([$audit, $audit]);

        return $user;
    }

    private function says(string $text): Closure
    {
        return fn (string $event, array $params): bool => str_contains((string) json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $text);
    }
}
