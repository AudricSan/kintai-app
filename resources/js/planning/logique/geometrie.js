// Conversions pixels <-> minutes d'un axe vertical d'une journée (0 à 1440 minutes).
import { MINUTES_PAR_JOUR } from './temps.js';

export const PAS_MINUTES = 15;

export function borner(valeur, min, max) {
    return Math.min(max, Math.max(min, valeur));
}

export function minutesVersPixels(minutes, pixelsParHeure) {
    return (minutes * pixelsParHeure) / 60;
}

export function pixelsVersMinutes(pixels, pixelsParHeure) {
    return (pixels * 60) / pixelsParHeure;
}

/** Arrondit au pas le plus proche. */
export function arrondir(minutes, pas = PAS_MINUTES) {
    return Math.round(minutes / pas) * pas;
}

/** Position verticale (px, relative au haut de la colonne) -> minute de la journée, arrondie et bornée. */
export function positionVersMinute(y, pixelsParHeure, pas = PAS_MINUTES) {
    return borner(arrondir(pixelsVersMinutes(y, pixelsParHeure), pas), 0, MINUTES_PAR_JOUR);
}
