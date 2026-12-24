<?php

declare(strict_types=1);

namespace App\Modules\Platform\Livewire\Layouts;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Navbar extends Component
{
    #[On('profile-updated')]
    public function refreshUser(): void
    {
        // Re-renders the component with fresh auth data
    }

    public function render(): Factory|View
    {
        return view('components.layouts.navbar', [
            // `?->` y no un assert: el navbar es UI compartida y no debe
            // asumir sesión. La vista ya trata el caso sin usuario.
            'user' => auth()->user()?->load('profile'),
        ]);
    }
}
