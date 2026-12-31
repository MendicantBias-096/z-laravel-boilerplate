<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Make\CrudField;
use App\Console\Commands\Make\CrudGenerator;
use App\Console\Commands\Make\Draft;
use App\Console\Commands\Make\GeneratesFiles;
use App\Console\Commands\Make\ModuleGenerator;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use InvalidArgumentException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/** El CRUD entero, de la migración a la prueba. Si falta el módulo, lo crea. */
class MakeCrud extends Command implements PromptsForMissingInput
{
    use GeneratesFiles;

    protected $signature = 'make:crud
        {module : El módulo donde vive, en inglés: Billing}
        {model : El modelo, en inglés y singular: Invoice}
        {--es= : Su nombre en español, singular/plural: factura/facturas}
        {--fields= : Los campos, nombre:tipo?=Rótulo, separados por comas}
        {--module-es= : Si el módulo es nuevo, su nombre en pantalla: Facturación}
        {--icon= : Un icono de lucide.dev: lucide-receipt}
        {--untraced= : Con trazabilidad, por qué no se registran sus cambios. Sin motivo, se registran}
        {--migrate : Al terminar, crea la tabla y reparte los permisos}';

    protected $description = 'Crea un CRUD completo: tabla, formulario, permisos, rutas, menú, textos y prueba';

    protected $help = <<<'HELP'
        Sin opciones, pregunta lo que falte. Escrito de una vez:

          php artisan make:crud Billing Invoice --es=factura/facturas \
            --fields="folio:string, total:money, issued_at:date?=Emisión, status:enum(draft=Borrador/paid=Pagada)=Estado"

        Tipos de campo: string, text, email, integer, decimal, money, date, boolean y enum.
        El ? hace el campo opcional. El primero identifica al registro: string o email, obligatorio.
        HELP;

    public function handle(): int
    {
        $written = $this->generate(function (Draft $draft): void {
            $module = new ModuleGenerator($this->argument('module'));
            $model = $this->argument('model');
            CrudGenerator::checkModel($model);
            $draft->refuseExisting("{$module->folder}/Models/{$model}.php");

            $isNew = ! $module->exists($draft);
            $title = $isNew ? $this->askFor('module-es', "{$module->name} es nuevo. ¿Cómo se llama en pantalla?", 'Facturación', Str::headline($module->name)) : '';
            $icon = $this->askFor('icon', '¿Qué icono lleva?', 'lucide-receipt', $isNew ? 'lucide-box' : $this->iconOf($module, $draft), ModuleGenerator::checkIcon(...));
            $names = $this->askFor('es', "¿Cómo se llama {$model} en español, singular/plural?", 'factura/facturas', check: CrudGenerator::parseNames(...));
            [$singular, $plural] = CrudGenerator::parseNames($names);
            $fields = $this->fields();
            $untraced = $this->reasonNotToRecord($model);

            if ($isNew) {
                $module->generate($draft, $title, $icon);
            }

            new CrudGenerator($module, $model, $singular, $plural, $fields, $icon, $untraced === null && $this->traceRecords(), $untraced)->generate($draft);
        });

        if (! $written) {
            return self::FAILURE;
        }

        $this->tellIfRecorded();

        return $this->finish();
    }

    /** Desde que se instala `zygma/trace` se puede dejar un modelo fuera. */
    private function hasTrace(): bool
    {
        return config('activity.chain') !== null;
    }

    /**
     * Registrarlo pide además que el paquete ya guarde la auditoría: antes de seguir su
     * guía, `audits` es la de la base, y ahí no cabe el UUID de estos modelos.
     */
    private function traceRecords(): bool
    {
        return $this->hasTrace() && is_a((string) config('audit.implementation'), 'Zygma\Trace\Models\Audit', true);
    }

    /** `null` si nadie dio un motivo: sus cambios se registran, si se puede. */
    private function reasonNotToRecord(string $model): ?string
    {
        $given = $this->option('untraced');

        if ($given !== null && ! $this->hasTrace()) {
            throw new InvalidArgumentException('--untraced es para un proyecto con trazabilidad, y este no la tiene.');
        }

        $asks = $given === null && $this->traceRecords() && $this->input->isInteractive()
            && ! confirm("¿Registrar cada cambio de {$model}?", yes: 'Sí', no: 'No', hint: 'Lo que se registra ya no se puede borrar.');

        if ($given === null && ! $asks) {
            return null;
        }

        return $this->askFor('untraced', '¿Por qué no? El motivo queda escrito en el módulo')
            ?: throw new InvalidArgumentException('--untraced lleva el motivo: --untraced="Es un catálogo que nadie edita."');
    }

