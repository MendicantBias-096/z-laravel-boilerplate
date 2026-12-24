<?php

declare(strict_types=1);

namespace Tests\Arch;

use App\Modules\Access\Models\User;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use PHPat\Selector\Selector;
use PHPat\Selector\SelectorInterface;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * Las reglas de docs/ARCHITECTURE_RULES.md que son aserciones de dependencia.
 *
 * Corren dentro de PHPStan, así que no hay un segundo binario ni una segunda
 * pasada de CI. Lo que no es una dependencia entre clases —semántica de una
 * llamada, forma de una firma, ciclos— no vive aquí: va a `arch:check`.
 *
 * Las que comparan un módulo con los demás (R8, R43) salen una por carpeta de
 * `app/Modules/`: uno nuevo queda cubierto sin tocar este archivo.
 */
final class ArchitectureRules
{
    private const MODULE = '/^App\\\\Modules\\\\[A-Za-z]+';

    /**
     * R17 · La UI es la punta: nada del resto del código la importa.
     *
     * Es lo que permite que un módulo no tenga pantallas (R3).
     */
    public function test_r17_nada_importa_livewire(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App'))
            ->excluding(
                self::in('Livewire'),
                self::in('Tests'),
            )
            ->shouldNotDependOn()
            ->classes(self::in('Livewire'))
            ->because('la UI es la punta: si algo de abajo la importa, el módulo ya no puede existir sin pantallas (R17)');
    }

    /**
     * R8 · De otro módulo se usan sus `Contracts/` y sus `Events/`.
     *
     * `Platform` queda abierto porque es la base que todos comparten (R9), y
     * `Access\Models\User` porque el framework lo pide.
     *
     * @return iterable<string, Rule>
     */
    public function test_r8_de_otro_modulo_solo_lo_publico(): iterable
    {
        foreach (self::modules() as $module) {
            yield $module => PHPat::rule()
                ->classes(Selector::inNamespace("App\Modules\\{$module}"))
                ->excluding(Selector::inNamespace("App\Modules\\{$module}\Tests"))
                ->shouldNotDependOn()
                ->classes(Selector::inNamespace(self::MODULE.'/', true))
                ->excluding(
                    Selector::inNamespace("App\Modules\\{$module}"),
                    Selector::inNamespace('App\Modules\Platform'),
                    self::in('Contracts'),
                    self::in('Events'),
                    Selector::classname(User::class),
                )
                ->because('lo demás es privado: pide un contrato, o escucha un evento (R8)');
        }
    }

    /**
     * R43 · Un job es siempre del módulo que lo ejecuta.
     *
     * @return iterable<string, Rule>
     */
    public function test_r43_nadie_encola_jobs_de_otro(): iterable
    {
        foreach (self::modules() as $module) {
            yield $module => PHPat::rule()
                ->classes(Selector::inNamespace("App\Modules\\{$module}"))
                ->shouldNotDependOn()
                ->classes(self::in('Jobs'))
                ->excluding(Selector::inNamespace("App\Modules\\{$module}"))
                ->because('encolar el job de otro es darle una orden: avisa con un evento (R43)');
        }
    }

    /**
     * R9 · `Platform` es la base del grafo y no depende de nadie.
     *
     * Cicatriz: `NotificationsService` vivía en Platform y hacía
     * `User::permission($p)->get()` — la base preguntándole a la capa de
     * encima. Se invierte con un contrato que Platform define y Access
     * implementa.
     */
    public function test_r9_platform_no_depende_de_nadie(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Modules\Platform'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace(self::MODULE.'/', true))
            ->excluding(Selector::inNamespace('App\Modules\Platform'))
            ->because('Platform es la base del grafo; lo que necesite de arriba se invierte con un contrato (R9)');
    }

    /** R9 · `Access` solo mira hacia abajo, y abajo solo está `Platform`. */
    public function test_r9_access_solo_depende_de_platform(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Modules\Access'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace(self::MODULE.'/', true))
            ->excluding(
                Selector::inNamespace('App\Modules\Access'),
                Selector::inNamespace('App\Modules\Platform'),
            )
            ->because('Access es plataforma: no puede depender de un módulo de negocio (R9)');
    }

    /**
     * R13 · Un contrato devuelve DTOs, nunca modelos.
     *
     * Un modelo Eloquent no es una clase, es un grafo navegable: publicarlo
     * publica su clausura entera. Es la regla que hace que R8 se sostenga.
     */
    public function test_r13_contracts_no_dependen_de_models(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Contracts'))
            ->shouldNotDependOn()
            ->classes(self::in('Models'))
            ->because('un contrato que devuelve un modelo es un import disfrazado, y arrastra sus relaciones al otro lado de la frontera (R13)');
    }

