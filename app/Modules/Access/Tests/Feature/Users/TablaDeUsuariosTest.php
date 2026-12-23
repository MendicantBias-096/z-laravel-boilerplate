<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lo que la tabla de usuarios le añade al motor. Lo que es del motor se prueba
 * en `dayatables`.
 */
class TablaDeUsuariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_search_can_be_narrowed_to_the_chosen_columns(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create(['username' => 'sofia', 'email' => 'una@example.com']);
        User::factory()->create(['username' => 'otra', 'email' => 'sofia@example.com']);

        Livewire::test(Table::class)
            ->assertSeeHtml("toggleSearchScope('email')")
            ->set('search', 'sofia')
            ->assertSee('una@example.com')
            ->assertSee('sofia@example.com')
            ->call('toggleSearchScope', 'email')
            ->assertSee('una@example.com')
            ->assertDontSee('sofia@example.com');
    }

    public function test_the_filters_narrow_by_role_and_by_status(): void
    {
        $this->actingAs($this->createAdmin());
        $member = $this->createUser();
        $admin = $this->createAdmin();
        $inactive = User::factory()->create(['is_active' => false]);

        Livewire::test(Table::class)
            ->assertSeeHtml("entangle('filterRole')")
            ->assertSeeHtml("entangle('filterActive')")
            ->set('filterRole', 'admin')
            ->assertSee($admin->email)
            ->assertDontSee($member->email)
            ->assertDontSee($inactive->email)
            ->set('filterRole', '')
            ->set('filterActive', 'inactivo')
            ->assertSee($inactive->email)
            ->assertDontSee($admin->email);
    }

    /** Fijar y estirar solo se ofrecen en columnas con ancho declarado. */
    public function test_every_column_can_be_arranged_and_the_view_put_back(): void
    {
        $this->actingAs($this->createAdmin());
        User::factory()->create(['email' => 'una@example.com']);

        Livewire::test(Table::class)
            ->assertViewHas('headers', fn (array $headers): bool => collect($headers)->every(fn (array $header): bool => filled($header['width'])))
            ->assertSee('una@example.com')
            ->assertDontSeeHtml('wire:click="resetTableView"')
            ->call('toggleColumn', 'email')
            ->assertDontSee('una@example.com')
            ->assertSeeHtml('wire:click="resetTableView"')
            ->call('resetTableView')
            ->assertSee('una@example.com');
    }

    public function test_a_pinned_user_stays_while_the_search_hides_the_rest(): void
    {
        $this->actingAs($this->createAdmin());
        $pinned = User::factory()->create(['username' => 'fijada']);
        User::factory()->create(['username' => 'buscada']);

        Livewire::test(Table::class)
            ->assertSeeHtml("togglePinnedRow({$pinned->id})")
            ->call('togglePinnedRow', $pinned->id)
            ->set('search', 'buscada')
            ->assertSeeHtml('<tbody data-banda>')
            ->assertSee('fijada')
            ->assertSee('buscada');
    }

    public function test_a_user_outside_the_table_cannot_be_pinned_into_view(): void
    {
        $this->actingAs($this->createAdmin());
        $protected = User::factory()->create(['username' => 'protegida', 'is_protected' => true]);

        Livewire::test(Table::class)
            ->call('togglePinnedRow', $protected->id)
            ->assertDontSee('protegida');
    }

    public function test_the_selection_is_exported_as_words(): void
    {
        $this->actingAs($this->createAdmin());
        $member = $this->createUser();
        $member->update(['is_active' => false]);
        $other = User::factory()->create();

        $csv = Livewire::test(Table::class)
            ->assertSeeHtml('wire:model.live="selected"')
            ->set('selected', [(string) $member->id])
            ->call('exportSelected')
            ->effects['download']['content'];

        $csv = (string) base64_decode((string) $csv, true);

        $this->assertStringContainsString($member->email, $csv);
        $this->assertStringContainsString(__('platform::table.users.status_inactive'), $csv);
        $this->assertStringContainsString((string) $member->roles()->value('display_name'), $csv);
        $this->assertStringNotContainsString($other->email, $csv);
    }

    /** El nombre lo escribe quien se registra, y Excel ejecuta lo que empieza por `=`. */
    public function test_a_name_does_not_become_a_formula_in_the_file(): void
    {
        $this->actingAs($this->createAdmin());
        $user = User::factory()->create(['username' => '+suma', 'email' => '-resta@example.com']);
        $user->profile()->updateOrCreate([], ['first_name' => '=HYPERLINK("https://example.com")', 'last_name' => 'Pérez']);

        $csv = Livewire::test(Table::class)
            ->set('selected', [(string) $user->id])
            ->call('exportSelected')
            ->effects['download']['content'];

        $lines = array_filter(explode("\n", (string) base64_decode((string) $csv, true)));
        $cells = str_getcsv((string) end($lines), escape: '');

        $this->assertSame(["'+suma", "'=HYPERLINK(\"https://example.com\") Pérez", "'-resta@example.com"], array_slice($cells, 0, 3));
    }

    /** La selección llega del navegador: lo que la tabla no lista no sale. */
    public function test_a_protected_account_cannot_be_exported_from_the_payload(): void
    {
        $this->actingAs($this->createAdmin());
        $protected = User::factory()->create(['is_protected' => true]);

        $csv = Livewire::test(Table::class)
            ->set('selected', [(string) $protected->id])
            ->call('exportSelected')
            ->effects['download']['content'];

        $this->assertStringNotContainsString($protected->email, (string) base64_decode((string) $csv, true));
    }
}
