<?php

declare(strict_types=1);

namespace App\Console\Commands\Make;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * El módulo mínimo (R3) y su alta en `bootstrap/providers.php`.
 *
 * Nace sin pantallas y sin entrada en el menú: las trae cada CRUD.
 */
final readonly class ModuleGenerator
{
    /** Con el que se citan vistas, rutas, permisos y tablas (`module_prefixes`). */
    public string $context;

    public string $folder;

    public function __construct(public string $name)
    {
        self::checkClassName($name, 'módulo');

        if (in_array($name, ['Access', 'Platform'], true)) {
            throw new InvalidArgumentException("{$name} es un módulo de plataforma (R5): lo de negocio va en uno propio.");
        }

        $this->context = strtolower($name);
        $this->folder = "app/Modules/{$name}";
    }

    public function exists(Draft $draft): bool
    {
        return $draft->has("{$this->folder}/{$this->name}ServiceProvider.php");
    }

    public function generate(Draft $draft, string $spanish, string $icon): void
    {
        self::checkIcon($icon);

        $values = [
            'module' => $this->name,
            'context' => $this->context,
            'icon' => $icon,
            'title' => $spanish ?: Str::headline($this->name),
        ];

        $draft->create("{$this->folder}/{$this->name}ServiceProvider.php", 'module/provider', $values);
        $draft->create("{$this->folder}/README.md", 'module/readme', $values);
        $draft->create("{$this->folder}/Config/permissions.php", 'module/permissions', $values);
        $draft->create("{$this->folder}/Routes/web.php", 'module/routes', $values);
        $draft->create("{$this->folder}/Routes/breadcrumbs.php", 'module/breadcrumbs', $values);

        foreach (['es' => $values['title'], 'en' => Str::headline($this->name)] as $locale => $title) {
            $draft->create("{$this->folder}/Resources/lang/{$locale}/permissions.php", 'module/lang', [
                'title' => var_export($title, true),
            ]);
        }

        $providers = 'bootstrap/providers.php';
        $draft->import($providers, "App\\Modules\\{$this->name}\\{$this->name}ServiceProvider");
        $draft->addToList($providers, ['return ['], '];', "    {$this->name}ServiceProvider::class,");
    }

    /** Letras y nada más: de aquí salen carpetas, clases y nombres de tabla. */
    public static function checkClassName(string $name, string $what): void
    {
        $valid = preg_match('/^[A-Z][A-Za-z]+$/', $name) === 1
            // PHP reserva palabras que ni con mayúscula sirven de clase.
            && token_get_all("<?php {$name}")[1][0] === T_STRING
            && ! in_array(strtolower($name), self::RESERVED, true);

        if (! $valid) {
            throw new InvalidArgumentException("«{$name}» no sirve como {$what}: usa letras, en singular y con mayúscula inicial, y que PHP no la reserve.");
        }
    }

    /** Un icono que no existe tira la pantalla entera, y el del menú, todas. */
    public static function checkIcon(string $icon): void
    {
        rescue(fn () => svg($icon), fn () => throw new InvalidArgumentException("El icono «{$icon}» no existe. Los hay en lucide.dev, con el prefijo lucide-."), report: false);
    }

    /** Las que el analizador de PHP lee como nombre y aun así no deja usar. */
    private const RESERVED = [
        'bool', 'enum', 'false', 'float', 'int', 'iterable', 'mixed', 'never', 'null',
        'numeric', 'object', 'parent', 'resource', 'self', 'string', 'true', 'void',
    ];
}
