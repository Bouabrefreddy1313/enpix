/**
 * Point d'entrée PUBLIC (toutes les pages) — volontairement léger.
 *
 *  - realtime.js : Echo/Reverb, chat, notifications → chargé seulement si l'utilisateur est connecté
 *  - admin.js    : envoi de médias, graphiques → chargé seulement pour l'admin
 *
 * Alpine.js est fourni (et démarré) par Livewire : ne pas importer "alpinejs" ici.
 */
import './ui';
