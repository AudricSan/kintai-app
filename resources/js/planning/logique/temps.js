// Arithmétique de dates et d'heures sur des CHAÎNES locales du magasin (« Y-m-d », « HH:MM »).
// Aucun fuseau, aucun `Date` local : les jours sont comptés en UTC pur, donc identiques partout.

export const MINUTES_PAR_JOUR = 1440;
const MS_PAR_JOUR = 86_400_000;

function enMs(date) {
    const [annee, mois, jour] = date.split('-').map(Number);

    return Date.UTC(annee, mois - 1, jour);
}

function enDate(ms) {
    return new Date(ms).toISOString().slice(0, 10);
}

/** « HH:MM » → minutes depuis minuit (« 24:00 » accepté pour la fin d'un créneau). */
export function versMinutes(heure) {
    const [h, m] = heure.split(':').map(Number);

    return h * 60 + m;
}

/** Minutes depuis minuit → « HH:MM » (1440 donne « 24:00 », pour l'affichage). */
export function depuisMinutes(minutes) {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;

    return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
}

export function ajouterJours(date, nombre) {
    return enDate(enMs(date) + nombre * MS_PAR_JOUR);
}

/** Nombre de jours de `a` à `b` (négatif si b précède a). */
export function joursEntre(a, b) {
    return Math.round((enMs(b) - enMs(a)) / MS_PAR_JOUR);
}

/** Jour ISO : 1 (lundi) à 7 (dimanche). */
export function jourIso(date) {
    const jour = new Date(enMs(date)).getUTCDay();

    return jour === 0 ? 7 : jour;
}

/** Premier jour de la semaine contenant `date`, selon le premier jour du magasin (1 à 7). */
export function debutDeSemaine(date, premierJour) {
    const ecart = (jourIso(date) - premierJour + 7) % 7;

    return ajouterJours(date, -ecart);
}

export function joursDeSemaine(date, premierJour) {
    const debut = debutDeSemaine(date, premierJour);

    return Array.from({ length: 7 }, (_, i) => ajouterJours(debut, i));
}

/** Instant « mural » en minutes depuis le 1970-01-01 local : sert à comparer deux horaires du même magasin. */
export function absolu(date, heure) {
    return joursEntre('1970-01-01', date) * MINUTES_PAR_JOUR + versMinutes(heure);
}

/** Inverse de `absolu`. */
export function depuisAbsolu(valeur) {
    const jours = Math.floor(valeur / MINUTES_PAR_JOUR);
    const minutes = valeur - jours * MINUTES_PAR_JOUR;

    return { date: ajouterJours('1970-01-01', jours), heure: depuisMinutes(minutes) };
}

/** Début et fin absolus d'un shift tel que l'envoie le serveur (`date`, `debut`, `fin_date`, `fin`). */
export function bornesAbsolues(shift) {
    return { debut: absolu(shift.date, shift.debut), fin: absolu(shift.fin_date, shift.fin) };
}
