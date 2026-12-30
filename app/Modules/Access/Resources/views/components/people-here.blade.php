{{-- Quién más tiene abierto lo mismo. Va dentro de `x-data="sharedEditing(…)"`. --}}
<ul x-cloak x-show="people.length > 0" class="flex shrink-0 -space-x-1.5">
    <template x-for="person in people.slice(0, 4)" :key="person.id">
        <li
            :title="texts.here.replace(':name', () => person.name)"
            class="flex size-7 items-center justify-center overflow-hidden rounded-full bg-info text-xs font-semibold text-white ring-2 ring-panel"
        >
            <img x-show="person.photo" :src="person.photo" alt="" class="size-full object-cover">
            <span x-show="! person.photo" x-text="person.name.charAt(0).toUpperCase()" aria-hidden="true"></span>
            <span class="sr-only" x-text="texts.here.replace(':name', () => person.name)"></span>
        </li>
    </template>
    <li x-show="people.length > 4" x-text="'+' + (people.length - 4)" class="flex size-7 items-center justify-center rounded-full bg-panel-alt text-xs font-semibold text-content-muted ring-2 ring-panel"></li>
</ul>
