import axios from 'axios';

function selectedText(element) {
    const selection = window.getSelection();
    return selection.rangeCount && element.contains(selection.getRangeAt(0).commonAncestorContainer)
        ? selection.toString().trim() : '';
}

export function journalNote(url, me) {
    return {
        editing: false, marking: false, passage: '', name: '', friend: null, people: [], error: '',
        selectText() {
            this.passage = selectedText(this.$refs.note);
        },
        startMark() {
            this.passage = selectedText(this.$refs.note) || this.passage || this.$refs.note.textContent;
            this.marking = true;
        },
        async search() {
            const q = this.name.trim();
            this.people = [];
            this.error = '';
            if (!q || this.friend) return;
            try {
                const { data } = await axios.get(url, { params: { q } });
                if (q !== this.name.trim() || this.friend) return;
                this.people = data.filter(person => person.id !== me);
                if (!this.people.length) this.error = 'No friends found.';
            } catch {
                this.error = 'Could not search. Try again.';
            }
        },
    };
}

export function journalReader(url) {
    return {
        entries: [], reminders: [], page: 1, more: false, expanded: false, error: '', serial: 0,
        init() {
            this.$watch('recipientId', () => this.forFriend());
            this.forFriend();
        },
        async forFriend() {
            const serial = ++this.serial;
            this.reminders = [];
            if (!this.recipientId || this.toSelf) return;
            try {
                const { data } = await axios.get(url, { params: { friend: this.recipientId } });
                if (serial === this.serial) this.reminders = data.data;
            } catch {
                this.error = 'Could not load reminders.';
            }
        },
        async browse(page) {
            this.error = '';
            try {
                const { data } = await axios.get(url, { params: { page } });
                this.entries = data.data;
                this.page = page;
                this.more = !!data.next_page_url;
                this.expanded = true;
            } catch {
                this.error = 'Could not open your journal. Try again.';
            }
        },
        insertSelection(node) {
            this.insert(selectedText(node));
        },
        insert(text) {
            if (!text) {
                this.error = 'Select the passage you want to include first.';
                return;
            }
            const field = document.getElementById('body');
            const pos = field.selectionStart;
            const before = field.value.slice(0, pos);
            const after = field.value.slice(pos);
            const addition = (before && !before.endsWith('\n') ? '\n\n' : '') + text
                + (after && !after.startsWith('\n') ? '\n\n' : '');
            if (field.value.length + addition.length > field.maxLength) {
                this.error = 'This would exceed the letter limit. Select a shorter passage.';
                return;
            }
            this.error = '';
            field.setRangeText(addition, pos, pos, 'end');
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.focus();
        },
    };
}
