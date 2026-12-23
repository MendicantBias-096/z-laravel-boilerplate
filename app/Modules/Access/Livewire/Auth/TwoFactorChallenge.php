<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Auth;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class TwoFactorChallenge extends Component
{
    public string $code = '';

    public string $recovery_code = '';

    public bool $showRecovery = false;

    /**
     * El formulario se envía por HTTP y la página se vuelve a cargar: sin esto
     * reaparece el campo del código y el error de recuperación no se ve.
     */
    public function mount(): void
    {
        $this->showRecovery = $this->getErrorBag()->has('recovery_code');
    }

    public function render(): Factory|View
    {
        return view('access::auth._two-factor-challenge');
    }
}
