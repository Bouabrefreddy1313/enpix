/**
 * EnPix — interactions UI légères (Alpine fourni par Livewire).
 *  - x-reveal       : apparition fondu + montée au scroll (IntersectionObserver)
 *  - $store.toasts  : notifications toast (window event "toast" ou window.toast())
 * Les transitions de page sont gérées en CSS (animate-page-in sur <main>)
 * et la barre de progression par Livewire (config/livewire.php).
 */

// Uniquement le code utile à TOUTES les pages publiques. Swiper, GLightbox et Chart.js sont chargés
// à la demande (import dynamique) ; le chat/Echo et l'admin ont leurs propres points d'entrée
// (realtime.js pour les utilisateurs connectés, admin.js pour l'admin).
import carousel from './carousel';
import tabbar from './tabbar';
import gallery, { goBack } from './gallery';
import { installPrompt, updatePrompt } from './pwa';
import discover from './discover';
import { shareListing } from './share';
import { registerRecent } from './recent';

const prefersReducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function registerReveal(Alpine) {
    // Usage : <div x-reveal> ou <div x-reveal="120"> (délai en ms pour un effet cascade)
    Alpine.directive('reveal', (el, { expression }, { evaluate, cleanup }) => {
        const reveal = () => el.classList.add('is-revealed');

        if (prefersReducedMotion() || !('IntersectionObserver' in window)) {
            reveal();
            return;
        }

        const delay = expression ? Number(evaluate(expression)) || 0 : 0;
        if (delay > 0) {
            el.style.transitionDelay = `${delay}ms`;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        reveal();
                        observer.unobserve(entry.target);
                    }
                });
            },
            { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
        );

        observer.observe(el);
        cleanup(() => observer.disconnect());
    });
}

function registerToasts(Alpine) {
    let nextId = 1;

    Alpine.store('toasts', {
        items: [],

        push(payload) {
            const data = typeof payload === 'string' ? { message: payload } : (payload ?? {});
            if (!data.message) return;

            const toast = {
                id: nextId++,
                message: String(data.message),
                title: data.title ?? null,
                url: typeof data.url === 'string' && data.url.startsWith(window.location.origin) ? data.url : null,
                type: ['success', 'error', 'warning', 'info'].includes(data.type) ? data.type : 'success',
                visible: true,
            };

            this.items.push(toast);
            // On garde au maximum 3 toasts à l'écran
            if (this.items.length > 3) this.items.shift();

            setTimeout(() => this.dismiss(toast.id), Number(data.duration) || 4000);
        },

        dismiss(id) {
            const toast = this.items.find((t) => t.id === id);
            if (!toast) return;
            toast.visible = false;
            setTimeout(() => {
                this.items = this.items.filter((t) => t.id !== id);
            }, 200);
        },
    });

    // Depuis Livewire : $this->dispatch('toast', message: 'Annonce publiée', type: 'success');
    window.addEventListener('toast', (event) => {
        const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
        Alpine.store('toasts').push(detail);
    });

    // Depuis JS : window.toast('Message', 'error')
    window.toast = (message, type = 'success', options = {}) =>
        Alpine.store('toasts').push({ message, type, ...options });
}

function register(Alpine) {
    registerReveal(Alpine);
    registerToasts(Alpine);
    registerRecent(Alpine);
    Alpine.data('discover', discover);
    window.shareListing = shareListing;
    Alpine.data('carousel', carousel);
    Alpine.data('tabbar', tabbar);
    Alpine.data('gallery', gallery);
    Alpine.data('installPrompt', installPrompt);
    Alpine.data('updatePrompt', updatePrompt);
    window.immoBack = goBack;
}

/**
 * En-tête et barre d'onglets sont conservés entre les pages (@persist) : leur onglet actif est
 * recalculé ici à chaque navigation (data-nav-match = expression régulière sur le chemin).
 */
function syncNavigation() {
    const path = window.location.pathname;
    document.querySelectorAll('[data-nav-match]').forEach((link) => {
        const active = new RegExp(link.dataset.navMatch).test(path);
        link.dataset.active = String(active);
        active ? link.setAttribute('aria-current', 'page') : link.removeAttribute('aria-current');
    });
}
document.addEventListener('livewire:navigated', syncNavigation);

// Application installée (PWA) : signalé au serveur pour les statistiques (cookie de session, non chiffré)
if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true) {
    document.cookie = 'immo_pwa=1; path=/; SameSite=Lax';
}

// Alpine est démarré par Livewire : on s'enregistre avant son initialisation.
document.addEventListener('alpine:init', () => register(window.Alpine));