    /** Que se sepa qué quedó decidido: lo registrado ya no se borra. */
    private function tellIfRecorded(): void
    {
        if (! $this->hasTrace() || $this->option('untraced') !== null) {
            return;
        }

        if (! $this->traceRecords()) {
            $this->components->warn('Falta decidir si sus cambios se registran: termina la guía de trazabilidad, o déjalo fuera con --untraced="el motivo".');
        } elseif (! $this->input->isInteractive()) {
            $this->components->info('Cada cambio se registra, y lo registrado ya no se puede borrar. Para dejarlo fuera: --untraced="el motivo".');
        }
    }

    /** La tabla y los permisos piden la base: se pregunta, o se dice cómo. */
    private function finish(): int
    {
        // Con dos cuentas en la base, la de la aplicación no crea tablas. Y solo Postgres
        // deja dar permisos sobre las que todavía no existen.
        $owner = config('database.connections.migra');
        $migrate = $owner === null ? 'migrate' : 'migrate --database=migra';
        $grant = $owner === null || $owner['driver'] === 'pgsql' ? [] : ['Dale permisos sobre la tabla nueva a la cuenta de la aplicación: hasta entonces no la lee'];
        $now = $this->option('migrate')
            || ($this->input->isInteractive() && confirm('¿Crear la tabla y repartir los permisos ahora?', yes: 'Sí', no: 'No'));

        if (! $now) {
            $this->components->info('Falta crear la tabla y repartir los permisos:');
            $this->components->bulletList(["php artisan {$migrate}", 'php artisan roles:sync', ...$grant]);

            return self::SUCCESS;
        }

        // En otro proceso: este arrancó sin el provider que se acaba de escribir.
        foreach (['config:clear', $migrate, 'roles:sync'] as $command) {
            $result = Process::path(base_path())->forever()->run([PHP_BINARY, 'artisan', ...explode(' ', $command), '--no-interaction']);

            if ($result->failed()) {
                $this->components->error("{$command} falló. Los archivos ya están escritos.");
                $this->line($result->output().$result->errorOutput());

                return self::FAILURE;
            }

            $this->components->twoColumnDetail($command, '<fg=green>listo</>');
        }

        array_map($this->components->warn(...), $grant);

        return self::SUCCESS;
    }

    /** @return list<CrudField> */
    private function fields(): array
    {
        $given = trim((string) $this->option('fields'));

        if ($given !== '' || ! $this->input->isInteractive()) {
            return CrudField::parseList($given);
        }

        $fields = [];

        do {
            $field = $this->askForField($fields === []);
            $fields = $field instanceof CrudField ? [...$fields, $field] : $fields;
        } while ($field instanceof CrudField);

        CrudField::checkList($fields);

        return $fields;
    }

    private function askForField(bool $isFirst): ?CrudField
    {
        $name = trim(text(
            label: $isFirst ? 'Primer campo, el que identifica al registro' : 'Otro campo (vacío para terminar)',
            placeholder: $isFirst ? 'folio' : 'issued_at',
            required: $isFirst,
        ));

        if ($name === '') {
            return null;
        }

        $types = $isFirst ? array_intersect_key(CrudField::TYPES, ['string' => true, 'email' => true]) : CrudField::TYPES;
        $type = (string) select('Tipo', $types, scroll: 9);
        $options = $type === 'enum' ? text('Valores, valor=Rótulo separados por /', 'draft=Borrador/paid=Pagada', required: true) : '';
        $label = text('Rótulo en español', default: CrudField::humanize($name), required: true);
        $required = $isFirst || $type === 'boolean' || confirm('¿Es obligatorio?', yes: 'Sí', no: 'No');

        try {
            return new CrudField($name, $type, $required, trim($label), CrudField::parseOptions($options));
        } catch (InvalidArgumentException $refused) {
            // En una terminal se vuelve a preguntar: lo contestado no se pierde.
            $this->components->error($refused->getMessage());

            return $this->askForField($isFirst);
        }
    }

    private function iconOf(ModuleGenerator $module, Draft $draft): string
    {
        $config = $draft->path("{$module->folder}/Config/permissions.php");

        return (is_file($config) ? (require $config)['icon'] ?? null : null) ?? 'lucide-box';
    }

    /** @return array<string, array{string, string}> */
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'module' => ['¿En qué módulo? En inglés, con mayúscula inicial', 'Billing'],
            'model' => ['¿Qué modelo? En inglés y singular', 'Invoice'],
        ];
    }
}
