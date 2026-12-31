<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Console\Commands\Make\Draft;
use Illuminate\Support\Facades\File;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Con `zygma/trace` configurado, `make:crud` deja cada modelo registrado o fuera con su
 * motivo.
 *
 * El boilerplate no trae el paquete, así que aquí se mira lo escrito. Que ese modelo pase
 * la batería de aceptación se comprueba en un proyecto que lo tenga.
 */
class GeneradorConTrazabilidadTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/generador-trace-'.getmypid());
        File::deleteDirectory($this->root);

        foreach (['bootstrap/providers.php', 'config/menu.php'] as $shared) {
            File::ensureDirectoryExists(dirname("{$this->root}/{$shared}"));
            File::copy(base_path($shared), "{$this->root}/{$shared}");
        }

        $this->app->bind(Draft::class, fn (): Draft => new Draft($this->root));

        $implementation = 'Zygma\Trace\Models\Audit';
        class_exists($implementation) || class_alias((new class extends Audit {})::class, $implementation);
        config(['activity.chain' => ['key' => 'una'], 'audit.implementation' => $implementation]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /** La batería de trazabilidad sale en rojo mientras quede un modelo sin decidir. */
    public function test_the_changes_of_the_model_are_recorded(): void
    {
        $this->generate('Invoice')
            ->expectsOutputToContain('--untraced')
            ->assertSuccessful();

        $model = $this->written('Models/Invoice.php');
        $this->assertStringContainsString('class Invoice extends Model implements AuditableContract', $model);
        $this->assertStringContainsString('use Archivable, Auditable, HasFactory, HasUuids, SoftDeletesWithItsAudit {', $model);
        $this->assertStringNotContainsString('ActivityCatalog', $this->written('BillingServiceProvider.php'));
    }

    public function test_a_model_is_left_out_with_its_reason(): void
    {
        $this->generate('Invoice', ['--untraced' => "Es l'eco de otro sistema."])->assertSuccessful();
        $this->generate('CreditNote', ['--untraced' => 'Se calcula cada noche.'])->assertSuccessful();

        $this->assertStringNotContainsString('Auditable', $this->written('Models/Invoice.php'));

        // Una sola lista, y antes de los alias.
        $this->assertStringContainsString(<<<'PHP'
                    ActivityCatalog::exclude([
                        Models\Invoice::class => 'Es l\'eco de otro sistema.',
                        Models\CreditNote::class => 'Se calcula cada noche.',
                    ]);

                    Relation::morphMap([
            PHP, $this->written('BillingServiceProvider.php'));
        $this->assertStringContainsString("\nuse Zygma\Trace\ActivityCatalog;\n", $this->written('BillingServiceProvider.php'));
    }

    public function test_it_asks_whether_to_record(): void
    {
        $this->generate('Invoice', interactive: true)
            ->expectsConfirmation('¿Registrar cada cambio de Invoice?', 'no')
            ->expectsQuestion('¿Por qué no? El motivo queda escrito en el módulo', 'Es un catálogo.')
            ->expectsConfirmation('¿Crear la tabla y repartir los permisos ahora?', 'no')
            ->assertSuccessful();

        $this->assertStringContainsString("Models\Invoice::class => 'Es un catálogo.',", $this->written('BillingServiceProvider.php'));
    }

    public function test_an_empty_reason_is_refused(): void
    {
        $this->generate('Invoice', ['--untraced' => ' '])
            ->expectsOutputToContain('--untraced')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist("{$this->root}/app");
    }

    /** Lo que deja el asistente: el paquete puesto y su guía por seguir. */
    public function test_before_its_guide_a_model_can_only_be_left_out(): void
    {
        config(['audit.implementation' => Audit::class]);

        $this->generate('Invoice')->expectsOutputToContain('Falta decidir')->assertSuccessful();
        $this->generate('Rate', ['--untraced' => 'Es un catálogo.'])->assertSuccessful();

        $this->assertStringNotContainsString('Auditable', $this->written('Models/Invoice.php'));
        $this->assertStringContainsString("Models\Rate::class => 'Es un catálogo.',", $this->written('BillingServiceProvider.php'));
    }

    /** @param  array<string, string>  $options */
    private function generate(string $model, array $options = [], bool $interactive = false): mixed
    {
        return $this->artisan('make:crud', [
            'module' => 'Billing', 'model' => $model, '--es' => 'factura/facturas', '--fields' => 'folio:string',
            '--module-es' => 'Facturación', '--icon' => 'lucide-receipt', ...$options,
            // Con estar, aunque diga `false`, ya no pregunta.
            ...($interactive ? [] : ['--no-interaction' => true]),
        ]);
    }

    private function written(string $file): string
    {
        return File::get("{$this->root}/app/Modules/Billing/{$file}");
    }
}
