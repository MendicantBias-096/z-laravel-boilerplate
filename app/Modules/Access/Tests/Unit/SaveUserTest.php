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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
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

    private function data(?string $password = 'secreto-123', ?string $role = 'user', ?UploadedFile $photo = null): UserData
    {
        return new UserData(
            username: 'ana',
            email: 'ana@example.com',
            first_name: 'Ana',
            last_name: 'Peña',
            is_active: true,
            password: $password,
            role: $role,
            permissions: ['access.users.view'],
            photo: $photo,
        );
    }
}
