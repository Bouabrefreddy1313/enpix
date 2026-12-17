/**
 * Point d'entrée « envoi de photos et vidéos des annonces » (Alpine.data('mediaUploader')).
 * Chargé pour l'admin (via admin.js) ET pour les vendeurs (éditeur de l'espace vendeur).
 * Jamais chargé pour les visiteurs ni les clients.
 */
import mediaUploader from './media-uploader';

const register = () => window.Alpine.data('mediaUploader', mediaUploader);

// Alpine déjà démarré (script ajouté après coup) : enregistrement immédiat ; sinon au démarrage
if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
