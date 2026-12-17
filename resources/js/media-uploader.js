/**
 * Zone de dépôt de médias (admin) — Alpine.data('mediaUploader').
 *
 * Les fichiers sont envoyés UN PAR UN via $wire.upload('upload', …) afin d'afficher
 * une vraie progression par fichier. Côté serveur, Editor::updatedUpload() valide
 * le fichier et l'ajoute à la galerie.
 *
 * Vidéos : le navigateur capture une image (vers la 1re seconde) qui sert de miniature.
 * Elle est envoyée juste après la vidéo ($wire.upload('posterUpload', …)), sans ffmpeg sur le serveur.
 */

/** Plus grand côté de la miniature capturée. */
const POSTER_MAX_SIDE = 1280;

/**
 * Capture une image de la vidéo (à 1 s, ou au tiers des vidéos plus courtes) en JPEG.
 * Renvoie null si le navigateur ne sait pas décoder la vidéo (ex. HEVC sous Windows) : la vidéo est
 * alors envoyée sans miniature.
 */
function captureVideoFrame(file) {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const video = document.createElement('video');
        let settled = false;

        const finish = (result) => {
            if (settled) return;
            settled = true;
            clearTimeout(timer);
            video.removeAttribute('src');
            video.load();
            URL.revokeObjectURL(url);
            resolve(result);
        };

        const timer = setTimeout(() => finish(null), 15000);

        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.addEventListener('error', () => finish(null));

        video.addEventListener('loadeddata', () => {
            const duration = Number.isFinite(video.duration) ? video.duration : 0;
            video.currentTime = duration > 0 ? Math.min(1, duration / 3) : 0.001;
        }, { once: true });

        video.addEventListener('seeked', () => {
            const { videoWidth: width, videoHeight: height } = video;
            if (!width || !height) return finish(null);

            const scale = Math.min(1, POSTER_MAX_SIDE / Math.max(width, height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(width * scale);
            canvas.height = Math.round(height * scale);

            try {
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            } catch {
                return finish(null);
            }

            canvas.toBlob(
                (blob) => finish(blob ? new File([blob], `${file.name.replace(/\.[^.]+$/, '')}-miniature.jpg`, { type: 'image/jpeg' }) : null),
                'image/jpeg',
                0.85,
            );
        }, { once: true });

        video.src = url;
    });
}

export default function mediaUploader(config) {
    // Objets File gardés hors de l'état réactif d'Alpine (un Proxy ne peut pas être envoyé en FormData)
    const files = new Map();
    // Miniatures des vidéos en cours de capture : id → Promise<File|null>
    const posters = new Map();

    const uid = () =>
        (window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`);

    const formatSize = (bytes) =>
        bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(bytes / 1024))} Ko`;

    return {
        dragging: false,
        busy: false,
        queue: [],

        init() {
            // Prévient le reste de la page (navigation entre étapes, boutons d'enregistrement)
            this.$watch('queue', (queue) => window.dispatchEvent(new CustomEvent('media-busy', { detail: queue.length > 0 })));
        },

        destroy() {
            window.dispatchEvent(new CustomEvent('media-busy', { detail: false }));
            this.queue.forEach((item) => item.preview && URL.revokeObjectURL(item.preview));
            files.clear();
        },

        get uploading() {
            return this.queue.length > 0;
        },

        pick(event) {
            this.add(event.target.files);
            event.target.value = '';
        },

        drop(event) {
            this.dragging = false;
            this.add(event.dataTransfer?.files ?? []);
        },

        kindOf(file) {
            if (config.imageTypes.includes(file.type)) return 'image';
            if (config.videoTypes.includes(file.type)) return 'video';
            // Certains navigateurs ne renseignent pas le type des .mov
            if (/\.(mov|mp4)$/i.test(file.name)) return 'video';
            return null;
        },

        add(fileList) {
            for (const file of Array.from(fileList)) {
                const kind = this.kindOf(file);

                if (!kind) {
                    window.toast(`${file.name} : format non accepté.`, 'error');
                    continue;
                }

                const maxBytes = kind === 'image' ? config.imageMaxBytes : config.videoMaxBytes;
                if (file.size > maxBytes) {
                    window.toast(`${file.name} : fichier trop lourd (${formatSize(maxBytes)} max).`, 'error');
                    continue;
                }

                const already = kind === 'image' ? this.$wire.imageOrder.length : this.$wire.videoOrder.length;
                const queued = this.queue.filter((item) => item.kind === kind).length;
                const max = kind === 'image' ? config.maxImages : config.maxVideos;

                if (already + queued >= max) {
                    window.toast(`Maximum ${max} ${kind === 'image' ? 'photos' : 'vidéos'} par annonce.`, 'warning');
                    continue;
                }

                const id = uid();
                files.set(id, file);

                this.queue.push({
                    id,
                    kind,
                    name: file.name,
                    size: formatSize(file.size),
                    preview: kind === 'image' ? URL.createObjectURL(file) : null,
                    progress: 0,
                    status: 'pending', // pending | uploading | poster | error
                });

                if (kind === 'video') {
                    // Capture lancée tout de suite : la miniature s'affiche dans la file pendant l'envoi
                    const capture = captureVideoFrame(file);
                    posters.set(id, capture);
                    capture.then((poster) => {
                        const item = this.queue.find((i) => i.id === id);
                        if (poster && item) item.preview = URL.createObjectURL(poster);
                    });
                }
            }

            this.process();
        },

        process() {
            if (this.busy) return;

            const item = this.queue.find((i) => i.status === 'pending');
            if (!item) return;

            this.busy = true;
            item.status = 'uploading';

            this.$wire.upload(
                'upload',
                files.get(item.id),
                () => (item.kind === 'video' ? this.sendPoster(item) : this.done(item.id)),
                () => this.failed(item.id),
                (event) => {
                    item.progress = event.detail.progress;
                },
            );
        },

        /** Après la vidéo : envoie sa miniature (si la capture a réussi). Un échec n'empêche pas la suite. */
        async sendPoster(item) {
            item.status = 'poster';
            const poster = await (posters.get(item.id) ?? Promise.resolve(null));

            if (!poster) return this.done(item.id);

            this.$wire.upload('posterUpload', poster, () => this.done(item.id), () => this.done(item.id));
        },

        done(id) {
            this.forget(id);
            this.busy = false;
            this.process();
        },

        failed(id) {
            const item = this.queue.find((i) => i.id === id);
            if (item) {
                item.status = 'error';
                window.toast(`Échec de l'envoi de ${item.name} (${item.size}). Vérifiez votre connexion, puis réessayez.`, 'error');
            }
            this.busy = false;
            this.process();
        },

        retry(id) {
            const item = this.queue.find((i) => i.id === id);
            if (item) {
                item.status = 'pending';
                item.progress = 0;
                this.process();
            }
        },

        forget(id) {
            const item = this.queue.find((i) => i.id === id);
            if (item?.preview) URL.revokeObjectURL(item.preview);
            files.delete(id);
            posters.delete(id);
            this.queue = this.queue.filter((i) => i.id !== id);
        },
    };
}
