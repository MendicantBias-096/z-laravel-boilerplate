<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Unit;

use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Data\UserData;
use App\Modules\Access\Models\User;
use App\Modules\Access\Notifications\UserCreatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SaveUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('public');
    }

    public function test_it_creates_the_user_with_everything_it_carries(): void
    {
        $actor = $this->createAdmin();

        $user = new SaveUser()->handle($actor, $this->data(photo: UploadedFile::fake()->image('ana.png')))->fresh();

        $this->assertSame('Ana Peña', $user->name);
        $this->assertTrue(Hash::check('secreto-123', $user->password));
        $this->assertTrue($user->hasRole('user'));
        $this->assertTrue($user->hasDirectPermission('access.users.view'));
        $this->assertNotNull($user->profile->photo_url);
        Notification::assertSentTo($actor, UserCreatedNotification::class);
    }

    public function test_it_edits_and_keeps_the_password_that_was_not_typed(): void
    {
        $actor = $this->createAdmin();
        $user = User::factory()->create(['password' => 'la-de-antes']);

        new SaveUser()->handle($actor, $this->data(password: null, role: null), $user);

        $user = $user->fresh();
        $this->assertSame('ana', $user->username);
        $this->assertTrue(Hash::check('la-de-antes', $user->password));
        $this->assertCount(0, $user->roles);
    }

    /** Con el correo ya ocupado por el usuario a medias, no se podía reintentar. */
    public function test_a_photo_that_fails_leaves_nothing_behind(): void
    {
        $actor = $this->createAdmin();
        Media::creating(fn () => throw new RuntimeException('Disco lleno'));

        $this->assertThrows(
            fn () => new SaveUser()->handle($actor, $this->data(photo: UploadedFile::fake()->image('ana.png'))),
            RuntimeException::class,
        );

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('access_profiles', 1);
        $this->assertDatabaseCount('model_has_roles', 1);
        $this->assertDatabaseCount('model_has_permissions', 0);
        Notification::assertNothingSent();
    }

    /** Un job no pasa por la ruta ni por la pantalla: aquí también se pregunta. */
    public function test_it_refuses_an_actor_without_permission(): void
    {
        $actor = $this->createUser();
        $other = User::factory()->create(['username' => 'otro']);

        $this->assertThrows(fn () => new SaveUser()->handle($actor, $this->data()), AuthorizationException::class);
        $this->assertThrows(fn () => new SaveUser()->handle($actor, $this->data(), $other), AuthorizationException::class);

        $this->assertDatabaseMissing('users', ['username' => 'ana']);
    }

    /** Volver a guardar la ficha no cambia quién lo dio; moverle la fecha, sí. */
    public function test_it_remembers_who_gave_each_permission_and_until_when(): void
    {
        [$ana, $beto] = [$this->createAdmin(), $this->createAdmin()];
        $user = new SaveUser()->handle($ana, $this->data(permissions: ['access.users.view' => null, 'access.users.create' => '2027-01-15']));

        new SaveUser()->handle($beto, $this->data(permissions: ['access.users.view' => null, 'access.users.create' => '2027-02-15']), $user);

        $given = $user->fresh()->permissions->mapWithKeys(fn (Permission $own): array => [
            $own->name => [$own->pivot->expires_on, $own->pivot->granted_by],
        ])->all();
        $this->assertEquals(['access.users.view' => [null, $ana->id], 'access.users.create' => ['2027-02-15', $beto->id]], $given);
    }

    /** Vale también para quien guarda sin pasar por la ficha. */
    public function test_the_date_of_what_the_role_gives_does_not_change(): void
    {
        $actor = $this->createAdmin();
        $user = new SaveUser()->handle($actor, $this->data(role: null, permissions: ['access.users.view' => '2027-01-15']));

        new SaveUser()->handle($actor, $this->data(role: 'admin', permissions: ['access.users.view' => null]), $user);

        $this->assertSame('2027-01-15', $user->fresh()->permissions->first()->pivot->expires_on);
    }

    public function test_what_the_role_already_gives_is_not_stored_twice(): void
    {
        $user = new SaveUser()->handle($this->createAdmin(), $this->data(role: 'admin'));

        $this->assertCount(0, $user->fresh()->permissions);
        $this->assertTrue($user->fresh()->can('access.users.view'));
    }

    /** La trazabilidad escucha estos avisos: guardar sin cambios no debe inventar uno. */
    public function test_it_announces_only_the_permissions_that_changed(): void
    {
        $actor = $this->createAdmin();
        $user = new SaveUser()->handle($actor, $this->data());
        Event::fake([PermissionAttachedEvent::class, PermissionDetachedEvent::class]);

        new SaveUser()->handle($actor, $this->data(), $user);
        Event::assertNotDispatched(PermissionAttachedEvent::class);
        Event::assertNotDispatched(PermissionDetachedEvent::class);

        new SaveUser()->handle($actor, $this->data(permissions: ['access.users.create' => null]), $user);
        $id = fn (string $name): int => Permission::findByName($name)->id;
        Event::assertDispatched(fn (PermissionAttachedEvent $event): bool => $event->permissionsOrIds === [$id('access.users.create')]);
        Event::assertDispatched(fn (PermissionDetachedEvent $event): bool => $event->permissionsOrIds === [$id('access.users.view')]);
    }

    /** La fila vencida sigue ahí: sin quitarla, darlo de nuevo pasaría callado. */
    public function test_giving_back_an_expired_permission_is_announced(): void
    {
        $actor = $this->createAdmin();
        $user = new SaveUser()->handle($actor, $this->data(permissions: ['access.users.create' => today()->toDateString()]));
        $this->travel(1)->days();
        Event::fake([PermissionAttachedEvent::class]);

        new SaveUser()->handle($actor, $this->data(permissions: ['access.users.create' => null]), $user);

        Event::assertDispatched(PermissionAttachedEvent::class);
        $this->assertTrue($user->fresh()->can('access.users.create'));
    }

    /** @param  array<string, string|null>  $permissions */
    private function data(?string $password = 'secreto-123', ?string $role = 'user', ?UploadedFile $photo = null, array $permissions = ['access.users.view' => null]): UserData
    {
        return new UserData(
            username: 'ana',
            email: 'ana@example.com',
            first_name: 'Ana',
            last_name: 'Peña',
            is_active: true,
            password: $password,
            role: $role,
            permissions: $permissions,
            photo: $photo,
        );
    }
}
