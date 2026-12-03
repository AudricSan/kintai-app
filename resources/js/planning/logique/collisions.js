// Collisions : voies côte à côte dans une colonne, et conflit d'un employé (information, le serveur tranche).
import { bornesAbsolues } from './temps.js';

/** Chevauchement strict : un créneau qui finit quand l'autre commence ne gêne pas. */
export function chevauche(a, b) {
    return a.debut < b.fin && b.debut < a.fin;
}

/**
 * Répartit des segments d'une même colonne en voies. Les segments qui se chevauchent (même indirectement)
 * forment un groupe qui partage la largeur ; un segment seul garde toute la largeur.
 *
 * @template {{debut: number, fin: number}} T
 * @param {T[]} segments
 * @returns {Array<T & {voie: number, voies: number}>}
 */
export function placerEnVoies(segments) {
    const tries = [...segments].sort((a, b) => a.debut - b.debut || b.fin - a.fin);
    const resultat = [];
    let groupe = [];
    let finDuGroupe = -Infinity;
    let finsDesVoies = [];

    const cloturer = () => {
        for (const element of groupe) {
            element.voies = finsDesVoies.length;
        }
        resultat.push(...groupe);
        groupe = [];
        finsDesVoies = [];
        finDuGroupe = -Infinity;
    };

    for (const segment of tries) {
        if (groupe.length > 0 && segment.debut >= finDuGroupe) {
            cloturer();
        }

        let voie = finsDesVoies.findIndex((fin) => fin <= segment.debut);
        if (voie === -1) {
            voie = finsDesVoies.length;
            finsDesVoies.push(segment.fin);
        } else {
            finsDesVoies[voie] = segment.fin;
        }

        groupe.push({ ...segment, voie, voies: 1 });
        finDuGroupe = Math.max(finDuGroupe, segment.fin);
    }

    cloturer();

    return resultat;
}

/**
 * Shifts de l'employé qui chevauchent l'intervalle absolu (minutes murales), hors `ignorerId`.
 *
 * @param {Array<object>} shifts Shifts du serveur
 */
export function conflitsEmploye(shifts, userId, debutAbsolu, finAbsolu, ignorerId = null) {
    return shifts.filter((shift) => {
        if (shift.user_id !== userId || shift.id === ignorerId) {
            return false;
        }

        return chevauche(bornesAbsolues(shift), { debut: debutAbsolu, fin: finAbsolu });
    });
}
