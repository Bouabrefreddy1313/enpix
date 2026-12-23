/**
 * Fil vidéo « Découvrir » (Alpine.data('discover')) : défilement vertical (scroll-snap), lecture de la vidéo
 * visible uniquement (IntersectionObserver), son coupé par défaut, pause au toucher, préchargement de la
 * vidéo suivante uniquement.
 */
export default function discover() {
    return {
        muted: true,
        current: -1,
        paused: false,
        observer: null,

        init() {
            this.observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) this.activate(Number(entry.target.dataset.index));
                });
            }, { root: this.$refs.feed, threshold: 0.6 });

            document.addEventListener('visibilitychange', () => document.hidden && this.videos().forEach((v) => v.pause()));
            this.$el.addEventListener('discover-reset', () => this.$refs.feed?.scrollTo({ top: 0 }));
        },

        destroy() {
            this.observer?.disconnect();
            this.videos().forEach((v) => v.pause());
        },

        observe(el) {
            this.observer?.observe(el);
        },

        videos() {
            return [...this.$root.querySelectorAll('video[data-index]')];
        },

        video(i) {
            return this.$root.querySelector(`video[data-index="${i}"]`);
        },

        activate(i) {
            if (i === this.current) return;
            this.current = i;
            this.paused = false;

            this.videos().forEach((v) => {
                if (Number(v.dataset.index) === i) {
                    v.muted = this.muted;
                    v.play().catch(() => (this.paused = true));
                } else {
                    v.pause();
                }
            });

            // Préchargement de la vidéo suivante seulement
            const next = this.video(i + 1);
            if (next && next.preload !== 'auto') {
                next.preload = 'auto';
                next.load();
            }

            // Fin de liste proche : chargement de la suite
            if (i >= this.videos().length - 2) this.$wire.loadMore();
        },

        toggle(i) {
            const v = this.video(i);
            if (!v) return;
            if (v.paused) {
                v.muted = this.muted;
                v.play().catch(() => {});
                this.paused = false;
            } else {
                v.pause();
                this.paused = true;
            }
        },

        toggleMute() {
            this.muted = !this.muted;
            this.videos().forEach((v) => (v.muted = this.muted));
        },

        async share(data) {
            const shared = await window.shareListing(data);
            if (!shared) window.open(`https://wa.me/?text=${encodeURIComponent(`${data.text} ${data.url}`)}`, '_blank', 'noopener');
        },
    };
}
