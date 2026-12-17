/// <reference lib="webworker" />
/**
 * Service worker EnPix (Workbox, stratégie injectManifest de vite-plugin-pwa).
 *
 *  - Pages              : NetworkFirst (3 s) → page /offline si pas de réseau ni de copie
 *  - CSS / JS / polices : CacheFirst (fichiers versionnés par Vite, précachés)
 *  - Photos d'annonces  : StaleWhileRevalidate, 100 entrées, 30 jours
 *  - Vidéos             : jamais mises en cache
 *  - Jamais en cache    : /admin, /messages, /livewire, /broadcasting (+ connexion, réglages)
 *  - Notifications push : affichage + ouverture de la bonne page au clic
 */
import { CacheableResponsePlugin } from 'workbox-cacheable-response';
import { clientsClaim } from 'workbox-core';
import { ExpirationPlugin } from 'workbox-expiration';
import { cleanupOutdatedCaches, matchPrecache, precacheAndRoute } from 'workbox-precaching';
import { registerRoute, setCatchHandler } from 'workbox-routing';
import { CacheFirst, NetworkFirst, NetworkOnly, StaleWhileRevalidate } from 'workbox-strategies';

const OFFLINE_URL = '/offline';

/** Chemins qui ne doivent JAMAIS passer par un cache (données privées ou temps réel). */
const NEVER_CACHE = [
    /^\/admin(\/|$)/,
    /^\/messages(\/|$)/,
    /^\/livewire/,
    /^\/broadcasting/,
    /^\/(login|logout|register|forgot-password|reset-password|verify-email|confirm-password)(\/|$)/,
    /^\/settings(\/|$)/,
    /^\/push(\/|$)/,
];

const isPrivate = (url) => NEVER_CACHE.some((pattern) => pattern.test(url.pathname));
const isVideo = (url) => /\.(mp4|mov|m4v|webm)$/i.test(url.pathname) || url.pathname.startsWith('/videos/');

/* ------------------------------ Précache ------------------------------ */

// Fichiers du build Vite (JS/CSS versionnés), icônes et page hors-ligne
precacheAndRoute(self.__WB_MANIFEST);
cleanupOutdatedCaches();

// La mise à jour n'est appliquée que lorsque l'utilisateur clique sur "Mettre à jour"
// Mise à jour automatique : la nouvelle version s'active tout de suite (la page est rechargée par pwa.js)
self.addEventListener('install', () => self.skipWaiting());

// Nouvelle version : les pages gardées en cache (qui référencent les anciens JS/CSS) sont effacées
self.addEventListener('activate', (event) => {
    event.waitUntil(caches.delete('immo-pages'));
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') self.skipWaiting();
});
clientsClaim();

/* ------------------------------ Routage ------------------------------ */

// 1. Requêtes privées / temps réel / vidéos : réseau uniquement, rien n'est stocké
registerRoute(({ url, sameOrigin }) => sameOrigin && (isPrivate(url) || isVideo(url)), new NetworkOnly());

// 2. Pages (navigations classiques ET navigations wire:navigate de Livewire)
registerRoute(
    ({ request, url, sameOrigin }) =>
        sameOrigin &&
        request.method === 'GET' &&
        (request.mode === 'navigate' || request.headers.has('X-Livewire-Navigate')) &&
        !isPrivate(url),
    // Réseau d'abord, SANS délai maximal : la copie en cache ne sert que hors connexion
    // (avec un délai de 3 s, un serveur un peu lent faisait afficher une ancienne version des pages)
    new NetworkFirst({
        cacheName: 'immo-pages',
        plugins: [
            new CacheableResponsePlugin({ statuses: [200] }),
            new ExpirationPlugin({ maxEntries: 50, maxAgeSeconds: 7 * 24 * 60 * 60 }),
        ],
    }),
);

// 3. CSS / JS / polices du site
registerRoute(
    ({ request, url, sameOrigin }) =>
        sameOrigin && (url.pathname.startsWith('/build/') || ['style', 'script', 'font'].includes(request.destination)),
    new CacheFirst({
        cacheName: 'immo-assets',
        plugins: [
            new CacheableResponsePlugin({ statuses: [0, 200] }),
            new ExpirationPlugin({ maxEntries: 120, maxAgeSeconds: 365 * 24 * 60 * 60 }),
        ],
    }),
);

// 4. Photos des annonces (medialibrary, disque public) et icônes
registerRoute(
    ({ request, url, sameOrigin }) =>
        sameOrigin &&
        request.destination === 'image' &&
        (url.pathname.startsWith('/storage/') || url.pathname.startsWith('/icons/')),
    new StaleWhileRevalidate({
        cacheName: 'immo-images',
        plugins: [
            new CacheableResponsePlugin({ statuses: [0, 200] }),
            new ExpirationPlugin({ maxEntries: 100, maxAgeSeconds: 30 * 24 * 60 * 60, purgeOnQuotaError: true }),
        ],
    }),
);

// Hors-ligne : page personnalisée pour les navigations, rien pour le reste
setCatchHandler(async ({ request }) => {
    if (request.mode === 'navigate' || request.headers.has('X-Livewire-Navigate')) {
        return (await matchPrecache(OFFLINE_URL)) ?? Response.error();
    }
    return Response.error();
});

/* --------------------------- Notifications push --------------------------- */

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data?.json() ?? {};
    } catch (e) {
        data = { title: 'EnPix', body: event.data?.text() ?? '' };
    }

    const url = data.data?.url ?? data.url ?? '/';

    event.waitUntil(
        (async () => {
            // Si la page concernée est déjà ouverte et visible, l'application affiche son propre toast
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            const viewing = windows.some((w) => w.visibilityState === 'visible' && w.focused && new URL(w.url).pathname === new URL(url, self.location.origin).pathname);
            if (viewing) return;

            await self.registration.showNotification(data.title ?? 'EnPix', {
                body: data.body ?? '',
                icon: data.icon ?? '/icons/icon-192.png',
                badge: data.badge ?? '/icons/badge-96.png',
                image: data.image,
                tag: data.tag,
                renotify: Boolean(data.tag),
                data: { url },
                actions: data.actions ?? [],
                lang: 'fr',
            });
        })(),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url ?? '/', self.location.origin).href;

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            // Réutilise un onglet déjà ouvert sur le site
            const existing = windows.find((w) => new URL(w.url).origin === self.location.origin);
            if (existing) {
                await existing.focus();
                return existing.navigate(target);
            }
            return self.clients.openWindow(target);
        })(),
    );
});
