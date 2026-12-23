<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Auth;

use App\Modules\Access\Database\Seeders\UsersTableSeeder;
use App\Modules\Access\Models\User;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LockoutResponse;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Livewire\Attributes\Validate;
use Livewire\Component;

class Login extends Component
{
    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Pasa por los pasos de Fortify, los mismos que usa `POST /login`.
     *
     * Autenticar aquí con `Auth::attempt()` se saltaba el segundo factor: quien
     * lo tenía activo entraba solo con su contraseña.
     *
     * Falta a propósito `CanonicalizeUsername`: el alta guarda el correo como
     * se escribe, y buscarlo en minúsculas dejaría fuera en Postgres a quien se
     * registró con mayúsculas.
     */
    public function login(): void
    {
        $this->validate();

        // Los pasos leen un formulario de login; la petición de Livewire no lo es.
        $request = Request::create('/login', 'POST', [
            'email' => $this->email,
            'password' => $this->password,
            'remember' => $this->remember,
        ], server: ['REMOTE_ADDR' => request()->ip()]);
        $request->setLaravelSession(session()->driver());

        // Cada paso que corta devuelve su respuesta; `null` es que entró. Los
        // errores salen como ValidationException y Livewire los pinta en `email`.
        $response = app(Pipeline::class)
            ->send($request)
            ->through(array_filter([
                EnsureLoginIsNotThrottled::class,
                Features::enabled(Features::twoFactorAuthentication()) ? RedirectsIfTwoFactorAuthenticatable::class : null,
                AttemptToAuthenticate::class,
                PrepareAuthenticatedSession::class,
            ]))
            ->then(fn (): null => null);

        if ($response instanceof LockoutResponse) {
            $response->toResponse($request);

            return;
        }

        $this->redirectRoute($response === null ? 'dashboard' : 'two-factor.login', navigate: true);
    }

    /**
     * Acceso directo sin contraseña para los usuarios sembrados.
     *
     * Solo existe en local. En cualquier otro entorno responde 403 aunque
     * alguien invoque el método desde el cliente, porque la comprobación
     * vive en el servidor y no en el `@if` de la vista.
     *
     * La segunda guarda es la que importa: `isLocal()` depende de una variable
     * de entorno, y una plantilla copiada con `APP_ENV=local` bastaría para
     * entrar en cualquier cuenta con solo su correo. Acotado a las cuentas de
     * ejemplo, ese fallo deja de dar acceso a nada que exista en producción.
     */
    public function quickLogin(string $email): void
    {
        abort_unless(app()->isLocal(), 403);
        abort_unless(in_array($email, UsersTableSeeder::DEMO_EMAILS, true), 403);

        $user = User::where('email', $email)->first();

        // Sin seeders la tabla está vacía y `firstOrFail()` daba un 404 mudo
        // que no decía qué faltaba. El error nombra el arreglo.
        if ($user === null) {
            $this->addError('email', "No user {$email}. Run: php artisan db:seed");

            return;
        }

        Auth::login($user);
        Session::regenerate();

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function render(): Factory|View
    {
        return view('access::auth._login');
    }
}
