/**
 * Galerie d'une annonce — Alpine.data('gallery', items).
 *
 *  - carrousel mobile (scroll-snap) avec compteur "3/12"
 *  - lightbox plein écran GLightbox mélangeant photos ET vidéos
 *
 * items : [{ type: 'image'|'video', src, thumb, poster, alt }]
 */
// GLightbox est chargé à la demande (premier clic) pour ne pas alourdir les autres pages
const loadGLightbox = () =>
    Promise.all([import('glightbox'), import('glightbox/dist/css/glightbox.min.css')]).then(([module]) => module.default);

export default function gallery(items = []) {
    let lightbox = null;

    const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    return {
        index: 0,
        total: items.length,

        onScroll() {
            const track = this.$refs.track;
            if (track) this.index = Math.round(track.scrollLeft / track.clientWidth);
        },

        async open(at = 0) {
            if (!items.length) return;

            if (!lightbox) {
                const GLightbox = await loadGLightbox();
                lightbox = GLightbox({
                    elements: items.map((item) =>
                        item.type === 'video'
                            ? { href: item.src, type: 'video', source: 'local', width: '960px' }
                            : { href: item.src, type: 'image', alt: item.alt },
                    ),
                    touchNavigation: true,
                    keyboardNavigation: true,
                    loop: items.length > 1,
                    autoplayVideos: true,
                    openEffect: reduced() ? 'none' : 'zoom',
                    closeEffect: reduced() ? 'none' : 'fade',
                    slideEffect: reduced() ? 'none' : 'slide',
                });
            }

            lightbox.openAt(at);
        },

        destroy() {
            lightbox?.destroy();
            lightbox = null;
        },
    };
}

/**
 * Bouton "retour" : revient en arrière si l'utilisateur a navigué dans le site,
 * sinon (lien ouvert depuis WhatsApp…) va vers la liste des annonces.
 */
export function goBack(fallbackUrl) {
    const internalNavs = Number(sessionStorage.getItem('immo:navs') || 0);
    const sameOriginReferrer = document.referrer && new URL(document.referrer).origin === window.location.origin;

    if (window.history.length > 1 && (internalNavs > 1 || sameOriginReferrer)) {
        window.history.back();
    } else {
        window.Livewire.navigate(fallbackUrl);
    }
}

document.addEventListener('livewire:navigated', () => {
    sessionStorage.setItem('immo:navs', String(Number(sessionStorage.getItem('immo:navs') || 0) + 1));
});
