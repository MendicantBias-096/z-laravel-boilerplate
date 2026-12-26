<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Modules\Access\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;
use Tests\TestCase;

/** Qué pasa, según el entorno, al leer una relación que nadie cargó antes. */
class LazyLoadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_tests_break(): void
    {
        $user = $this->oneOfTwoUsers();

        $this->expectException(LazyLoadingViolationException::class);

        $user->profile;
    }

    public function test_locally_the_screen_opens_and_the_log_says_it(): void
    {
        $this->bootAs('local');
        Log::spy();

        $this->assertNotNull($this->oneOfTwoUsers()->profile);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message): bool => str_contains($message, '[profile]') && str_contains($message, User::class),
        );
    }

    public function test_production_does_not_look(): void
    {
        config(['app.debug' => false]);
        $this->bootAs('production');

        $this->assertFalse(Model::preventsLazyLoading());
    }

    /**
     * Con clave UUID, `with()` pide un `?` por fila. Es la misma consulta, más
     * larga, y no una por cada una.
     */
    public function test_a_relation_loaded_by_uuid_is_not_taken_for_a_repeated_query(): void
    {
        $user = User::factory()->create();

        $this->assertQueriesDoNotGrowWithRows(NoticesWithRelation::class, fn () => $user->notifications()->create([
            'id' => (string) Str::uuid7(),
            'type' => 'aviso-de-prueba',
            'data' => [],
        ]));
    }

    private function bootAs(string $environment): void
    {
        $this->app->detectEnvironment(fn (): string => $environment);

        new AppServiceProvider($this->app)->boot();
    }

    private function oneOfTwoUsers(): User
    {
        User::factory()->count(2)->create();

        return User::query()->get()->firstOrFail();
    }
}

class NoticeWithRelation extends DatabaseNotification
{
    /** @return HasMany<DatabaseNotification, $this> */
    public function twins(): HasMany
    {
        return $this->hasMany(DatabaseNotification::class, 'id');
    }
}

class NoticesWithRelation extends Component
{
    public function render(): string
    {
        return '<div>'.NoticeWithRelation::query()->with('twins')->get()->sum(fn (NoticeWithRelation $notice): int => $notice->twins->count()).'</div>';
    }
}
