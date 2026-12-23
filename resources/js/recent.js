/**
 * « Vus récemment » côté navigateur ($store.recent) : 20 derniers identifiants d'annonces en localStorage
 * (invités ; pour un compte connecté, l'historique est aussi enregistré en base et fusionné).
 */
const KEY = 'enpix-recent';
const LIMIT = 20;

export function registerRecent(Alpine) {
    Alpine.store('recent', {
        ids() {
            try { return (JSON.parse(localStorage.getItem(KEY)) || []).filter(Number.isInteger).slice(0, LIMIT); } catch (e) { return []; }
        },
        push(id) {
            id = Number(id);
            if (!Number.isInteger(id)) return;
            const ids = [id, ...this.ids().filter((x) => x !== id)].slice(0, LIMIT);
            try { localStorage.setItem(KEY, JSON.stringify(ids)); } catch (e) {}
        },
    });
}
