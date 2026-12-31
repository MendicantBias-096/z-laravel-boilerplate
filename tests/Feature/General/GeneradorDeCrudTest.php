<?php

declare(strict_types=1);

namespace Tests\Feature\General;

use App\Console\Commands\Make\Draft;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Lo que `make:crud` escribe, y cuándo se niega.
 *
 * Genera en una carpeta aparte. Que el módulo generado funcione —pantallas,
 * permisos, reglas de arquitectura— lo comprueba `scripts/probar-generador.sh`,
 * que corre en el CI con las pruebas que el propio comando escribe.
 */
class GeneradorDeCrudTest extends TestCase
{
    private const FIELDS = 'folio:string, total:money=Importe, issued_at:date?=Fecha de emisión, '
        .'status:enum(draft=Borrador/paid=Pagada)=Estado, paid:boolean=Cobrada';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/generador-'.getmypid());
        File::deleteDirectory($this->root);

        foreach (['bootstrap/providers.php', 'config/menu.php'] as $shared) {
            File::ensureDirectoryExists(dirname("{$this->root}/{$shared}"));
            File::copy(base_path($shared), "{$this->root}/{$shared}");
        }

        $this->app->bind(Draft::class, fn (): Draft => new Draft($this->root));

        // Un producto con trazabilidad corre esta misma suite, y ahí pregunta algo más.
        config(['activity' => null]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_one_command_writes_the_module_and_its_crud(): void
    {
        $this->generate('Invoice', 'factura/facturas', self::FIELDS)->assertSuccessful();

        foreach ([
            'BillingServiceProvider.php', 'README.md', 'Config/permissions.php',
            'Models/Invoice.php', 'Enums/InvoiceStatus.php', 'Policies/InvoicePolicy.php',
            'Data/InvoiceData.php', 'Actions/SaveInvoice.php', 'Tests/Unit/SaveInvoiceTest.php',
            'Database/Factories/InvoiceFactory.php', 'Database/Seeders/InvoicesTableSeeder.php',
            'Livewire/Forms/InvoiceForm.php', 'Livewire/Invoices/Form.php', 'Livewire/Invoices/Table.php',
            'Resources/views/invoices/index.blade.php', 'Resources/views/invoices/_index.blade.php',
            'Resources/views/invoices/create.blade.php', 'Resources/views/invoices/edit.blade.php',
            'Resources/views/invoices/_form.blade.php',
            'Resources/lang/es/invoices.php', 'Resources/lang/en/invoices.php',
            'Routes/web.php', 'Routes/breadcrumbs.php',
            'Tests/Feature/Invoices/InvoiceCrudTest.php',
        ] as $file) {
            $this->assertFileExists("{$this->root}/app/Modules/Billing/{$file}");
        }

        $this->assertCount(1, File::glob("{$this->root}/app/Modules/Billing/Database/Migrations/*_create_billing_invoices_table.php"));
        $this->assertSame(['invoices'], $this->config('app/Modules/Billing/Config/permissions.php')['resources']);

        // Los dos pasos que quedan fuera del módulo y que, olvidados, no avisan (R41).
        $this->assertContains('App\Modules\Billing\BillingServiceProvider', $this->config('bootstrap/providers.php'));
        $this->assertSame(['billing.invoices.index'], $this->menuRoutes());

        $spanish = $this->config('app/Modules/Billing/Resources/lang/es/invoices.php');
        $this->assertSame('Fecha de emisión', $spanish['fields']['issued_at']);
        $this->assertSame('Folio', $spanish['fields']['folio']);
        $this->assertSame(['draft' => 'Borrador', 'paid' => 'Pagada'], $spanish['values']['status']);
    }

    /** Quien no sabe las opciones de memoria llega al mismo CRUD contestando. */
    public function test_without_options_it_asks_for_what_is_missing(): void
    {
        $this->artisan('make:crud')
            ->expectsQuestion('¿En qué módulo? En inglés, con mayúscula inicial', 'Billing')
            ->expectsQuestion('¿Qué modelo? En inglés y singular', 'Invoice')
            ->expectsQuestion('Billing es nuevo. ¿Cómo se llama en pantalla?', 'Facturación')
            ->expectsQuestion('¿Qué icono lleva?', 'lucide-receipt')
            ->expectsQuestion('¿Cómo se llama Invoice en español, singular/plural?', 'factura/facturas')
            ->expectsQuestion('Primer campo, el que identifica al registro', 'folio')
            ->expectsQuestion('Tipo', 'string')
            ->expectsQuestion('Rótulo en español', 'Folio')
            ->expectsQuestion('Otro campo (vacío para terminar)', 'status')
            ->expectsQuestion('Tipo', 'enum')
            ->expectsQuestion('Valores, valor=Rótulo separados por /', 'draft=Borrador/paid=Pagada')
            ->expectsQuestion('Rótulo en español', 'Estado')
            ->expectsConfirmation('¿Es obligatorio?', 'no')
            ->expectsQuestion('Otro campo (vacío para terminar)', '')
            ->expectsConfirmation('¿Crear la tabla y repartir los permisos ahora?', 'no')
            ->assertSuccessful();

        $spanish = $this->config('app/Modules/Billing/Resources/lang/es/invoices.php');
        $this->assertSame(['folio' => 'Folio', 'status' => 'Estado'], $spanish['fields']);
        $this->assertSame(['draft' => 'Borrador', 'paid' => 'Pagada'], $spanish['values']['status']);
        $this->assertSame('lucide-receipt', $this->config('app/Modules/Billing/Config/permissions.php')['icon']);
    }

    /** El error sale en su pregunta, no después de contestar todos los campos. */
    public function test_a_wrong_answer_is_refused_before_asking_for_the_fields(): void
    {
        $this->artisan('make:crud', ['module' => 'Billing', 'model' => 'Invoice', '--module-es' => 'Facturación'])
            ->expectsQuestion('¿Qué icono lleva?', 'lucide-no-existe')
            ->expectsOutputToContain('lucide-no-existe')
            ->assertFailed();
    }

    /** Con dos cuentas en la base, la de la aplicación no crea tablas. */
    public function test_the_table_is_created_with_the_account_that_migrates(): void
    {
        config(['database.connections.migra' => config('database.connections.pgsql')]);

        $this->generate('Invoice', 'factura/facturas', 'folio:string')
            ->expectsOutputToContain('php artisan migrate --database=migra')
            ->doesntExpectOutputToContain('Dale permisos')
            ->assertSuccessful();

        config(['database.connections.migra' => config('database.connections.mysql')]);

        $this->generate('CreditNote', 'nota/notas', 'folio:string')
            ->expectsOutputToContain('Dale permisos sobre la tabla nueva')
            ->assertSuccessful();
    }

    public function test_a_second_crud_joins_the_module_without_touching_the_first(): void
    {
        $this->generate('Invoice', 'factura/facturas', 'folio:string')->assertSuccessful();
        $model = File::get("{$this->root}/app/Modules/Billing/Models/Invoice.php");

        $this->generate('CreditNote', 'nota de crédito/notas de crédito', 'folio:string')->assertSuccessful();

        $this->assertSame($model, File::get("{$this->root}/app/Modules/Billing/Models/Invoice.php"));
        $this->assertSame(['invoices', 'credit-notes'], $this->config('app/Modules/Billing/Config/permissions.php')['resources']);
        $this->assertSame(['billing.invoices.index', 'billing.credit-notes.index'], $this->menuRoutes());
        $this->assertSame(
            ['invoices' => 'Facturas', 'credit-notes' => 'Notas de crédito'],
            $this->config('app/Modules/Billing/Resources/lang/es/permissions.php')['resources'],
        );

        $timesRegistered = fn (array $providers): int => count(array_keys($providers, 'App\Modules\Billing\BillingServiceProvider', true));
        $this->assertSame(1, $timesRegistered($this->config('bootstrap/providers.php')) - $timesRegistered(require base_path('bootstrap/providers.php')));

        $routes = File::get("{$this->root}/app/Modules/Billing/Routes/web.php");
        $this->assertStringContainsString("name('billing.invoices.')", $routes);
        $this->assertStringContainsString("name('billing.credit-notes.')", $routes);
    }

    public function test_it_never_overwrites_what_already_exists(): void
    {
        $this->generate('Invoice', 'factura/facturas', 'folio:string')->assertSuccessful();
        $before = $this->snapshot();

        $this->generate('Invoice', 'recibo/recibos', 'numero:string')
            ->expectsOutputToContain('Ya existe app/Modules/Billing/Models/Invoice.php')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    /** Un archivo compartido que ya no tiene la forma esperada se dice, no se omite. */
    public function test_it_writes_nothing_when_a_shared_file_cannot_be_edited(): void
    {
        File::put("{$this->root}/config/menu.php", "<?php\n\nreturn [];\n");
        $before = $this->snapshot();

        $this->generate('Invoice', 'factura/facturas', 'folio:string')
            ->expectsOutputToContain('config/menu.php')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    /** Con las claves en otro orden, la entrada caería en el menú del grupo siguiente. */
    public function test_it_refuses_a_menu_group_it_does_not_recognise(): void
    {
        $this->generate('Invoice', 'factura/facturas', 'folio:string')->assertSuccessful();
        $menu = File::get("{$this->root}/config/menu.php");
        $line = "            'active_route' => 'billing.*',\n";
        $this->assertStringContainsString($line, $menu);
        $moved = str_replace("            ],\n        ],\n    ],\n", "            ],\n{$line}        ],\n        ['label' => 'x',\n            'items' => [\n            ],\n        ],\n    ],\n", str_replace($line, '', $menu));
        File::put("{$this->root}/config/menu.php", $moved);
        $before = $this->snapshot();

        $this->generate('CreditNote', 'nota/notas', 'folio:string')
            ->expectsOutputToContain('config/menu.php')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    /** Un módulo escrito a mano puede no llevar ni `declare` ni ningún `use`. */
    public function test_it_refuses_a_routes_file_it_does_not_recognise(): void
    {
        $this->generate('Invoice', 'factura/facturas', 'folio:string')->assertSuccessful();
        File::put("{$this->root}/app/Modules/Billing/Routes/web.php", "<?php\n\nRoute::get('/billing', fn () => 'hola')->name('billing');\n");
        $before = $this->snapshot();

        $this->generate('CreditNote', 'nota/notas', 'folio:string')
            ->expectsOutputToContain('Routes/web.php')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function invalidInput(): array
    {
        return [
            'módulo de plataforma' => [['module' => 'Access'], 'plataforma'],
            'módulo con ruta' => [['module' => '../Billing'], 'módulo'],
            'modelo reservado por PHP' => [['model' => 'Class'], 'Class'],
            'modelo que choca con lo generado' => [['model' => 'Table'], 'Table'],
            'modelo que choca con lo que se importa' => [['model' => 'Seeder'], 'Seeder'],
            'sin nombre en español' => [['--es' => 'factura'], 'singular/plural'],
            'icono que no existe' => [['--icon' => 'lucide-no-existe'], 'lucide-no-existe'],
            'tipo desconocido' => [['--fields' => 'folio:string,total:dinero'], 'dinero'],
            'campo repetido' => [['--fields' => 'folio:string,folio:text'], 'folio'],
            'campo que ya pone el modelo' => [['--fields' => 'folio:string,deleted_at:date'], 'deleted_at'],
            'campo que tapa a Eloquent' => [['--fields' => 'folio:string,exists:boolean'], 'exists'],
            'enum sin valores' => [['--fields' => 'folio:string,status:enum'], 'status'],
            'enum con un valor que no es palabra' => [['--fields' => 'folio:string,status:enum(1a)'], '1a'],
            'primer campo que no identifica' => [['--fields' => 'total:money'], 'primer campo'],
            'primer campo opcional' => [['--fields' => 'folio:string?'], 'primer campo'],
            'motivo sin trazabilidad' => [['--untraced' => 'Es un catálogo.'], 'trazabilidad'],
        ];
    }

    /** @param  array<string, string>  $input */
    #[DataProvider('invalidInput')]
    public function test_it_refuses_bad_input_before_writing(array $input, string $reason): void
    {
        $before = $this->snapshot();

        $this->artisan('make:crud', [
            'module' => 'Billing', 'model' => 'Invoice', '--es' => 'factura/facturas', '--fields' => 'folio:string',
            ...$input, '--no-interaction' => true,
        ])->expectsOutputToContain($reason)->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    /** Un apóstrofo en un rótulo no puede romper el archivo de textos. */
    public function test_labels_are_written_as_text(): void
    {
        $this->generate('Invoice', "factura d'or/facturas d'or", "folio:string=Folio d'or \\")->assertSuccessful();

        $spanish = $this->config('app/Modules/Billing/Resources/lang/es/invoices.php');
        $this->assertSame("factura d'or", $spanish['model']);
        $this->assertSame("Folio d'or \\", $spanish['fields']['folio']);
    }

    private function generate(string $model, string $spanish, string $fields): mixed
    {
        return $this->artisan('make:crud', [
            'module' => 'Billing', 'model' => $model, '--es' => $spanish, '--fields' => $fields,
            '--module-es' => 'Facturación', '--icon' => 'lucide-receipt', '--no-interaction' => true,
        ]);
    }

    /** @return array<array-key, mixed> */
    private function config(string $file): array
    {
        return require "{$this->root}/{$file}";
    }

    /**
     * Las que agregó el comando: el menú de partida es el del producto, que ya puede
     * tener un módulo con este nombre.
     *
     * @return list<string>
     */
    private function menuRoutes(): array
    {
        [$before, $after] = array_map(fn (array $config): array => array_column(
            collect($config['menu'])->firstWhere('active_route', 'billing.*')['items'] ?? [], 'route',
        ), [require base_path('config/menu.php'), $this->config('config/menu.php')]);

        return array_slice($after, count($before));
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        return collect(File::allFiles($this->root))
            ->mapWithKeys(fn ($file): array => [$file->getRelativePathname() => $file->getContents()])
            ->all();
    }
}
