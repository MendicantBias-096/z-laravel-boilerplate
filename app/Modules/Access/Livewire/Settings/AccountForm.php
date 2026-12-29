<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Settings;

use App\Modules\Access\Livewire\Concerns\InteractsWithCurrentUser;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

class AccountForm extends Component
{
    use Interactions, InteractsWithCurrentUser;

    public string $username = '';

    public string $email = '';

    public function mount(): void
    {
        $user = $this->currentUser();

        $this->username = $user->username;
        $this->email = $user->email;
    }

    public function save(): void
    {
        $userId = auth()->id();
        $user = $this->currentUser();

        $this->validate([
            'username' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('users', 'username')->ignore($userId)->withoutTrashed()],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)->withoutTrashed()],
        ]);

        $emailChanged = $user->email !== $this->email;

        $user->update([
            'username' => $this->username,
            'email' => $this->email,
            'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
        ]);

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        $this->dispatch('profile-updated');

        $this->toast()->success(__('platform::settings.account_updated'), __('platform::settings.account_saved'))->send();
    }

    public function render(): Factory|View
    {
        return view('access::settings._account-form');
    }
}
