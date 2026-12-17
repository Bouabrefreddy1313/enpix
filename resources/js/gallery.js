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

/**
 * Lecteur vidéo Plyr, hébergé sur le site (et non sur cdn.plyr.io) : la politique de sécurité (CSP)
 * de la production bloque les scripts externes, ce qui empêchait la lecture des vidéos en ligne.
 * GLightbox utilise window.Plyr s'il existe déjà ; chargé seulement si l'annonce a des vidéos.
 */
const loadPlyr = () =>
    // La feuille de style est importée ici : GLightbox ne l'injecte PAS quand window.Plyr existe déjà
    Promise.all([import('plyr'), import('plyr/dist/plyr.css'), import('../../node_modules/plyr/dist/plyr.svg?url')]).then(([module, , svg]) => {
        window.Plyr = module.default;

        return { iconUrl: svg.default };
    });

/** Lecteur simple et lisible sur mobile : lecture, progression, son, plein écran — libellés en français. */
const plyrConfig = (iconUrl) => ({
    iconUrl,
    controls: ['play-large', 'play', 'progress', 'current-time', 'mute', 'fullscreen'],
    settings: [],
    clickToPlay: true,
    hideControls: true,
    resetOnEnd: true,
    ratio: null,
    fullscreen: { enabled: true, fallback: true, iosNative: true },
    i18n: {
        play: 'Lecture',
        pause: 'Pause',
        played: 'Lu',
        buffered: 'Chargé',
        currentTime: 'Temps écoulé',
        duration: 'Durée',
        volume: 'Volume',
        mute: 'Couper le son',
        unmute: 'Activer le son',
        enterFullscreen: 'Plein écran',
        exitFullscreen: 'Quitter le plein écran',
        seek: 'Avancer',
        seekLabel: '{currentTime} sur {duration}',
    },
});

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
                const hasVideo = items.some((item) => item.type === 'video');
                const [GLightbox, plyr] = await Promise.all([loadGLightbox(), hasVideo ? loadPlyr() : null]);

                lightbox = GLightbox({
                    ...(plyr && {
                        plyr: {
                            css: '', // déjà chargée par loadPlyr()
                            js: '', // window.Plyr est déjà défini : rien à télécharger
                            // Icônes du lecteur servies par le site (pas de requête vers cdn.plyr.io)
                            config: plyrConfig(plyr.iconUrl),
                        },
                    }),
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
 * Bouton "retour" : revient à la page précédente si elle fait partie du site, sinon (lien ouvert depuis
 * WhatsApp, une notification, l'écran d'accueil…) va vers la liste des annonces.
 *
 * Filet de sécurité : si history.back() n'a aucun effet (navigateur intégré de WhatsApp / Facebook,
 * application installée sans historique…), on va quand même vers la page de repli.
 */

// Navigations wire:navigate effectuées DANS cette page (l'événement est aussi émis au chargement initial)
let spaNavigations = 0;
document.addEventListener('livewire:navigated', () => {
    spaNavigations++;
});

const navigateTo = (url) => (window.Livewire?.navigate ? window.Livewire.navigate(url) : window.location.assign(url));

export function goBack(fallbackUrl) {
    let sameOriginReferrer = false;
    try {
        sameOriginReferrer = Boolean(document.referrer) && new URL(document.referrer).origin === window.location.origin;
    } catch (e) {
        sameOriginReferrer = false;
    }

    const previousIsInternal = spaNavigations > 1 || sameOriginReferrer;

    if (window.history.length <= 1 || !previousIsInternal) {
        navigateTo(fallbackUrl);
        return;
    }

    const before = window.location.href;
    let moved = false;
    const markMoved = () => {
        moved = true;
    };

    window.addEventListener('popstate', markMoved, { once: true });
    window.addEventListener('pagehide', markMoved, { once: true });
    window.history.back();

    setTimeout(() => {
        window.removeEventListener('popstate', markMoved);
        window.removeEventListener('pagehide', markMoved);
        if (!moved && window.location.href === before) navigateTo(fallbackUrl);
    }, 700);
}
