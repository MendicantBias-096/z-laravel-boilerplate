<?php

declare(strict_types=1);

namespace App\Modules\Access\Tests\Feature\Users;

use App\Modules\Platform\Traits\Archivable;
use App\Modules\Platform\Traits\Livewire\HasArchive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use TallStackUi\Traits\Interactions;
use Tests\TestCase;
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;

/**
 * `HasArchive` con una clave que no es un entero.
 *
 * El id llega como texto desde el navegador. Con `$table->id()` PHP coacciona
 * `"12"` a `12` sin quejarse, así que las firmas tipadas `int` funcionaban por
 * accidente y ningún test de este repo las tumbaba. Con UUID o ULID no hay
 * número que sacar: revientan con `TypeError` en PHP 8.5, y en versiones
 * anteriores llegaban como `0` —`find(0)` no encontraba nada y el toast de
 * éxito salía igual, que es el fallo peligroso porque nadie vuelve a mirar—.
 *
 * Ninguno de los modelos del boilerplate usa clave no numérica, así que el
 * modelo de este test existe sólo para eso: sin él, revertir las firmas a `int`
 * dejaría la suite entera en verde (DAYA-237, LDT-6).
 */
class ClaveNoNumericaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('registros_de_prueba', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('nombre');
            $table->timestamps();
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
        });
    }

    public function test_a_row_with_a_uuid_key_can_be_archived_and_deleted(): void
    {
        $this->actingAs($this->createAdmin());
        $registro = RegistroDePrueba::create(['nombre' => 'Uno']);

        // El id viaja como texto, igual que desde el navegador.
        Livewire::test(TablaDePrueba::class)
            ->call('archive', (string) $registro->id)
            ->assertOk();

        $this->assertTrue($registro->refresh()->isArchived());

        Livewire::test(TablaDePrueba::class)
            ->call('delete', (string) $registro->id)
            ->assertOk();

        $this->assertModelMissing($registro);
    }

    public function test_a_row_with_a_uuid_key_can_be_restored(): void
    {
        $this->actingAs($this->createAdmin());
        $registro = RegistroDePrueba::create(['nombre' => 'Dos']);
        $registro->archive();

        Livewire::test(TablaDePrueba::class)
            ->call('restore', (string) $registro->id)
            ->assertOk();

        $this->assertFalse($registro->refresh()->isArchived());
    }

    public function test_the_confirmation_dialogs_accept_a_text_id(): void
    {
        // El diálogo va antes que el borrado: si `confirmDelete()` revienta con
        // el UUID, el usuario nunca llega a la acción que sí estaba arreglada.
        $this->actingAs($this->createAdmin());
        $registro = RegistroDePrueba::create(['nombre' => 'Tres']);

        Livewire::test(TablaDePrueba::class)
            ->call('confirmArchive', (string) $registro->id)
            ->assertOk()
            ->call('confirmDelete', (string) $registro->id)
            ->assertOk()
            ->call('confirmRestore', (string) $registro->id)
            ->assertOk();
    }

    /**
     * Una acción que no hace nada tiene que decir por qué.
     *
     * Entre que se pinta la fila y se confirma el diálogo pasa tiempo real, y
     * otro usuario pudo borrarla. Con el `find($id)?->delete()` de antes, el
     * toast de éxito salía igual con la fila intacta delante.
     */
    public function test_deleting_a_row_that_is_already_gone_reports_an_error(): void
    {
        $this->actingAs($this->createAdmin());
        $registro = RegistroDePrueba::create(['nombre' => 'Cuatro']);
        $id = (string) $registro->id;
        $registro->forceDelete();

        Livewire::test(TablaDePrueba::class)
            ->call('delete', $id)
            ->assertDispatched(
                'ts-ui:toast',
                fn (string $event, array $params) => $params['description'] === __('platform::app.not_found', ['model' => 'Registro'])
            );
    }

    /**
     * La otra mitad del bug, la del navegador.
     *
     * Livewire evalúa el contenido de `wire:click` como expresión, así que un
     * id sin comillas muere en un `SyntaxError` antes de llegar al servidor.
     * `Js::from()` cita las cadenas y deja los enteros como números.
     */
    public function test_a_text_id_reaches_the_browser_quoted(): void
    {
        $uuid = (string) Str::uuid7();
        $ulid = (string) Str::ulid();

        $this->assertSame("'{$uuid}'", (string) Js::from($uuid));
        $this->assertSame("'{$ulid}'", (string) Js::from($ulid));
        $this->assertSame('12', (string) Js::from(12));
    }
}

/** Modelo de prueba: existe sólo para tener una clave que no es un entero. */
class RegistroDePrueba extends Model
{
    use Archivable, HasUuids;

    protected $table = 'registros_de_prueba';

    protected $fillable = ['nombre'];
}

/** El componente mínimo que usa el trait bajo prueba. */
class TablaDePrueba extends Component
{
    use HasArchive, HasTable, Interactions;

    protected string $deletePermission = 'access.users.delete';

    protected string $archivePermission = 'access.users.archive';

    protected string $modelLabel = 'Registro';

    /** @return Builder<RegistroDePrueba> */
    protected function baseQuery(): Builder
    {
        return RegistroDePrueba::query();
    }

    protected function columns(): array
    {
        return [Column::make('Nombre', 'nombre')];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'nombre', 'direction' => 'asc'];
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
