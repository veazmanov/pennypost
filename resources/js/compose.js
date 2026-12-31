import { autosave } from './compose/autosave';
import { recipient } from './compose/recipient';
import { letterEditor } from './editor';

export default function compose(options) {
    const { letter, messages, maxLength } = options;
    let editor; // kept out of Alpine's reactive data, which would wrap its DOM nodes
    return {
        ...recipient(options),
        ...autosave(options),
        get toSelf() { return Number(this.recipientId) === letter.authorId; },
        body: letter.body,
        enclosureUrls: letter.enclosures,
        italic: false,
        fullscreen: false,
        submitting: false,
        bodyProblem: '',

        init() {
            this.$watch('fullscreen', (value) => {
                document.body.classList.toggle('pp-fullscreen-editor', value);
            });

            editor = letterEditor(this.$refs.body, {
                value: this.body,
                maxLength,
                onInput: (body) => { this.body = body; },
                onItalicChange: (italic) => {
                    if (italic === this.italic) return;
                    this.italic = italic;
                    // The buttons in the page header live outside this component.
                    window.dispatchEvent(new CustomEvent('italic-state', { detail: italic }));
                },
            });
            // Restoring or discarding a local copy changes the letter from outside.
            this.$watch('body', (body) => { if (body !== editor.value) editor.value = body; });

            this.startAutosave();
            const announce = () => window.dispatchEvent(new CustomEvent('journal-mode', { detail: this.toSelf }));
            this.$watch('recipientId', announce);
            this.$nextTick(announce);

            ['recipientId', 'circularId'].forEach((field) => {
                this.$watch(field, (id) => { if (id) this.recipientProblem = ''; });
            });
            // The editor stops most typing at the limit, but not italics or phone
            // keyboards. Counted in whole characters, as the server does.
            this.$watch('body', (body) => {
                const tooLong = body.length > maxLength && [...body].length > maxLength;
                this.bodyProblem = tooLong ? messages.bodyTooLong : '';
            });
        },

        toggleItalic() { editor.toggleItalic(); },

        submitLetter(intent) {
            this.$refs.intent.value = intent;
            this.$refs.form.requestSubmit();
        },

        requestSend() {
            if (!this.hasRecipient()) this.selectExactMatch();

            this.recipientProblem = '';
            this.bodyProblem = '';

            if (!this.hasRecipient()) {
                this.recipientProblem = this.query.trim() ? messages.recipientNotFound : messages.recipientMissing;
                this.$refs.recipient.focus();
                return;
            }

            if (!this.body.trim()) {
                this.bodyProblem = messages.bodyEmpty;
                this.$refs.body.focus();
                return;
            }

            if (this.toSelf) {
                this.submitLetter('send');
                return;
            }
            this.$refs.confirmSend.showModal();
        },
    };
}
