<?php

declare(strict_types=1);

namespace App\Modules\Platform\Livewire\Notifications;

use App\Modules\Platform\Livewire\Concerns\InteractsWithOwnNotifications;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

class NotificationsBell extends Component
{
    use Interactions, InteractsWithOwnNotifications;

    public int $unreadCount = 0;

    public function mount(): void
    {
        $this->refreshCount();
    }

    #[On('notifications:refresh')]
    public function refreshCount(): void
    {
        $this->unreadCount = $this->ownUnreadNotifications()->count();
    }

    public function markAsRead(string $id): void
    {
        $this->ownUnreadNotifications()
            ->where('id', $id)
            ->update(['read_at' => now()]);

        $this->dispatch('notifications:refresh');
    }

    public function markAsUnread(string $id): void
    {
        $this->ownNotifications()
            ->where('id', $id)
            ->update(['read_at' => null]);

        $this->dispatch('notifications:refresh');
    }

    public function markAllAsRead(): void
    {
        $this->ownUnreadNotifications()->update(['read_at' => now()]);

        $this->dispatch('notifications:refresh');
        $this->toast()->success(__('platform::notifications.all_read'), __('platform::notifications.all_read_desc'))->send();
    }

    public function deleteNotification(string $id): void
    {
        $this->ownNotifications()->where('id', $id)->update(['deleted_at' => now()]);

        $this->dispatch('notifications:refresh');
    }

    public function goToNotification(string $id): void
    {
        $notification = $this->ownNotifications()->findOrFail($id);
        $notification->markAsRead();

        $this->dispatch('notifications:refresh');

        $url = $notification->data['url'] ?? '/dashboard';
        $this->redirect($url, navigate: true);
    }

    protected function getGroupedNotifications(): Collection
    {
        $notifications = $this->ownNotifications()->take(6)->get();

        $today = now()->startOfDay();
        $yesterday = now()->subDay()->startOfDay();

        return $notifications->groupBy(function ($notification) use ($today, $yesterday): string {
            if ($notification->created_at >= $today) {
                return __('platform::notifications.group_today');
            }
            if ($notification->created_at >= $yesterday) {
                return __('platform::notifications.group_yesterday');
            }

            return __('platform::notifications.group_older');
        });
    }

    public function render(): Factory|View
    {
        return view('platform::livewire.notifications.notifications-bell', [
            'grouped' => $this->getGroupedNotifications(),
        ]);
    }
}
