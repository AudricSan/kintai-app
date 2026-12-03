// Libellés fournis par le serveur dans la configuration de l'îlot (langue de l'utilisateur, repli français).
let messages = {};
let langue = 'fr';

export function definirLangue(nouvelleLangue, nouveauxMessages) {
    langue = nouvelleLangue;
    messages = nouveauxMessages;
}

/** Traduit une clé et remplace les paramètres `:nom`. Une clé inconnue s'affiche telle quelle. */
export function t(cle, parametres = {}) {
    let texte = messages[cle] ?? cle;

    for (const [nom, valeur] of Object.entries(parametres)) {
        texte = texte.replaceAll(':' + nom, String(valeur));
    }

    return texte;
}

/**
 * Formate une date locale « Y-m-d » sans jamais passer par le fuseau du navigateur :
 * la date est construite en UTC et formatée en UTC.
 */
export function formaterDate(date, options) {
    const [annee, mois, jour] = date.split('-').map(Number);

    return new Intl.DateTimeFormat(langue, { ...options, timeZone: 'UTC' }).format(new Date(Date.UTC(annee, mois - 1, jour)));
}
