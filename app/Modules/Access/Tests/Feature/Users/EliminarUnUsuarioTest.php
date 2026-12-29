<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Actions\Fortify\CreateNewUser;
use App\Modules\Access\Livewire\Auth\Register;
use App\Modules\Access\Livewire\Users\Form;
use App\Modules\Access\Livewire\Users\Table;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserDeletedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

/** Qué se suelta y qué se conserva al eliminar a una persona (R59). */
class EliminarUnUsuarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createAdmin());
    }

    /** Sin su autor, el rastro de lo que hizo no dice nada. */
    public function test_whoever_did_something_keeps_the_row(): void
    {
        $user = $this->userWithHistory();

        $user->delete();

        $this->assertSoftDeleted($user);
    }

    public function test_the_email_and_the_username_are_free_again(): void
    {
        $gone = $this->userWithHistory(['username' => 'ana', 'email' => 'ana@example.com']);
        $gone->delete();

        Livewire::test(Form::class)
            ->set('form.first_name', 'Ana')
            ->set('form.last_name', 'Ruiz')
            ->set('form.username', 'ana')
            ->set('form.email', 'ana@example.com')
            ->set('form.password', 'Secreta-123!')
            ->set('form.password_confirmation', 'Secreta-123!')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2, User::withTrashed()->where('email', 'ana@example.com')->count());
    }

    public function test_the_public_sign_up_accepts_them_too(): void
    {
        $this->userWithHistory(['username' => 'ana', 'email' => 'ana@example.com'])->delete();

        $again = (new CreateNewUser)->create([
            'first_name' => 'Ana',
            'last_name' => 'Ruiz',
            'username' => 'ana',
            'email' => 'ana@example.com',
            'password' => 'Secreta-123!',
            'password_confirmation' => 'Secreta-123!',
        ]);

        $this->assertTrue($again->exists);
    }

    public function test_the_sign_up_screen_does_not_call_them_taken(): void
    {
        auth()->logout();
        $this->userWithHistory(['username' => 'ana', 'email' => 'ana@example.com'])->delete();

        Livewire::test(Register::class)
            ->set('username', 'ana')
            ->set('email', 'ana@example.com')
            ->assertHasNoErrors(['username', 'email']);
    }

    /** Una archivada vuelve, así que lo suyo sigue ocupado. */
    public function test_an_archived_account_keeps_its_email(): void
    {
        User::factory()->create(['email' => 'ana@example.com'])->archive();

        Livewire::test(Form::class)
            ->set('form.email', 'ana@example.com')
            ->call('save')
            ->assertHasErrors(['form.email']);
    }

    /** Nadie la ve, así que nadie podría quitarle el rol para eliminarlo. */
    public function test_its_role_and_its_extra_permissions_are_released(): void
    {
        $role = Role::create(['name' => 'bodega']);
        $user = $this->userWithHistory()->assignRole($role)->givePermissionTo('access.users.view');

        $user->delete();

        $this->assertSame(0, DB::table('model_has_permissions')->where('model_id', $user->id)->count());
        $this->assertTrue($role->fresh()?->delete());
    }

    public function test_its_keys_stop_working(): void
    {
        $user = $this->userWithHistory();
        $user->createToken('app');
        $user->passkeys()->create(['name' => 'llave', 'credential_id' => 'abc', 'credential' => []]);

        $user->delete();

        $this->assertDatabaseEmpty('personal_access_tokens');
        $this->assertDatabaseEmpty('passkeys');
    }

    /** El perfil se va con la fila, y el aviso sale después. */
    public function test_the_notice_names_whoever_was_erased(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['first_name' => 'Ana', 'last_name' => 'Ruiz']);
        $user->archive();

        Livewire::test(Table::class)->call('delete', $user->id);

        $this->assertModelMissing($user);
        Notification::assertSentTo(
            User::role('admin')->get(),
            fn (UserDeletedNotification $notice, array $channels, User $admin): bool => str_contains($notice->toDatabase($admin)['message'], 'Ana Ruiz'),
        );
    }

    /** Lo que no tiene llave foránea no se va solo: avisos, permisos sueltos y foto. */
    public function test_erasing_an_account_leaves_nothing_behind(): void
    {
        Storage::fake('public');
        $user = User::factory()->create()->givePermissionTo('access.users.view');
        $user->profile?->addMedia(UploadedFile::fake()->image('ana.png'))->toMediaCollection('photo');
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'x', 'data' => []]);
        $file = Media::query()->sole()->getPathRelativeToRoot();
        $disk = Storage::disk(Media::query()->sole()->disk);
        $disk->assertExists($file);

        $user->delete();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('access_profiles', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $user->id]);
        $this->assertDatabaseMissing('model_has_permissions', ['model_id' => $user->id]);
        $this->assertDatabaseEmpty('media');
        $disk->assertMissing($file);
    }

    /** @param  array<string, mixed>  $attributes */
    private function userWithHistory(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        DB::table('audits')->insert(['user_type' => 'user', 'user_id' => $user->id, 'event' => 'updated', 'auditable_type' => 'role', 'auditable_id' => 1]);

        return $user;
    }
}
