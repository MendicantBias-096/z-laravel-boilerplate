<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Middleware;

use App\Modules\Access\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Quien se archiva o se desactiva sale en su siguiente petición, también de la API. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        // Quien llega con un token no está en el guard de la sesión.
        $user = $request->user() ?? $request->user('sanctum');

        if (! $user instanceof User || ($user->is_active && ! $user->isArchived())) {
            return $next($request);
        }

        $message = $user->isArchived()
            ? __('access::auth.account_archived')
            : __('access::auth.account_deactivated');

        if ($request->is('api/*')) {
            return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
