// Déplacer ou redimensionner un shift : on ne renvoie que ce qui change (date, heures, employé).
// Le serveur recalcule les instants UTC, la durée nette et tous les contrôles.
import { PAS_MINUTES } from './geometrie.js';
import { absolu, bornesAbsolues, depuisAbsolu, MINUTES_PAR_JOUR } from './temps.js';

function enDonnees(debutAbsolu, finAbsolu, userId) {
    const debut = depuisAbsolu(debutAbsolu);
    const fin = depuisAbsolu(finAbsolu);

    return { date: debut.date, heure_debut: debut.heure, heure_fin: fin.heure, user_id: userId };
}

/**
 * Décale le shift en conservant sa durée. Passer minuit change de jour.
 *
 * @param {{date: string, debut: string, fin_date: string, fin: string, user_id: number}} shift
 */
export function deplacer(shift, { deltaMinutes = 0, deltaJours = 0, userId = shift.user_id } = {}) {
    const { debut, fin } = bornesAbsolues(shift);
    const decalage = deltaJours * MINUTES_PAR_JOUR + deltaMinutes;

    return enDonnees(debut + decalage, fin + decalage, userId);
}

/** Déplace la fin ; la durée ne descend jamais sous `dureeMinimale`. */
export function redimensionner(shift, deltaMinutes, dureeMinimale = PAS_MINUTES) {
    const { debut, fin } = bornesAbsolues(shift);
    const nouvelleFin = Math.max(debut + dureeMinimale, fin + deltaMinutes);

    return enDonnees(debut, nouvelleFin, shift.user_id);
}

/** Vrai si les données décrivent le même créneau et le même employé que le shift (rien à envoyer). */
export function estInchange(shift, donnees) {
    return (
        donnees.date === shift.date &&
        donnees.heure_debut === shift.debut &&
        donnees.heure_fin === shift.fin &&
        donnees.user_id === shift.user_id
    );
}

/**
 * Le shift tel qu'il serait après l'écriture (aperçu pendant un glisser) : mêmes champs locaux que ceux du
 * serveur, `fin_date` déduite comme le fait ShiftTimeResolver (fin avant ou égale au début = lendemain).
 */
export function appliquer(shift, donnees) {
    const debut = absolu(donnees.date, donnees.heure_debut);
    let fin = absolu(donnees.date, donnees.heure_fin);

    if (fin <= debut) {
        fin += MINUTES_PAR_JOUR;
    }

    return {
        ...shift,
        user_id: donnees.user_id,
        date: donnees.date,
        debut: donnees.heure_debut,
        fin: donnees.heure_fin,
        fin_date: depuisAbsolu(fin).date,
    };
}
