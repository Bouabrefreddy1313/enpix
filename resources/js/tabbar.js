/**
 * Barre d'onglets mobile animée — Alpine.data('tabbar').
 *
 * Un SEUL indicateur (cercle bleu + encoche) glisse d'un onglet à l'autre via transform: translateX,
 * avec un easing élastique (voir .tabbar-indicator dans theme.css). L'icône active monte dans le cercle
 * avec un léger délai et un petit effet de scale ; l'ancienne redescend dans la barre.
 *
 * Responsive sans mesure JS : l'indicateur fait 1/N de la largeur et se décale de N × 100 % de sa propre
 * largeur (de 320 à 480 px et au-delà). Uniquement transform / opacity : animations à 60 fps.
 *
 * <nav x-data="tabbar" style="--tab-count: 5"> … <li data-tab-match="^/messages"> … </li> … </nav>
 * La barre est conservée entre les pages (@persist) : l'onglet actif est recalculé à chaque navigation.
 */
export default function tabbar() {
    return {
        /** Index de l'onglet actif (-1 : aucun onglet ne correspond à la page). */
        active: -1,

        init() {
            this.sync();
        },

        /** Onglet correspondant à l'adresse actuelle (expressions régulières data-tab-match). */
        sync() {
            const path = window.location.pathname;
            const tabs = [...this.$el.querySelectorAll('[data-tab-match]')];

            this.active = tabs.findIndex((tab) => new RegExp(tab.dataset.tabMatch).test(path));
        },

        /**
         * Au tap : retour haptique léger et déplacement immédiat de l'indicateur (sans attendre la réponse
         * du serveur). Un onglet "protégé" (invité → modal de connexion) ne déplace pas l'indicateur.
         */
        select(index, event) {
            const link = event.currentTarget.querySelector('a');

            if (link?.hasAttribute('data-gated') && !window.EnPixAuth) return;

            if (index !== this.active) {
                navigator.vibrate?.(8);
                this.active = index;
            }
        },

        /** Décalage de l'indicateur : index × 100 % de sa largeur. */
        indicatorStyle() {
            return `transform: translate3d(${Math.max(this.active, 0) * 100}%, 0, 0)`;
        },
    };
}
