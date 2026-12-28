import { autosave } from './compose/autosave';
import { recipient } from './compose/recipient';

export default function compose(options) {
    const { letter, messages } = options;
    return {
        ...recipient(options),
        ...autosave(options),
        get toSelf() { return Number(this.recipientId) === letter.authorId; },
        body: letter.body,
        enclosureUrls: letter.enclosures,
        fullscreen: false,
        submitting: false,
        bodyProblem: '',

        init() {
            this.$watch('fullscreen', (value) => {
                document.body.classList.toggle('pp-fullscreen-editor', value);
            });

            this.startAutosave();
            const announce = () => window.dispatchEvent(new CustomEvent('journal-mode', { detail: this.toSelf }));
            this.$watch('recipientId', announce);
            this.$nextTick(announce);

            this.$watch('recipientId', (id) => { if (id) this.recipientProblem = ''; });
            this.$watch('body', (body) => { if (body.trim()) this.bodyProblem = ''; });

            this.$watch('body', () => this.$nextTick(() => this.fitBody()));
            window.addEventListener('resize', () => this.fitBody());
            this.$nextTick(() => this.fitBody());
        },

        // Grows the letter's textarea to fit what's written, so the page scrolls
        // rather than the box. Collapsing it to measure can jump the page, so the
        // scroll position is put back afterwards.
        fitBody() {
            const el = this.$refs.body;
            const scrollY = window.scrollY;
            el.style.height = 'auto';
            el.style.height = `${el.scrollHeight}px`;
            window.scrollTo(0, scrollY);
        },

        submitLetter(intent) {
            this.$refs.intent.value = intent;
            this.$refs.form.requestSubmit();
        },

        requestSend() {
            if (!this.recipientId) this.selectExactMatch();

            this.recipientProblem = '';
            this.bodyProblem = '';

            if (!this.recipientId) {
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
