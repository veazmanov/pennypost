// A letter can stay open across noon. Refresh only when the cutoff passes.
export function deliveryPreview(initial, days) {
    return {
        arrivesAt: new Date(initial),
        init() { this.refresh(); },
        destroy() { clearTimeout(this.timer); },
        refresh() {
            clearTimeout(this.timer);
            const earliest = Date.now() + 24 * 60 * 60 * 1000;
            const next = new Date(this.arrivesAt);
            while (next.getTime() < earliest || !days.includes(next.getUTCDay())) {
                next.setUTCDate(next.getUTCDate() + 1);
            }
            this.arrivesAt = next;
            this.timer = setTimeout(() => this.refresh(), next.getTime() - earliest + 1);
        },
    };
}
