/**
 * Point d'entrée des utilisateurs CONNECTÉS : messagerie temps réel (Echo/Reverb), écran de chat,
 * notifications (son, toast, notification système). Jamais chargé pour un simple visiteur.
 */
import './echo';
import './notifications';
import chat from './chat';

document.addEventListener('alpine:init', () => window.Alpine.data('chat', chat));
