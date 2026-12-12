{{-- Package 22: one person in the field "Choose people" (inside x-for, `person`). Text parts only, never HTML. --}}
<button type="button" data-pick x-on:click="toggle(person)" x-bind:aria-pressed="multiple ? (isChosen(person.id) ? 'true' : 'false') : null"
    class="flex min-h-11 w-full items-center gap-2 rounded px-2 py-1 text-start text-gray-950 hover:bg-gray-50 focus:bg-gray-100 focus:outline-none dark:text-white dark:hover:bg-white/5 dark:focus:bg-white/10">
    <span aria-hidden="true" class="inline-flex size-5 shrink-0 items-center justify-center text-primary-600 dark:text-primary-400" x-text="isChosen(person.id) ? '✓' : ''"></span>
    <span class="min-w-0">
        @if ($search)
            <span><template x-for="(part, index) in person.parts" :key="index"><span x-bind:class="part[1] ? 'font-semibold underline decoration-2 underline-offset-2' : ''" x-text="part[0]"></span></template></span>
        @else
            <span x-text="person.label"></span>
        @endif
        <span x-show="person.detail" class="text-gray-600 dark:text-gray-300" x-text="person.detail"></span>
        @if ($search)
            <span x-show="person.groups" class="text-gray-600 dark:text-gray-300" x-text="'· ' + person.groups"></span>
            <span x-show="person.via" class="text-gray-600 dark:text-gray-300" x-text="'· ' + person.via"></span>
        @endif
    </span>
</button>
