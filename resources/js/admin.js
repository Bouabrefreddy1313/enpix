/**
 * Point d'entrée ADMIN : envoi de photos/vidéos des annonces (uploader.js) et graphiques du tableau de bord
 * (Chart.js est lui-même chargé à la demande). Jamais chargé pour les visiteurs ni les clients.
 */
import './uploader';
import chart from './charts';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('chart', chart);
});
