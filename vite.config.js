import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';
import { resolve, join } from 'node:path';
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { brotliCompressSync, constants, gzipSync } from 'node:zlib';

/**
 * Pré-compression des fichiers du build (.gz et .br à côté de l'original).
 * Nginx les sert directement avec "gzip_static on;" / "brotli_static on;" : aucun coût CPU par requête.
 */
/**
 * Précache "shell" uniquement : le CSS/JS de l'entrée publique (resources/js/app.js) et ses imports
 * STATIQUES, lus dans le manifest Vite. Les chunks chargés à la demande (Swiper, GLightbox, Chart.js),
 * le temps réel et l'admin ne sont PAS précachés : ils sont mis en cache au runtime s'ils sont utilisés.
 */
function shellOnly(entries) {
    const manifestPath = resolve(__dirname, 'public/build/manifest.json');
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const keep = new Set();

    const visit = (key) => {
        const chunk = manifest[key];
        if (!chunk || keep.has('build/' + chunk.file)) return;
        keep.add('build/' + chunk.file);
        (chunk.css ?? []).forEach((css) => keep.add('build/' + css));
        (chunk.imports ?? []).forEach(visit); // imports statiques uniquement (pas dynamicImports)
    };
    ['resources/js/app.js', 'resources/css/app.css'].forEach(visit);

    const manifestEntries = entries.filter((entry) => !entry.url.startsWith('build/') || keep.has(entry.url));

    return { manifest: manifestEntries, warnings: [] };
}

function precompress({ dir = 'public/build/assets', minSize = 1024 } = {}) {
    return {
        name: 'immo-precompress',
        apply: 'build',
        closeBundle() {
            const root = resolve(__dirname, dir);
            let count = 0;

            for (const file of readdirSync(root)) {
                if (!/\.(js|css|svg|json)$/.test(file)) continue;
                const path = join(root, file);
                if (statSync(path).size < minSize) continue;

                const content = readFileSync(path);
                writeFileSync(`${path}.gz`, gzipSync(content, { level: 9 }));
                writeFileSync(`${path}.br`, brotliCompressSync(content, { params: { [constants.BROTLI_PARAM_QUALITY]: 11 } }));
                count++;
            }

            console.log(`\n✓ ${count} fichiers pré-compressés (gzip + brotli)`);
        },
    };
}

/**
 * PWA (vite-plugin-pwa) — particularités Laravel :
 *  - Vite compile dans public/build, mais le service worker et le manifest doivent être servis
 *    depuis la racine du site (portée "/") : outDir = public, buildBase = "/".
 *  - Stratégie injectManifest : service worker personnalisé (resources/js/sw.js) pour les
 *    règles de cache et les notifications push.
 *  - Le service worker n'est actif qu'après "npm run build" (pas en "npm run dev").
 */
export default defineConfig({
    plugins: [
        laravel({
            // Entrées séparées : le public ne charge jamais le code admin ni le temps réel
            input: [
                'resources/css/app.css',
                'resources/css/flux.css',
                'resources/js/app.js',
                'resources/js/realtime.js',
                'resources/js/admin.js',
                'resources/js/uploader.js',
            ],
            refresh: [`resources/views/**/*`],
        }),
        tailwindcss(),
        precompress(),
        VitePWA({
            strategies: 'injectManifest',
            srcDir: 'resources/js',
            filename: 'sw.js',
            outDir: 'public',
            base: '/',
            scope: '/',
            buildBase: '/',
            // Mise à jour automatique : nouvelle version activée et page rechargée sans action de l'utilisateur
            registerType: 'autoUpdate',
            injectRegister: false,
            manifestFilename: 'manifest.webmanifest',
            injectManifest: {
                globDirectory: resolve(__dirname, 'public'),
                // Shell de l'application uniquement (voir shellOnly) : aucune page HTML, image d'annonce ni vidéo
                globPatterns: [
                    'build/assets/*.{js,css}',
                    'fonts/*.woff2',
                    'icons/{logo,icon-192,icon-512,badge-96,favicon-32,apple-touch-icon}.png',
                ],
                manifestTransforms: [shellOnly],
                additionalManifestEntries: [{ url: '/offline', revision: String(Date.now()) }],
                maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
            },
            manifest: {
                id: '/',
                name: 'EnPix',
                short_name: 'EnPix',
                description: 'Location de logements à Abidjan : frais d\'agence réduits à 30 % et visites dès 2 000 F sur les logements gérés par EnPix. Annonces vérifiées, coût d\'entrée affiché.',
                lang: 'fr-CI',
                dir: 'ltr',
                start_url: '/?source=pwa',
                scope: '/',
                display: 'standalone',
                orientation: 'portrait',
                theme_color: '#1E5EFF',
                background_color: '#FFFFFF',
                categories: ['lifestyle', 'shopping', 'business'],
                icons: [
                    { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
                    { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
                    { src: '/icons/icon-maskable-192.png', sizes: '192x192', type: 'image/png', purpose: 'maskable' },
                    { src: '/icons/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
                screenshots: [
                    { src: '/screenshots/mobile-accueil.png', sizes: '1080x1920', type: 'image/png', form_factor: 'narrow', label: 'Accueil : recherche et annonces à la une' },
                    { src: '/screenshots/mobile-annonce.png', sizes: '1080x1920', type: 'image/png', form_factor: 'narrow', label: "Fiche d'une annonce avec photos" },
                    { src: '/screenshots/desktop-annonces.png', sizes: '1920x1080', type: 'image/png', form_factor: 'wide', label: 'Recherche avec filtres' },
                ],
                shortcuts: [
                    { name: 'Trouver mon logement', short_name: 'Louer', url: '/location?source=pwa', icons: [{ src: '/icons/shortcut-search.png', sizes: '96x96', type: 'image/png' }] },
                    { name: 'Mes messages', short_name: 'Messages', url: '/messages?source=pwa', icons: [{ src: '/icons/shortcut-messages.png', sizes: '96x96', type: 'image/png' }] },
                    { name: 'Mes favoris', short_name: 'Favoris', url: '/favoris?source=pwa', icons: [{ src: '/icons/shortcut-favorites.png', sizes: '96x96', type: 'image/png' }] },
                ],
            },
            devOptions: { enabled: false },
        }),
    ],
    build: {
        reportCompressedSize: false,
    },
    server: {
        cors: true,
    },
});
