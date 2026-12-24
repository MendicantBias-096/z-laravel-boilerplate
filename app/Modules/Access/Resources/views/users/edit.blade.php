<x-layouts.app fixed :title="__('access::users.title')">
    @livewire('access::users.form', ['record' => $user])
</x-layouts.app>
