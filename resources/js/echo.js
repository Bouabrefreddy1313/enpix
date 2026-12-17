/**
 * Laravel Echo (Reverb) — activé uniquement si <meta name="chat-driver" content="reverb">.
 *
 * En mode "polling" (CHAT_DRIVER=polling, hébergement mutualisé), un Echo "nul" est installé :
 * les écouteurs Livewire #[On('echo-private:...')] restent déclarés mais ne font rien,
 * et aucune connexion websocket n'est tentée. Le rafraîchissement se fait alors par wire:poll.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const driver = document.querySelector('meta[name="chat-driver"]')?.content ?? 'reverb';

/** Canal factice : toute méthode (listen, whisper, here…) renvoie le canal lui-même. */
function createNullChannel() {
    const channel = new Proxy(
        {},
        {
            get(_target, prop) {
                if (prop === 'then') return undefined; // ne pas être "thenable"
                return () => channel;
            },
        },
    );
    return channel;
}

function createNullEcho() {
    const channel = createNullChannel();
    return {
        connector: null,
        private: () => channel,
        join: () => channel,
        channel: () => channel,
        encryptedPrivate: () => channel,
        listen: () => channel,
        leave: () => {},
        leaveChannel: () => {},
        socketId: () => undefined,
    };
}

if (driver === 'reverb' && import.meta.env.VITE_REVERB_APP_KEY) {
    window.Pusher = Pusher;

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });
} else {
    window.Echo = createNullEcho();
}

export const realtime = () => window.Echo?.connector != null;
