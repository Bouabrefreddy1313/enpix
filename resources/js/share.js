/**
 * Partage d'une annonce : Web Share API avec l'image 1080 × 1080 (fichier) + texte + lien quand le téléphone
 * le permet, sinon partage texte + lien, sinon renvoie false (l'appelant ouvre wa.me ou son menu).
 *   await window.shareListing({ title, text, url, image })
 */
export async function shareListing({ title, text, url, image }) {
    if (!navigator.share) return false;

    try {
        if (image && navigator.canShare) {
            const response = await fetch(image, { credentials: 'same-origin' });
            if (response.ok) {
                const blob = await response.blob();
                const file = new File([blob], 'logement-enpix.jpg', { type: blob.type || 'image/jpeg' });
                if (navigator.canShare({ files: [file] })) {
                    await navigator.share({ files: [file], title, text: `${text}\n${url}` });
                    return true;
                }
            }
        }
        await navigator.share({ title, text, url });
        return true;
    } catch (e) {
        // Partage annulé par l'utilisateur : rien d'autre à faire
        return e?.name === 'AbortError';
    }
}
