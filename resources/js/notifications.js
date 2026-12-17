/**
 * Notifications de nouveaux messages quand l'utilisateur n'est PAS sur la conversation concernée :
 * son discret (Web Audio, aucun fichier) + toast cliquable.
 *
 *  - mode reverb  : écoute directe de user.{id} (client) ou admin.inbox (admin)
 *  - mode polling : événement "unread-increased" émis par le composant Livewire UnreadCounter
 */
import { realtime } from './echo';

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content ?? null;

/* ---------------------------- Son discret ---------------------------- */

let audioContext = null;

function unlockAudio() {
    try {
        audioContext ??= new (window.AudioContext || window.webkitAudioContext)();
        if (audioContext.state === 'suspended') audioContext.resume();
    } catch (e) {
        audioContext = null;
    }
}

// Les navigateurs n'autorisent le son qu'après une interaction de l'utilisateur
['pointerdown', 'keydown', 'touchstart'].forEach((type) =>
    document.addEventListener(type, unlockAudio, { once: true, passive: true }),
);

export function playDing() {
    if (!audioContext || audioContext.state !== 'running') return;

    const t = audioContext.currentTime;
    const osc = audioContext.createOscillator();
    const gain = audioContext.createGain();

    osc.type = 'sine';
    osc.frequency.setValueAtTime(880, t);
    osc.frequency.exponentialRampToValueAtTime(1320, t + 0.09);
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(0.07, t + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.4);

    osc.connect(gain).connect(audioContext.destination);
    osc.start(t);
    osc.stop(t + 0.45);
}

/* ---------------------------- Notification ---------------------------- */

function isViewing(conversationId) {
    if (document.visibilityState !== 'visible') return false;
    const selector = conversationId ? `[data-chat-conversation="${conversationId}"]` : '[data-chat-conversation]';
    return document.querySelector(selector) !== null;
}

function chatUrl(conversationId) {
    const template = meta('chat-url'); // ex. https://…/messages/{id} ou https://…/admin/messages?c={id}
    if (!template) return null;
    return conversationId ? template.replace('{id}', conversationId) : template.replace(/[/?][^/?]*\{id\}$/, '');
}

/* ------------------- Notifications navigateur (admin) ------------------- */

const canUseBrowserNotifications = () => 'Notification' in window && meta('user-role') === 'admin';

/** Onglet en arrière-plan : notification système (Notification API) pour l'agence. */
function browserNotify({ conversationId, title, message }) {
    if (!canUseBrowserNotifications() || Notification.permission !== 'granted') return false;
    if (document.visibilityState === 'visible') return false; // onglet visible : le toast suffit

    const notification = new Notification(title, {
        body: message,
        icon: '/favicon.ico',
        tag: conversationId ? `conversation-${conversationId}` : 'immo-message',
        renotify: true,
    });

    notification.onclick = () => {
        window.focus();
        const url = chatUrl(conversationId);
        if (url) window.Livewire.navigate(url);
        notification.close();
    };

    return true;
}

/** API utilisée par le bouton "Activer les notifications" de la boîte de réception. */
window.immoNotifications = {
    supported: () => 'Notification' in window && Boolean(meta('user-id')),
    permission: () => ('Notification' in window ? Notification.permission : 'denied'),
    /** Autorisation + abonnement push de l'appareil (notifications même application fermée). */
    async request() {
        if (!('Notification' in window)) return 'denied';
        const result = window.immoPush?.supported() ? await window.immoPush.enable() : await Notification.requestPermission();
        if (result === 'granted') window.toast?.('Notifications activées : vous serez averti des nouveaux messages.');
        else if (result === 'denied') window.toast?.('Notifications bloquées : autorisez-les dans les réglages du navigateur.', 'warning');
        return result === 'unsupported' ? Notification.permission : result;
    },
};

function notify({ conversationId = null, title = 'Nouveau message', message = '' }) {
    if (isViewing(conversationId)) return;

    playDing();
    if (browserNotify({ conversationId, title, message })) return;

    window.toast?.(message || 'Vous avez reçu un nouveau message.', 'info', {
        title,
        url: chatUrl(conversationId),
        duration: 6000,
    });
}

/* ---------------------------- Abonnements ---------------------------- */

let subscribedTo = null;

function subscribe() {
    const userId = meta('user-id');
    if (!userId || !realtime()) return;

    const channel = meta('user-role') === 'admin' ? 'admin.inbox' : `user.${userId}`;
    if (subscribedTo === channel) return; // déjà abonné (wire:navigate garde le JS)

    if (subscribedTo) window.Echo.leaveChannel(`private-${subscribedTo}`);
    subscribedTo = channel;

    window.Echo.private(channel)
        .listen('.message.sent', (e) =>
            notify({
                conversationId: e.conversation_id,
                title: e.property_title ? `${e.sender_name} · ${e.property_title}` : e.sender_name,
                message: e.preview,
            }),
        )
        .listen('.conversation.started', (e) =>
            notify({
                conversationId: e.conversation_id,
                title: 'Nouvelle conversation',
                message: `${e.client_name} s'intéresse à « ${e.property_title} »`,
            }),
        );
}

document.addEventListener('livewire:navigated', subscribe);

// Mode polling : le compteur Livewire signale une hausse des non-lus
window.addEventListener('unread-increased', () => notify({ title: 'Nouveau message' }));
