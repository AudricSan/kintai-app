// Un shift peut chevaucher minuit : il se dessine en un segment par jour local touché.
import { ajouterJours, joursEntre, versMinutes, MINUTES_PAR_JOUR } from './temps.js';

/**
 * @param {{date: string, debut: string, fin_date: string, fin: string}} shift Horaires locaux du magasin
 * @returns {Array<{date: string, debut: number, fin: number, suiteDeLaVeille: boolean, continueLeLendemain: boolean}>}
 */
export function segmentsDuShift(shift) {
    const nombreDeJours = joursEntre(shift.date, shift.fin_date);
    const segments = [];

    for (let i = 0; i <= nombreDeJours; i++) {
        const premier = i === 0;
        const dernier = i === nombreDeJours;
        const debut = premier ? versMinutes(shift.debut) : 0;
        const fin = dernier ? versMinutes(shift.fin) : MINUTES_PAR_JOUR;

        // Fin à minuit pile du jour suivant : le dernier segment serait vide.
        if (fin <= debut) {
            continue;
        }

        segments.push({
            date: ajouterJours(shift.date, i),
            debut,
            fin,
            suiteDeLaVeille: !premier,
            continueLeLendemain: !dernier,
        });
    }

    return segments;
}
