export default function dealerDirectory({ search, locationLabel, previewUrl }) {
    return {
        search,
        edited: false,
        composing: false,
        submitting: false,
        previewState: 'idle',
        previewRequest: 0,
        originalCards: null,

        get searchTerms() {
            const normalized = this.search.toLocaleLowerCase('ro').normalize('NFD')
                .replace(/\p{M}/gu, '').replace(/[^a-z0-9]+/g, ' ').trim()
                .replace(/^(?:parcuri|parc) auto /, '').replace(/^judet(?:ul)? /, '');

            return normalized ? normalized.split(' ') : [];
        },

        get hasDraft() {
            return this.edited && (Boolean(locationLabel) || this.search.trim() !== search);
        },

        get isSearching() {
            return this.hasDraft || this.searchTerms.length > 0;
        },

        get resultHeading() {
            return locationLabel && !this.hasDraft ? 'Parcuri auto ' + locationLabel : 'Parcuri auto';
        },

        get waitingForNationalCards() {
            return Boolean(locationLabel) && this.hasDraft && this.previewState !== 'ready';
        },

        get resultCount() {
            return Array.from(this.$refs.dealerCards?.children ?? []).filter(card => this.matches(card)).length;
        },

        get emptySearchMessage() {
            if (this.searchTerms.length && !this.waitingForNationalCards && this.resultCount === 0) {
                return 'Nu am găsit parcuri auto pentru selecția ta.';
            }

            return '';
        },

        matches(card) {
            const terms = this.searchTerms;

            return terms.length ? terms.every(word => card.dataset.search.includes(word)) : card.dataset.onPage === '1';
        },

        editSearch(event) {
            if (event.isComposing) return;

            this.edited = true;
            if (locationLabel && this.previewState === 'idle') {
                this.loadNationalCards();
            }
        },

        async loadNationalCards() {
            const request = ++this.previewRequest;
            this.previewState = 'loading';

            try {
                const response = await fetch(previewUrl);
                if (!response.ok) throw new Error('Unable to load the national dealer grid');

                const cards = await response.text();
                if (request !== this.previewRequest || this.submitting) return;

                this.originalCards = this.$refs.dealerCards.innerHTML;
                this.$refs.dealerCards.innerHTML = cards;
                this.previewState = 'ready';
            } catch {
                if (request === this.previewRequest) this.previewState = 'failed';
            }
        },

        confirmOutsideClick(event) {
            const target = event.target;
            if (event.defaultPrevented || !(target instanceof Element) || this.$refs.dealerSearchForm?.contains(target)) return;
            if (target.closest('a, button, input, select, textarea, label, summary, [role="button"], [contenteditable]')) return;

            this.confirmDraft();
        },

        confirmDraft() {
            if (this.hasDraft && !this.composing && !this.submitting) {
                this.$refs.dealerSearchForm?.requestSubmit();
            }
        },

        beginSubmission(event) {
            if (this.submitting) {
                event.preventDefault();
                return;
            }

            this.submitting = true;
        },

        restorePage(event) {
            if (!event.persisted) return;

            this.previewRequest++;
            this.previewState = 'idle';
            this.search = search;
            this.edited = false;
            this.composing = false;
            this.submitting = false;

            if (this.originalCards !== null) {
                this.$refs.dealerCards.innerHTML = this.originalCards;
                this.originalCards = null;
            }
        },
    };
}
