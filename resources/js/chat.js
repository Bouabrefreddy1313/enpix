/**
 * Écran de chat — Alpine.data('chat', config).
 *
 *  - envoi optimiste : la bulle apparaît tout de suite (grisée) puis est remplacée par le vrai message
 *  - défilement automatique en bas, chargement des anciens messages en remontant (position conservée)
 *  - textarea qui s'agrandit, Entrée = envoyer sur desktop (Maj+Entrée = nouvelle ligne)
 *  - pièce jointe envoyée dès sa sélection avec barre de progression
 *
 *  - temps réel (CHAT_DRIVER=reverb) : canal de présence conversation.{id}
 *      → "en train d'écrire…" (whisper) et présence de l'agence dans la discussion
 *
 * config : { maxBytes, accept, conversationId, me, myName, realtime, typingTimeout, agencyOnline, draft }
 */
export default function chat(config) {
    const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const uid = () => `p-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

    return {
        text: config.draft || '', // message pré-rempli (ex. « Programmer une visite »)
        pending: [],
        ready: false,
        loadingOlder: false,
        fileName: null,
        uploading: false,
        progress: 0,
        members: [],
        typingName: null,
        agencyOnline: Boolean(config.agencyOnline),

        init() {
            this.joinPresence();

            this.$nextTick(() => {
                this.scrollToBottom(false);
                // Le chargement des anciens messages n'est activé qu'après le premier positionnement
                setTimeout(() => (this.ready = true), 400);
            });
        },

        /** Agence active récemment (serveur) ou présente dans cette discussion (canal de présence). */
        get agencyAvailable() {
            return this.agencyOnline || this.members.some((m) => m.role === 'admin' && m.id !== config.me);
        },

        joinPresence() {
            if (!config.realtime || !window.Echo?.connector) return;

            this._typingTimer = null;
            this._lastWhisper = 0;
            this._presenceName = `conversation.${config.conversationId}`;

            this._presence = window.Echo.join(this._presenceName)
                .here((users) => (this.members = users))
                .joining((user) => (this.members = [...this.members.filter((m) => m.id !== user.id), user]))
                .leaving((user) => (this.members = this.members.filter((m) => m.id !== user.id)))
                .listenForWhisper('typing', (e) => {
                    if (e.id === config.me) return;
                    this.typingName = e.name;
                    clearTimeout(this._typingTimer);
                    this._typingTimer = setTimeout(() => (this.typingName = null), config.typingTimeout ?? 3500);
                    if (this.nearBottom()) this.scrollToBottom();
                });
        },

        /** Signale "en train d'écrire" (au plus toutes les 2 s). */
        whisperTyping() {
            if (!this._presence || !this.text.trim()) return;
            const now = Date.now();
            if (now - this._lastWhisper < 2000) return;
            this._lastWhisper = now;
            this._presence.whisper('typing', { id: config.me, name: config.myName });
        },

        onInput() {
            this.autosize();
            this.whisperTyping();
        },

        destroy() {
            clearTimeout(this._typingTimer);
            if (this._presenceName) window.Echo?.leaveChannel(`presence-${this._presenceName}`);
        },

        get canSend() {
            return (this.text.trim() !== '' || this.fileName !== null) && !this.uploading;
        },

        /** Conteneur qui défile : x-ref="scroller" (panneau admin) ou la fenêtre (chat client plein écran). */
        scroller() {
            return this.$refs.scroller ?? null;
        },

        scrollHeight() {
            return this.scroller()?.scrollHeight ?? document.documentElement.scrollHeight;
        },

        nearBottom() {
            const el = this.scroller();
            return el
                ? el.scrollTop + el.clientHeight >= el.scrollHeight - 200
                : window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 200;
        },

        scrollToBottom(smooth = true) {
            requestAnimationFrame(() =>
                (this.scroller() ?? window).scrollTo({
                    top: this.scrollHeight(),
                    behavior: smooth && !reduced() ? 'smooth' : 'auto',
                }),
            );
        },

        autosize() {
            const el = this.$refs.input;
            if (!el) return;
            el.style.height = 'auto';
            el.style.height = `${Math.min(el.scrollHeight, 160)}px`;
        },

        onKeydown(event) {
            const desktop = window.matchMedia('(pointer: fine)').matches;
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && desktop) {
                event.preventDefault();
                this.submit();
            }
        },

        async submit(preset = null) {
            const body = (preset ?? this.text).trim();
            if ((!body && !this.fileName) || this.uploading) return;

            const item = {
                id: uid(),
                body,
                file: this.fileName,
                time: new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }),
                failed: false,
            };

            this.pending.push(item);
            if (preset === null) {
                this.text = '';
                this.$nextTick(() => this.autosize());
            }
            this.fileName = null;
            this.scrollToBottom();

            let ok = false;
            try {
                ok = await this.$wire.send(body);
            } catch (e) {
                ok = false;
            }

            if (ok) {
                this.pending = this.pending.filter((p) => p.id !== item.id);
            } else {
                const failed = this.pending.find((p) => p.id === item.id);
                if (failed) failed.failed = true;
            }
        },

        retry(id) {
            const item = this.pending.find((p) => p.id === id);
            if (!item) return;
            this.pending = this.pending.filter((p) => p.id !== id);
            this.submit(item.body);
        },

        discard(id) {
            this.pending = this.pending.filter((p) => p.id !== id);
        },

        async loadOlder() {
            if (!this.ready || this.loadingOlder) return;
            this.loadingOlder = true;

            const before = this.scrollHeight();
            await this.$wire.loadOlder();

            this.$nextTick(() => {
                // Conserve la position de lecture malgré l'ajout de messages au-dessus
                (this.scroller() ?? window).scrollBy(0, this.scrollHeight() - before);
                this.loadingOlder = false;
            });
        },

        pickFile(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            if (file.size > config.maxBytes) {
                window.toast('Fichier trop lourd : 10 Mo maximum.', 'error');
                return;
            }
            if (config.accept.length && file.type && !config.accept.includes(file.type)) {
                window.toast('Format non accepté : image ou PDF.', 'error');
                return;
            }

            this.fileName = file.name;
            this.uploading = true;
            this.progress = 0;

            this.$wire.upload(
                'attachment',
                file,
                () => {
                    this.uploading = false;
                },
                () => {
                    this.uploading = false;
                    this.fileName = null;
                    window.toast("L'envoi du fichier a échoué.", 'error');
                },
                (e) => {
                    this.progress = e.detail.progress;
                },
            );
        },

        /** Insère un texte (réponse rapide) dans la zone de saisie. */
        insert(value) {
            this.text = this.text.trim() ? `${this.text.trim()}\n${value}` : value;
            this.$nextTick(() => {
                this.autosize();
                this.$refs.input?.focus();
            });
        },

        clearFile() {
            this.fileName = null;
            this.$wire.removeAttachment();
        },
    };
}
