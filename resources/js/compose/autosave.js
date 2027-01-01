import { escape } from '../editor';

// Mixed into the same Alpine scope as the writer and recipient fields.
export function autosave({ letter, justSaved, hasOldInput, storageKeyPrefix, urls, messages }) {
    return {
        storageKey: storageKeyPrefix + (letter.id ?? 'new'),
        serverCopy: null,
        restoredLocally: false,
        localTimer: null,
        draftId: letter.id,
        formAction: urls.form,
        autosaveUrl: urls.autosave,
        lastSavedJson: null,
        lastChangeAt: 0,
        lastAutosaveAt: Date.now(),
        autosaving: false,
        pendingSubmit: false,
        saveAgain: false,
        saveState: justSaved ? 'saved' : '',
        savedAt: letter.updatedAt ? new Date(letter.updatedAt) : null,

        startAutosave() {
            this.serverCopy = this.snapshot();
            // Old input (e.g. after a 419) may never have reached the database.
            if (this.draftId && !hasOldInput) this.lastSavedJson = JSON.stringify(this.payload());
            this.restoreLocal();
            this.clearBlockedRecipient();

            ['body', 'query', 'recipientId', 'circularId', 'enclosureUrls'].forEach((field) => {
                this.$watch(field, () => {
                    this.lastChangeAt = Date.now();
                    clearTimeout(this.localTimer);
                    this.localTimer = setTimeout(() => this.saveLocal(), 500);
                });
            });

            // Save to the server once typing pauses for 2s, and at least every 20s
            // while it doesn't. After a failure, back off for 15s.
            setInterval(() => {
                if (!this.hasUnsavedChanges()) return;
                const sinceSave = Date.now() - this.lastAutosaveAt;
                if (this.saveState === 'failed' && sinceSave < 15000) return;
                if (Date.now() - this.lastChangeAt >= 2000 || sinceSave >= 20000) this.autosave();
            }, 2000);

            // Phones kill background tabs without warning, so save on the way out.
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') this.autosave(true);
            });

            window.addEventListener('beforeunload', (event) => {
                if (this.hasUnsavedChanges() && !this.submitting) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });

            // Keeps the session (and its CSRF token) alive while the letter is open.
            setInterval(() => this.refreshCsrfToken(), 10 * 60 * 1000);
        },

        snapshot() {
            return {
                body: this.body,
                query: this.query,
                username: this.username,
                recipientId: this.recipientId,
                circularId: this.circularId,
                enclosureUrls: [...this.enclosureUrls],
            };
        },

        payload() {
            return {
                body: this.body,
                italics: true, // see EscapeLettersFromOldPages.php
                recipient_id: this.recipientId || null,
                circular_id: this.circularId || null,
                recipient_name: this.query,
                enclosures: [...this.enclosureUrls],
            };
        },

        hasUnsavedChanges() {
            // A new letter with nothing written isn't worth keeping.
            if (!this.draftId && !this.body.trim()) return false;
            return JSON.stringify(this.payload()) !== this.lastSavedJson;
        },

        // --- Saving to the server -------------------------------------------------

        // The save button. Saves in the background, so the page doesn't reload
        // and the writer keeps their place.
        saveNow() {
            if (!this.$refs.form.reportValidity()) return;
            // Background saves skip an empty new letter, but here it was asked for.
            if (!this.draftId && !this.body.trim()) return this.submitLetter('draft');

            if (!this.hasRecipient()) this.selectExactMatch();
            if (!this.hasRecipient() && this.query.trim()) this.recipientProblem = messages.recipientNotFound;

            if (this.autosaving) this.saveAgain = true;
            else if (this.hasUnsavedChanges()) this.autosave();
            else this.saveState = 'saved';
        },

        autosave(leavingPage = false) {
            if (this.autosaving || this.submitting || !this.hasUnsavedChanges()) return;

            const json = JSON.stringify(this.payload());
            this.autosaving = true;
            this.saveState = 'saving';

            fetch(this.autosaveUrl, {
                method: this.draftId ? 'PUT' : 'POST',
                credentials: 'same-origin',
                // keepalive lets the request outlive the page, but caps the body at 64KB.
                keepalive: leavingPage && json.length < 60000,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                },
                body: json,
            })
                .then((r) => {
                    if (r.status === 419) this.refreshCsrfToken();
                    if (!r.ok) throw new Error(r.status);
                    return r.json();
                })
                .then((data) => {
                    if (!data.saved) { this.saveState = ''; return; }
                    this.lastSavedJson = json;
                    if (!this.draftId) this.adoptDraft(data);
                    this.savedAt = new Date(data.saved_at);
                    this.saveState = 'saved';
                    // The server has everything this browser has, so the local copy can go.
                    if (!this.hasUnsavedChanges()) {
                        clearTimeout(this.localTimer);
                        try { localStorage.removeItem(this.storageKey); } catch (e) {}
                    }
                })
                .catch(() => { this.saveState = 'failed'; })
                .finally(() => {
                    this.autosaving = false;
                    this.lastAutosaveAt = Date.now();
                    if (this.pendingSubmit) {
                        this.pendingSubmit = false;
                        this.$nextTick(() => this.$refs.form.requestSubmit());
                    } else if (this.saveAgain) {
                        this.autosave();
                    }
                    this.saveAgain = false;
                });
        },

        // The first background save of a new letter creates a draft; from
        // then on, everything (including Save draft and Seal & send) updates it.
        adoptDraft(data) {
            this.draftId = data.id;
            this.formAction = data.update_url;
            this.autosaveUrl = data.autosave_url;
            try { localStorage.removeItem(this.storageKey); } catch (e) {}
            this.storageKey = storageKeyPrefix + data.id;
            this.saveLocal();
            history.replaceState(history.state, '', data.edit_url);
        },

        onSubmit(event) {
            // Let an in-flight autosave finish first, or a new letter could
            // be created twice: once by the autosave, once by this submit.
            if (this.autosaving) {
                event.preventDefault();
                this.pendingSubmit = true;
                return;
            }
            this.submitting = true;
        },

        saveStatus() {
            if (this.saveState === 'saving') return messages.saving;
            if (this.saveState === 'failed') return messages.saveFailed;
            if (this.saveState === 'saved') {
                const time = this.savedAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                return messages.savedAt.replace(':time', time);
            }
            return '';
        },

        refreshCsrfToken() {
            return fetch(urls.csrfToken, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : null))
                .then((data) => {
                    if (!data?.token) return;
                    document.querySelectorAll('input[name=_token]').forEach((input) => { input.value = data.token; });
                    document.querySelector('meta[name=csrf-token]')?.setAttribute('content', data.token);
                })
                .catch(() => {});
        },

        // --- The browser's own copy -------------------------------------------------

        saveLocal() {
            try {
                localStorage.setItem(this.storageKey, JSON.stringify({ ...this.snapshot(), italics: true, savedAt: Date.now() }));
            } catch (e) {}
        },

        restoreLocal() {
            let stored = null;
            try {
                stored = JSON.parse(localStorage.getItem(this.storageKey));
            } catch (e) {}

            if (!stored || typeof stored.body !== 'string') return;
            // Kept since before letters had italics, so its asterisks are just asterisks.
            if (!stored.italics) stored.body = escape(stored.body);
            if (stored.body === '' || stored.body === this.body) return;
            // Older than what the server has (e.g. edited since on another device).
            if (letter.updatedAt && stored.savedAt < letter.updatedAt) return;

            this.body = stored.body;
            this.username = stored.username ?? null;
            this.query = stored.query ?? this.query;
            this.circularId = stored.circularId ?? '';
            this.recipientId = this.circularId ? '' : stored.recipientId ?? this.recipientId;
            this.enclosureUrls = Array.isArray(stored.enclosureUrls) ? stored.enclosureUrls : this.enclosureUrls;
            this.restoredLocally = true;
        },

        discardLocal() {
            try { localStorage.removeItem(this.storageKey); } catch (e) {}
            Object.assign(this, {
                ...this.serverCopy,
                enclosureUrls: [...this.serverCopy.enclosureUrls],
            });
            this.clearBlockedRecipient();
            this.restoredLocally = false;
            // The watchers fire after this tick; undo the local save they schedule.
            setTimeout(() => clearTimeout(this.localTimer));
        },
    };
}
