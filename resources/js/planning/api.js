// Appels JSON vers l'API interne du planning (session + CSRF). Rien n'est écrit côté client : le serveur tranche.

/**
 * @returns {Promise<{statut: number, donnees: any}>} statut 0 = réseau indisponible
 */
export async function appeler(methode, url, { corps = null, csrf = '' } = {}) {
    const entetes = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf,
    };

    if (corps !== null) {
        entetes['Content-Type'] = 'application/json';
    }

    let reponse;

    try {
        reponse = await fetch(url, {
            method: methode,
            headers: entetes,
            body: corps === null ? undefined : JSON.stringify(corps),
            credentials: 'same-origin',
        });
    } catch {
        return { statut: 0, donnees: null };
    }

    let donnees = null;

    if (reponse.status !== 204) {
        try {
            donnees = await reponse.json();
        } catch {
            donnees = null;
        }
    }

    return { statut: reponse.status, donnees };
}

/** Messages lisibles d'une réponse 422 (Laravel : `errors`) ou d'un autre échec JSON (`message`). */
export function messagesDErreur(donnees) {
    if (donnees && donnees.errors && typeof donnees.errors === 'object') {
        return Object.values(donnees.errors).flat().map(String);
    }

    return donnees && typeof donnees.message === 'string' && donnees.message !== '' ? [donnees.message] : [];
}
