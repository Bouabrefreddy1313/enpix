/**
 * Point d'entrée ADMIN : envoi de photos/vidéos des annonces et graphiques du tableau de bord
 * (Chart.js est lui-même chargé à la demande). Jamais chargé pour les visiteurs ni les clients.
 */
import chart from './charts';
import mediaUploader from './media-uploader';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('mediaUploader', mediaUploader);
    window.Alpine.data('chart', chart);
});