    /**
     * R17 · Un modelo no llama al caso de uso.
     *
     * Si lo hace, la lógica vuelve a esconderse dentro del modelo, que es de
     * donde R19 la saca.
     */
    public function test_r17_models_no_dependen_de_actions(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Models'))
            ->shouldNotDependOn()
            ->classes(self::in('Actions'))
            ->because('si el modelo llama al Action, la lógica se esconde donde nadie la busca (R17)');
    }

    /**
     * R21 · Un caso de uso es una clase final con un solo método público.
     *
     * `handle()` y no `__invoke()` porque es greppable: `grep -r "handle("`
     * lista los casos de uso de un módulo que no conoces.
     */
    public function test_r21_actions_son_final(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Actions'))
            ->shouldBeFinal()
            ->because('un caso de uso se compone, no se extiende (R21)');
    }

    /** R21 · Y ese método se llama `handle`. */
    public function test_r21_actions_tienen_un_solo_metodo_handle(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Actions'))
            ->shouldHaveOnlyOnePublicMethodNamed('handle')
            ->because('un archivo, una acción, un test; en cuanto hay dos métodos públicos vuelve a ser un Service (R21)');
    }

    /**
     * R24 · Un DTO es una `final readonly class` de PHP.
     *
     * Seis líneas, cero dependencias, y PHPStan lo entiende completo. Se
     * descartó spatie/laravel-data: resuelve problemas que este proyecto no
     * tiene y los heredarían todos los productos instanciados.
     */
    public function test_r24_los_dtos_son_readonly(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Data'))
            ->shouldBeReadonly()
            ->because('un DTO es una caja de datos: si se puede mutar, deja de ser una foto del instante (R24)');
    }

    /** R24 · Y final, por la misma razón que el Action. */
    public function test_r24_los_dtos_son_final(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Data'))
            ->shouldBeFinal()
            ->because('un DTO no se extiende: se construye otro (R24)');
    }

    /**
     * R14 · Un evento entre módulos se despacha después del commit.
     *
     * Sin esto el listener manda el correo sobre una factura que el rollback
     * dejó sin existir. La otra mitad de R14 —que el listener sea
     * `ShouldQueue`— no se puede afirmar aquí: el vínculo evento-listener se
     * resuelve en runtime, así que vive en un test.
     */
    public function test_r14_los_eventos_se_despachan_tras_el_commit(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Events'))
            ->shouldImplement()
            ->classes(Selector::classname(ShouldDispatchAfterCommit::class))
            ->because('un evento despachado dentro de la transacción avisa de algo que puede no haber ocurrido (R14)');
    }

    /**
     * R15 · Un evento lleva datos, no el modelo.
     *
     * El modelo llega como está ahora y no como estaba cuando pasó.
     */
    public function test_r15_un_evento_no_lleva_modelos(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Events'))
            ->shouldNotDependOn()
            ->classes(self::in('Models'))
            ->because('un evento es una foto: con el modelo, quien lo recibe lee lo que hay después (R15)');
    }

    /** R15 · Y nadie lo cambia en el camino. Los de WebSocket no cruzan módulos. */
    public function test_r15_un_evento_es_inmutable(): Rule
    {
        return PHPat::rule()
            ->classes(self::in('Events'))
            ->excluding(Selector::implements(ShouldBroadcast::class))
            ->shouldBeReadonly()
            ->because('un evento describe algo que ya pasó (R15)');
    }

    /**
     * Una carpeta de cualquier módulo, con sus subcarpetas.
     *
     * PHPat compara el namespace sin la clase, así que la carpeta puede ser lo
     * último: pedir `\\` detrás dejaba fuera a todo lo que cuelga directo de ella.
     * Sin nada detrás, `Data` elegiría también `Database`.
     *
     * @return non-empty-string
     */
    public static function folder(string $folder): string
    {
        return self::MODULE.'\\\\'.$folder.'(\\\\|$)/';
    }

    private static function in(string $folder): SelectorInterface
    {
        return Selector::inNamespace(self::folder($folder), true);
    }

    /** @return list<string> */
    private static function modules(): array
    {
        return array_map(basename(...), glob(dirname(__DIR__, 2).'/app/Modules/*', GLOB_ONLYDIR) ?: []);
    }
}
