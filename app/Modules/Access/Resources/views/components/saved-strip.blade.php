{{-- Lo que otra persona acaba de guardar. Va dentro de `x-data="sharedEditing(…)"`. --}}
<div role="status">
    <div x-cloak x-show="saved" class="mb-4 flex items-center gap-3 rounded-lg border border-info/55 bg-info/10 px-4 py-2.5">
        @svg('lucide-users', 'size-4 shrink-0 text-info', ['aria-hidden' => 'true'])
        <p class="min-w-0 flex-1 text-sm text-content wrap-anywhere" x-text="savedText"></p>
        <x-zygma-btn variant="secondary" type="button" class="shrink-0" target="bringChanges" x-on:click="$wire.bringChanges().then(() => saved = null)">{{ __('access::editing.bring') }}</x-zygma-btn>
    </div>
</div>
