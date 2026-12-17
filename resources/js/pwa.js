/**
 * PWA côté navigateur :
 *  - enregistrement du service worker + "Nouvelle version disponible"
 *  - bannière d'installation dès la 1re visite (fermeture mémorisée 7 jours ; fiche explicative sur iOS)
 *  - abonnement aux notifications push (Web Push / VAPID)
 */
import { registerSW } from 'virtual:pwa-register';

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content ?? null;

/* ============================ Service worker ============================ */

let updateServiceWorker = async () => window.location.reload();

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    updateServiceWorker = registerSW({
        immediate: true,
        onNeedRefresh() {
            window.dispatchEvent(new CustomEvent('pwa-update-available'));
        },
        onOfflineReady() {
            window.toast?.("L'application est prête : les pages consultées restent disponibles hors ligne.", 'success');
        },
        onRegisteredSW(_url, registration) {
            if (!registration) return;
            // Vérifie les mises à jour toutes les heures (application laissée ouverte)…
            setInterval(() => registration.update(), 60 * 60 * 1000);
            // … et à chaque retour au premier plan (application installée rouverte depuis l'écran d'accueil)
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') registration.update().catch(() => {});
            });
        },
    });
}

/* ============================ Installation ============================ */

const DISMISS_KEY = 'immo:install-dismissed-at';
const DISMISS_DAYS = 7;

/** Délai avant l'apparition de la bannière (laisse la page s'afficher). */
const SHOW_DELAY = 3000;

let deferredPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault(); // on affiche NOTRE bannière au bon moment
    deferredPrompt = event;
    window.dispatchEvent(new CustomEvent('pwa-installable'));
});

window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    window.dispatchEvent(new CustomEvent('pwa-installed'));
    window.toast?.('EnPix est installée sur votre écran d\'accueil 🎉');
});

const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isIosSafari = () => isIos() && /safari/i.test(navigator.userAgent) && !/crios|fxios|edgios|opios/i.test(navigator.userAgent);

function eligible() {
    if (isStandalone()) return false;

    const dismissedAt = Number(localStorage.getItem(DISMISS_KEY) || 0);
    return Date.now() - dismissedAt > DISMISS_DAYS * 24 * 60 * 60 * 1000;
}

/** Alpine.data('installPrompt') — bannière "Installer l'application". */
export function installPrompt() {
    return {
        visible: false,
        ios: false,
        iosSheet: false,

        init() {
            if (!eligible()) return;

            if (isIosSafari()) {
                this.ios = true;
                setTimeout(() => (this.visible = true), SHOW_DELAY);
                return;
            }

            const show = () => eligible() && deferredPrompt && setTimeout(() => (this.visible = eligible() && !!deferredPrompt), SHOW_DELAY);
            show();
            window.addEventListener('pwa-installable', show);
            window.addEventListener('pwa-installed', () => (this.visible = false));
        },

        async install() {
            if (this.ios) {
                this.iosSheet = true;
                return;
            }
            if (!deferredPrompt) return;

            deferredPrompt.prompt();
            const { outcome } = await deferredPrompt.userChoice;
            deferredPrompt = null;
            this.visible = false;
            if (outcome === 'dismissed') this.dismiss();
        },

        dismiss() {
            localStorage.setItem(DISMISS_KEY, String(Date.now()));
            this.visible = false;
            this.iosSheet = false;
        },
    };
}

/** Alpine.data('updatePrompt') — toast "Nouvelle version disponible". */
export function updatePrompt() {
    return {
        visible: false,
        updating: false,

        init() {
            window.addEventListener('pwa-update-available', () => (this.visible = true));
        },

        async update() {
            this.updating = true;
            await updateServiceWorker(true); // active le nouveau SW puis recharge la page
        },
    };
}

/* ============================ Notifications push ============================ */

function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

async function sendSubscription(subscription, method = 'POST') {
    await fetch('/push/subscriptions', {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': meta('csrf-token') ?? '',
        },
        body: JSON.stringify(subscription.toJSON ? subscription.toJSON() : subscription),
    });
}

export const push = {
    supported() {
        return this.reason() === 'ok';
    },

    /**
     * Pourquoi le push est (in)disponible sur cet appareil :
     *  ok | not-logged | in-app (navigateur intégré WhatsApp / Facebook…) | ios-install (iPhone : ajouter à l'écran d'accueil)
     *  | ios-update (iOS < 16.4) | no-push (navigateur sans Web Push) | no-vapid (clé VAPID absente sur le serveur)
     */
    reason() {
        if (!meta('user-id')) return 'not-logged';
        if (/FBAN|FBAV|Instagram|WhatsApp|Line\/|Snapchat|TikTok/i.test(navigator.userAgent)) return 'in-app';

        const hasPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

        if (!hasPush && isIos()) return isStandalone() ? 'ios-update' : 'ios-install';
        if (!hasPush) return 'no-push';
        if (!meta('vapid-public-key')) return 'no-vapid';

        return 'ok';
    },

    /** Demande l'autorisation puis abonne l'appareil (à appeler depuis un clic). */
    async enable() {
        if (!this.supported()) return 'unsupported';

        const permission = await Notification.requestPermission();
        if (permission !== 'granted') return permission;

        const registration = await navigator.serviceWorker.ready;
        const subscription =
            (await registration.pushManager.getSubscription()) ??
            (await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(meta('vapid-public-key')),
            }));

        await sendSubscription(subscription);
        return 'granted';
    },

    async disable() {
        const registration = await navigator.serviceWorker?.ready;
        const subscription = await registration?.pushManager.getSubscription();
        if (subscription) {
            await sendSubscription({ endpoint: subscription.endpoint }, 'DELETE');
            await subscription.unsubscribe();
        }
    },

    /** Si l'autorisation est déjà donnée, (ré)enregistre l'abonnement côté serveur une fois par session. */
    async sync() {
        if (!this.supported() || Notification.permission !== 'granted' || sessionStorage.getItem('immo:push-synced')) return;
        try {
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription();
            if (subscription) await sendSubscription(subscription);
            sessionStorage.setItem('immo:push-synced', '1');
        } catch (e) {
            /* silencieux : sera retenté à la prochaine session */
        }
    },
};

window.immoPush = push;
document.addEventListener('livewire:navigated', () => push.sync(), { once: true });
