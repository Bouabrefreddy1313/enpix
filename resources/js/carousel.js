/**
 * Carrousel Swiper — Alpine.data('carousel').
 *
 * <div x-data="carousel" wire:ignore>
 *     <div x-ref="swiper" class="swiper"><div class="swiper-wrapper">…slides…</div></div>
 *     <button x-ref="prev">‹</button> <button x-ref="next">›</button> <div x-ref="pagination"></div>
 * </div>
 *
 * Détruit proprement à la navigation (wire:navigate) via destroy().
 *
 * Liens wire:navigate dans les slides : Swiper annule "pointerdown" (pour le glissement), ce qui supprime
 * "mousedown" ; or Livewire démarre la navigation sur mousedown et se contente d'annuler le clic.
 * Sans correctif, les cartes du carrousel n'étaient donc pas cliquables. Ici, un vrai clic (pas un
 * glissement) lance la navigation nous-mêmes.
 */

/** Le lien utilise-t-il wire:navigate (ou wire:navigate.hover) ? */
const isLivewireLink = (link) => link.getAttributeNames().some((name) => name.startsWith('wire:navigate'));
// Swiper est chargé à la demande : seules les pages avec un carrousel le téléchargent
const loadSwiper = () =>
    Promise.all([
        import('swiper'),
        import('swiper/modules'),
        import('swiper/css'),
        import('swiper/css/pagination'),
    ]).then(([core, modules]) => ({ Swiper: core.default, ...modules }));

export default function carousel(options = {}) {
    return {
        swiper: null,
        onClick: null,

        async init() {
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const { Swiper, Navigation, Pagination, Keyboard, A11y } = await loadSwiper();

            if (!this.$refs.swiper?.isConnected) return; // page quittée pendant le chargement

            this.swiper = new Swiper(this.$refs.swiper, {
                modules: [Navigation, Pagination, Keyboard, A11y],
                slidesPerView: 1.12,
                spaceBetween: 14,
                speed: reduced ? 0 : 400,
                grabCursor: true,
                watchOverflow: true,
                keyboard: { enabled: true, onlyInViewport: true },
                navigation: this.$refs.next ? { nextEl: this.$refs.next, prevEl: this.$refs.prev, disabledClass: 'opacity-40 pointer-events-none' } : false,
                pagination: this.$refs.pagination ? { el: this.$refs.pagination, clickable: true, dynamicBullets: true } : false,
                a11y: {
                    prevSlideMessage: 'Annonce précédente',
                    nextSlideMessage: 'Annonce suivante',
                    paginationBulletMessage: 'Aller à l\'annonce {{index}}',
                },
                breakpoints: {
                    640: { slidesPerView: 2.15, spaceBetween: 16 },
                    1024: { slidesPerView: 3, spaceBetween: 24 },
                },
                ...options,
            });

            this.onClick = (event) => {
                const link = event.target.closest('a[href]');

                // Glissement en cours (allowClick = false) : Swiper bloque déjà le clic
                if (!link || !isLivewireLink(link) || !this.swiper?.allowClick || event.button > 0) return;

                event.preventDefault();

                // Ctrl / Cmd / Maj + clic : nouvel onglet, comme un lien classique
                if (event.metaKey || event.ctrlKey || event.shiftKey) {
                    window.open(link.href, '_blank', 'noopener');
                } else if (window.Livewire?.navigate) {
                    window.Livewire.navigate(link.href);
                } else {
                    window.location.assign(link.href);
                }
            };

            this.$refs.swiper.addEventListener('click', this.onClick);
        },

        destroy() {
            if (this.onClick) this.$refs.swiper?.removeEventListener('click', this.onClick);
            this.swiper?.destroy(true, true);
            this.swiper = null;
        },
    };
}
