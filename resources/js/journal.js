import { letterEditor } from './editor';

export function journalNote(createUrl, url, version, day, body) {
    let pending;
    let editor;
    return {
        url, version, saving: false, failed: false, timer: null,
        saved: '', status: 'Private · Saves automatically',
        italic: false,
        init() {
            editor = letterEditor(this.$refs.body, {
                value: body,
                onInput: () => this.changed(),
                onItalicChange: (italic) => { this.italic = italic; },
            });
            this.saved = editor.value;
        },
        toggleItalic() { editor.toggleItalic(); },
        changed() {
            clearTimeout(this.timer);
            this.status = 'Unsaved changes';
            this.timer = setTimeout(() => this.save(), 800);
        },
        save() {
            clearTimeout(this.timer);
            if (!pending) {
                pending = this.persist().finally(() => { pending = null; });
            }
            return pending;
        },
        async persist() {
            const body = editor.value;
            if (body === this.saved) {
                this.failed = false;
                this.status = this.url ? 'Saved' : 'Private · Saves automatically';
                return;
            }
            if (!body.trim()) {
                this.status = 'Write something or use Delete note to remove this page.';
                return;
            }
            this.saving = true;
            this.failed = false;
            this.status = 'Saving…';
            let response;
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                response = await fetch(this.url || createUrl, {
                    method: this.url ? 'PUT' : 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ day, body, italics: true, version: this.version }),
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('Journal save failed');
                const data = await response.json();
                if (!data.version || !data.url) throw new Error('Invalid save response');
                this.url = data.url;
                this.version = data.version;
                this.saved = body;
                this.status = 'Saved';
            } catch {
                this.failed = true;
                this.status = [404, 409].includes(response?.status)
                    ? 'This page changed elsewhere. Copy your edits before reloading.'
                    : 'Could not save. Keep this page open and try again.';
            } finally {
                clearTimeout(timeout);
                this.saving = false;
            }
            if (!this.failed && editor.value !== body) await this.persist();
        },
        async followLink(event) {
            if (event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const link = event.target.closest('a[href]');
            if (!link || link.target || link.origin !== location.origin) return;
            if (!this.saving && this.saved === editor.value) return;
            event.preventDefault();
            await this.save();
            if (this.saved === editor.value) location.assign(link.href);
        },
        warnIfUnsaved(event) {
            if (this.saving || this.saved !== editor.value) {
                event.preventDefault();
                event.returnValue = '';
            }
        },
        confirmDelete(event) {
            if (this.saving || !confirm('Permanently delete this note?')) {
                event.preventDefault();
                return;
            }
            clearTimeout(this.timer);
            this.saved = editor.value;
        },
    };
}
