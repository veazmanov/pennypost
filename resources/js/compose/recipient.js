export function recipient({ letter, urls }) {
    return {
        query: letter.recipientName,
        // One of these is set, never both.
        recipientId: letter.recipientId,
        circularId: letter.circularId,
        results: [],
        active: -1,
        searchVersion: 0,
        searchStatus: '',
        username: letter.username,
        open: false,
        recipientProblem: '',

        clearBlockedRecipient() {
            if (Number(this.recipientId) === letter.blockedSelfId) {
                this.recipientId = '';
                this.query = '';
                this.recipientProblem = 'Enable your private journal in Preferences to write to yourself.';
            }
        },

        hasRecipient() { return Boolean(this.recipientId || this.circularId); },

        // Names aren't unique, so this says which person, or that it's a group.
        recipientDetail() {
            if (this.circularId) return '(circular)';
            return this.username ? '@' + this.username : '';
        },

        dismissSearch() {
            this.searchVersion++;
            this.open = false;
            this.active = -1;
            this.searchStatus = '';
        },

        async search() {
            this.dismissSearch();
            const version = this.searchVersion;
            this.results = [];
            this.recipientId = this.circularId = '';
            this.username = null;
            this.recipientProblem = '';
            const query = this.query.trim();
            if (!query) return;
            this.searchStatus = 'Searching…';
            try {
                const url = new URL(urls.search);
                url.searchParams.set('q', query);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (version !== this.searchVersion) return;
                this.results = data;
                this.open = data.length > 0;
                this.searchStatus = this.open ? '' : 'No matches. Check the spelling or try a shorter name.';
                this.selectExactMatch();
            } catch {
                if (version === this.searchVersion) this.searchStatus = 'Search failed. Check your connection and try again.';
            }
        },

        moveOption(step) {
            if (!this.results.length) return;
            this.open = true;
            const size = this.results.length;
            this.active = this.active < 0 ? (step > 0 ? 0 : size - 1) : (this.active + step + size) % size;
            this.$nextTick(() => document.getElementById('recipient-' + this.active)?.scrollIntoView({ block: 'nearest' }));
        },

        selectExactMatch() {
            const typed = this.query.trim().toLowerCase();
            const exact = this.results.filter((user) => user.name.trim().toLowerCase() === typed);
            if (exact.length === 1 && !this.hasRecipient()) this.address(exact[0]);
        },

        address({ id, username, circular }) {
            this.username = username ?? null;
            this.recipientId = circular ? '' : id;
            this.circularId = circular ? id : '';
        },

        select(user) {
            this.dismissSearch();
            this.address(user);
            this.query = user.name;
            this.open = false;
            this.results = [];
        },

    };
}
