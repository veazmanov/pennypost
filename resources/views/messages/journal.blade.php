<aside class="my-4" x-data="journalReader(@js(route('journal.pages')))" x-show="!toSelf" x-cloak>
    <details class="pp-paper-card pp-journal-paper p-4">
        <summary class="cursor-pointer pp-mono text-xs">
            Journal <span x-show="reminders.length" x-text="'· Something to tell ' + query"></span>
        </summary>
        <p class="mt-4 text-sm">Only the text you insert at your cursor becomes part of the letter.</p>
        <div style="max-height:42vh; overflow:auto">
            <template x-for="entry in (expanded ? entries : reminders)" :key="entry.id">
                <section class="mt-4 border-t pt-3">
                    <time class="pp-mono text-xs" x-text="entry.journal_date"></time>
                    <p class="pp-serif whitespace-pre-wrap break-words text-xl" x-text="entry.body"></p>
                    <button type="button" class="pp-link text-sm" @mousedown.prevent @click="insertSelection($el.previousElementSibling)">Insert selection</button>
                    <button type="button" class="pp-link text-sm ml-4" @click="insert(entry.body)" x-text="expanded ? 'Insert whole note' : 'Insert marked passage'"></button>
                </section>
            </template>
            <p class="my-4" x-show="expanded && !entries.length">No notes yet.</p>
        </div>
        <div class="mt-3 flex gap-4 text-sm">
            <button type="button" class="pp-link" x-show="!expanded" @click="browse(1)">Browse journal</button>
            <button type="button" class="pp-link" x-show="expanded && reminders.length" @click="expanded = false">Reminders</button>
            <button type="button" class="pp-link" x-show="expanded && page > 1" @click="browse(page - 1)">Newer</button>
            <button type="button" class="pp-link" x-show="expanded && more" @click="browse(page + 1)">Older</button>
        </div>
        <p role="alert" x-text="error"></p>
    </details>
</aside>
