<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Livewire\Users\Form as UserForm;
use App\Modules\Access\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class UserCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_users_index(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('access.users.index'))
            ->assertStatus(200);
    }

    public function test_admin_can_access_create_user_page(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('access.users.create'))
            ->assertStatus(200);
    }

    public function test_admin_can_access_edit_user_page(): void
    {
        $admin = $this->createAdmin();
        $target = $this->createUser();

        $this->actingAs($admin)
            ->get(route('access.users.edit', $target))
            ->assertStatus(200);
    }

    public function test_user_cannot_edit_themselves(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('access.users.edit', $admin))
            ->assertForbidden();
    }

    /** La foto es lo último que se guarda: si falla, el alta entera se deshace. */
    public function test_a_failing_photo_leaves_no_half_created_user(): void
    {
        $this->actingAs($this->createAdmin());
        Storage::fake('public');
        Media::creating(fn () => throw new RuntimeException('Disco lleno'));

        $form = Livewire::test(UserForm::class)
            ->set('form.username', 'amedias')
            ->set('form.email', 'amedias@example.com')
            ->set('form.first_name', 'A')
            ->set('form.last_name', 'Medias')
            ->set('form.password', 'password123')
            ->set('form.password_confirmation', 'password123')
            ->set('form.role', 'user')
            ->set('permissionList', ['access.users.view'])
            ->set('photo', UploadedFile::fake()->image('foto.png'));

        $this->assertThrows(fn () => $form->call('save'), RuntimeException::class);

        $this->assertDatabaseMissing('users', ['email' => 'amedias@example.com']);
        $this->assertDatabaseMissing('access_profiles', ['last_name' => 'Medias']);
    }

    public function test_user_factory_creates_profile(): void
    {
        $user = User::factory()->create();

        $this->assertNotNull($user->profile);
        $this->assertNotEmpty($user->profile->first_name);
        $this->assertNotEmpty($user->profile->last_name);
    }

    public function test_soft_deleted_user_is_not_accessible_via_login(): void
    {
        $user = User::factory()->create();
        $user->delete();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors();

        $this->assertGuest();
    }

    public function test_user_exists_in_database_after_factory_creation(): void
    {
        User::factory()->create([
            'username' => 'testuser',
            'email' => 'test@example.com',
        ]);

        $this->assertDatabaseHas('users', [
            'username' => 'testuser',
            'email' => 'test@example.com',
        ]);
    }
}
