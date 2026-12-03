// Sélection d'une zone vide : positions verticales -> créneau à créer.
import { PAS_MINUTES, arrondir, borner, positionVersMinute } from './geometrie.js';
import { depuisMinutes, MINUTES_PAR_JOUR } from './temps.js';

/**
 * Heures à envoyer au serveur. Une fin à 24:00 s'écrit « 00:00 » (fin avant début = lendemain) ;
 * un shift de 00:00 à 24:00 ne peut pas s'écrire ainsi et s'arrête à 23:59.
 */
export function enSaisie(debutMinutes, finMinutes) {
    let fin = finMinutes;

    if (fin >= MINUTES_PAR_JOUR) {
        fin = debutMinutes === 0 ? MINUTES_PAR_JOUR - 1 : 0;
    }

    return { heure_debut: depuisMinutes(debutMinutes), heure_fin: depuisMinutes(fin) };
}

/**
 * @param {{date: string, y1: number, y2: number, pixelsParHeure: number, pas?: number, dureeMinimale?: number, dureeParDefaut?: number}} p
 *   y1/y2 : positions relatives au haut de la colonne, dans n'importe quel ordre.
 *   Un simple clic (y1 = y2) crée un créneau de `dureeParDefaut`.
 */
export function zoneVersCreneau({ date, y1, y2, pixelsParHeure, pas = PAS_MINUTES, dureeMinimale = 30, dureeParDefaut = 60 }) {
    const a = positionVersMinute(Math.min(y1, y2), pixelsParHeure, pas);
    const b = positionVersMinute(Math.max(y1, y2), pixelsParHeure, pas);

    const debut = borner(a, 0, MINUTES_PAR_JOUR - pas);
    let fin = b - a < 1 ? debut + dureeParDefaut : Math.max(b, debut + dureeMinimale);
    fin = Math.min(MINUTES_PAR_JOUR, arrondir(fin, pas));

    return { date, debutMinutes: debut, finMinutes: fin, ...enSaisie(debut, fin) };
}
