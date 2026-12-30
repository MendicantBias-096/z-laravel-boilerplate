<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Access\Actions\SaveUser;
use App\Modules\Access\Data\UserData;
use App\Modules\Access\Events\RecordSaved;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\RecordEdits;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Lo que sale por el canal de una ficha o de un rol, y quién lo oye (ZBLP-82). */
class EnVivoTest extends TestCase
{
    use RefreshDatabase;

    private User $rosa;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Event::fake([RecordSaved::class]);
        $this->rosa = $this->createAdmin();
        $this->ana = User::factory()->create(['username' => 'ana_ruiz', 'email' => 'ana@example.com']);
        $this->ana->profile()->update(['first_name' => 'Ana', 'last_name' => 'Ruiz']);
    }

    /** Los valores no viajan: quien puede verlos los pide con «Ver lo nuevo». */
    public function test_it_says_who_saved_and_which_fields_but_not_the_values(): void
    {
        $this->rosaSaves(email: 'secreto@example.com', permissions: ['access.users.view' => null]);

        Event::assertDispatched(RecordSaved::class, function (RecordSaved $event): bool {
            $this->assertEquals([new PresenceChannel("access.user.{$this->ana->id}")], $event->broadcastOn());
            $this->assertSame(['email', 'extras'], $event->fields);
            $this->assertSame($this->rosa->id, $event->by['id']);
            $this->assertStringNotContainsString('secreto', (string) json_encode($event));

            return true;
        });
    }

    public function test_saving_without_changes_says_nothing(): void
    {
        $this->rosaSaves(email: 'ana@example.com');

        Event::assertNotDispatched(RecordSaved::class);
    }

    /** Con Reverb caído se guarda igual, y quien guarda no espera a que responda. */
    public function test_the_save_does_not_depend_on_the_broadcast(): void
    {
        $this->assertTrue(is_subclass_of(RecordSaved::class, ShouldRescue::class));
        $this->assertTrue(is_subclass_of(RecordSaved::class, ShouldDispatchAfterCommit::class));
        $this->assertFalse(is_subclass_of(RecordSaved::class, ShouldBroadcastNow::class));
    }

    public function test_only_who_can_edit_it_joins(): void
    {
        $role = Role::create(['name' => 'ventas']);

        $this->assertSame($this->rosa->name, RecordEdits::join($this->rosa, $this->ana)['name'] ?? null);
        $this->assertNotFalse(RecordEdits::join($this->rosa, $role));
        $this->assertFalse(RecordEdits::join($this->ana, $this->rosa));
        $this->assertFalse(RecordEdits::join($this->ana, $role));
    }

    /** Quien abre la ficha y no puede guardarla no sale como alguien que la edita. */
    public function test_who_cannot_change_it_does_not_join(): void
    {
        Role::create(['name' => 'supervisor'])->givePermissionTo('access.users.view', 'access.users.update', 'access.roles.update');
        $marta = User::factory()->create()->assignRole('supervisor');
        $role = Role::create(['name' => 'gerente'])->givePermissionTo('platform.settings.manage');

        $this->assertNotFalse(RecordEdits::join($marta, $this->ana));
        $this->assertFalse(RecordEdits::join($marta, $this->rosa));
        $this->assertFalse(RecordEdits::join($marta, $role));
    }

    /** @param  array<string, string|null>  $permissions */
    private function rosaSaves(string $email, array $permissions = []): void
    {
        app(SaveUser::class)->handle($this->rosa, new UserData('ana_ruiz', $email, 'Ana', 'Ruiz', true, null, null, $permissions), $this->ana->fresh());
    }
}
