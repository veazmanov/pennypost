{{-- Suggestions for a name field, inside the `recipient` Alpine scope (resources/js/compose/recipient.js). --}}
<ul id="recipient-options" role="listbox" x-show="open" x-cloak
    {{ $attributes->merge(['class' => 'absolute z-10 max-h-60 overflow-y-auto bg-[var(--paper-card)] border border-[var(--line)] shadow-lg']) }}>
    <template x-for="(user, index) in results" :key="(user.circular ? 'circular-' : '') + user.id">
        <li role="option" :id="'recipient-' + index" :aria-selected="active === index"
            @mousedown.prevent @click="select(user)" :class="active === index && 'underline font-bold'"
            class="px-4 py-3 break-words hover:underline cursor-pointer">
            <span x-text="user.name"></span>
            <span class="text-sm"><span class="opacity-40" x-show="user.username">@</span><span x-text="user.circular ? '(circular)' : user.username"></span></span>
        </li>
    </template>
</ul>
<p class="text-sm" role="status" x-text="searchStatus"></p>
