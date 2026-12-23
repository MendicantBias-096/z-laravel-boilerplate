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
            ->set('filterRole', 'admin')
            ->assertSee($admin->email)
            ->assertDontSee($member->email)
            ->assertDontSee($inactive->email)
            ->set('filterRole', '')
            ->set('filterActive', 'inactivo')
            ->assertSee($inactive->email)
            ->assertDontSee($admin->email);
    }
}
