// Enregistre le service worker (PWA). L'adresse vient de la balise <meta name="kintai-sw"> posée par le layout :
// aucun script inline, la CSP à nonce reste intacte. Sans service worker (ou en contexte non sécurisé), rien ne se passe.

/**
 * @param {Document} document
 * @param {Navigator} navigateur
 * @returns {Promise<ServiceWorkerRegistration|null>}
 */
export function enregistrerServiceWorker(document, navigateur) {
    const meta = document.querySelector('meta[name="kintai-sw"]');
    const adresse = meta?.getAttribute('content') ?? '';

    if (adresse === '' || !('serviceWorker' in navigateur)) {
        return Promise.resolve(null);
    }

    return navigateur.serviceWorker.register(adresse, { scope: '/' }).catch(() => null);
}
