import { describe, expect, it } from 'vitest';
import { chevauche, conflitsEmploye, placerEnVoies } from './collisions.js';
import { appliquer, deplacer, estInchange, redimensionner } from './deplacement.js';
import { arrondir, minutesVersPixels, pixelsVersMinutes, positionVersMinute } from './geometrie.js';
import { enSaisie, zoneVersCreneau } from './selection.js';
import { segmentsDuShift } from './segments.js';
import {
    absolu,
    ajouterJours,
    debutDeSemaine,
    depuisAbsolu,
    depuisMinutes,
    joursDeSemaine,
    joursEntre,
    versMinutes,
} from './temps.js';

const shift = (surcharge = {}) => ({
    id: 1,
    user_id: 10,
    date: '2027-03-01',
    debut: '09:00',
    fin_date: '2027-03-01',
    fin: '17:00',
    ...surcharge,
});

describe('temps', () => {
    it('convertit les heures', () => {
        expect(versMinutes('09:30')).toBe(570);
        expect(depuisMinutes(570)).toBe('09:30');
        expect(depuisMinutes(1440)).toBe('24:00');
    });

    it('compte les jours sans fuseau, y compris au changement d\'heure', () => {
        expect(ajouterJours('2027-03-27', 1)).toBe('2027-03-28');
        expect(ajouterJours('2027-02-28', 1)).toBe('2027-03-01');
        expect(joursEntre('2027-03-27', '2027-03-29')).toBe(2);
        expect(joursEntre('2027-10-30', '2027-11-02')).toBe(3);
    });

    it('trouve le début de semaine selon le premier jour du magasin', () => {
        // 2027-03-03 est un mercredi.
        expect(debutDeSemaine('2027-03-03', 1)).toBe('2027-03-01');
        expect(debutDeSemaine('2027-03-03', 7)).toBe('2027-02-28');
        expect(debutDeSemaine('2027-03-07', 1)).toBe('2027-03-01');
        expect(joursDeSemaine('2027-03-03', 1)).toHaveLength(7);
        expect(joursDeSemaine('2027-03-03', 1)[6]).toBe('2027-03-07');
    });

    it('aller-retour avec les minutes absolues', () => {
        const valeur = absolu('2027-03-01', '22:15');
        expect(depuisAbsolu(valeur)).toEqual({ date: '2027-03-01', heure: '22:15' });
        expect(depuisAbsolu(valeur + 180)).toEqual({ date: '2027-03-02', heure: '01:15' });
    });
});

describe('geometrie', () => {
    it('convertit pixels et minutes', () => {
        expect(minutesVersPixels(90, 48)).toBe(72);
        expect(pixelsVersMinutes(72, 48)).toBe(90);
    });

    it('arrondit au pas de 15 minutes et borne la position', () => {
        expect(arrondir(7)).toBe(0);
        expect(arrondir(8)).toBe(15);
        expect(positionVersMinute(-20, 48)).toBe(0);
        expect(positionVersMinute(10_000, 48)).toBe(1440);
        // 100 px à 48 px/h = 125 min -> 120.
        expect(positionVersMinute(100, 48)).toBe(120);
    });
});

describe('segments', () => {
    it('un shift de jour tient en un segment', () => {
        expect(segmentsDuShift(shift())).toEqual([
            { date: '2027-03-01', debut: 540, fin: 1020, suiteDeLaVeille: false, continueLeLendemain: false },
        ]);
    });

    it('une nuit à cheval sur minuit donne deux segments', () => {
        const segments = segmentsDuShift(shift({ debut: '22:00', fin_date: '2027-03-02', fin: '06:00' }));
        expect(segments).toEqual([
            { date: '2027-03-01', debut: 1320, fin: 1440, suiteDeLaVeille: false, continueLeLendemain: true },
            { date: '2027-03-02', debut: 0, fin: 360, suiteDeLaVeille: true, continueLeLendemain: false },
        ]);
    });

    it('une fin à minuit pile ne crée pas de segment vide', () => {
        const segments = segmentsDuShift(shift({ debut: '20:00', fin_date: '2027-03-02', fin: '00:00' }));
        expect(segments).toHaveLength(1);
        expect(segments[0].fin).toBe(1440);
    });
});

describe('collisions', () => {
    it('le chevauchement est strict', () => {
        expect(chevauche({ debut: 0, fin: 60 }, { debut: 60, fin: 120 })).toBe(false);
        expect(chevauche({ debut: 0, fin: 61 }, { debut: 60, fin: 120 })).toBe(true);
    });

    it('un segment seul garde toute la largeur', () => {
        expect(placerEnVoies([{ debut: 0, fin: 60 }])).toEqual([{ debut: 0, fin: 60, voie: 0, voies: 1 }]);
    });

    it('deux segments qui se chevauchent se partagent deux voies', () => {
        const placement = placerEnVoies([
            { id: 'a', debut: 0, fin: 120 },
            { id: 'b', debut: 60, fin: 180 },
        ]);
        expect(placement.map((p) => [p.id, p.voie, p.voies])).toEqual([
            ['a', 0, 2],
            ['b', 1, 2],
        ]);
    });

    it('réutilise une voie libérée et sépare les groupes indépendants', () => {
        const placement = placerEnVoies([
            { id: 'a', debut: 0, fin: 120 },
            { id: 'b', debut: 30, fin: 60 },
            { id: 'c', debut: 90, fin: 150 },
            { id: 'd', debut: 300, fin: 360 },
        ]);
        const par = Object.fromEntries(placement.map((p) => [p.id, p]));
        expect(par.b.voie).toBe(1);
        // c passe dans la voie libérée par b, le groupe n'a que deux voies.
        expect(par.c.voie).toBe(1);
        expect(par.a.voies).toBe(2);
        // d est seul dans son groupe.
        expect(par.d.voie).toBe(0);
        expect(par.d.voies).toBe(1);
    });

    it('détecte le conflit d\'un employé, hors le shift déplacé', () => {
        const liste = [
            shift({ id: 1, user_id: 10, debut: '09:00', fin: '17:00' }),
            shift({ id: 2, user_id: 11, debut: '09:00', fin: '17:00' }),
            shift({ id: 3, user_id: 10, debut: '22:00', fin_date: '2027-03-02', fin: '06:00' }),
        ];
        const debut = absolu('2027-03-01', '16:00');
        const fin = absolu('2027-03-01', '23:00');

        expect(conflitsEmploye(liste, 10, debut, fin).map((s) => s.id)).toEqual([1, 3]);
        expect(conflitsEmploye(liste, 10, debut, fin, 1).map((s) => s.id)).toEqual([3]);
        expect(conflitsEmploye(liste, 11, absolu('2027-03-01', '17:00'), fin)).toEqual([]);
        // La nuit du 1er au 2 gêne un créneau du lendemain matin.
        expect(conflitsEmploye(liste, 10, absolu('2027-03-02', '05:00'), absolu('2027-03-02', '07:00'))).toHaveLength(1);
    });
});

describe('zone vers créneau', () => {
    const base = { date: '2027-03-01', pixelsParHeure: 48 };

    it('convertit une zone en créneau arrondi, quel que soit le sens du tracé', () => {
        // 8 h = 384 px, 12 h = 576 px.
        const haut = zoneVersCreneau({ ...base, y1: 384, y2: 576 });
        const bas = zoneVersCreneau({ ...base, y1: 576, y2: 384 });
        expect(haut).toEqual(bas);
        expect(haut.heure_debut).toBe('08:00');
        expect(haut.heure_fin).toBe('12:00');
        expect(haut.date).toBe('2027-03-01');
    });

    it('un simple clic crée un créneau d\'une heure', () => {
        const creneau = zoneVersCreneau({ ...base, y1: 384, y2: 384 });
        expect([creneau.heure_debut, creneau.heure_fin]).toEqual(['08:00', '09:00']);
    });

    it('impose une durée minimale', () => {
        const creneau = zoneVersCreneau({ ...base, y1: 384, y2: 392 });
        expect(creneau.finMinutes - creneau.debutMinutes).toBe(30);
    });

    it('une fin à 24:00 s\'écrit 00:00 et tombe sur le lendemain', () => {
        const creneau = zoneVersCreneau({ ...base, y1: 22 * 48, y2: 24 * 48 });
        expect([creneau.heure_debut, creneau.heure_fin]).toEqual(['22:00', '00:00']);
    });

    it('un créneau de 00:00 à 24:00 s\'arrête à 23:59', () => {
        expect(enSaisie(0, 1440)).toEqual({ heure_debut: '00:00', heure_fin: '23:59' });
    });

    it('borne le début en bas de grille', () => {
        const creneau = zoneVersCreneau({ ...base, y1: 24 * 48, y2: 24 * 48 });
        expect(creneau.debutMinutes).toBe(1425);
        expect(creneau.finMinutes).toBe(1440);
    });
});

describe('déplacement', () => {
    it('décale l\'heure en gardant la durée', () => {
        expect(deplacer(shift(), { deltaMinutes: 60 })).toEqual({
            date: '2027-03-01',
            heure_debut: '10:00',
            heure_fin: '18:00',
            user_id: 10,
        });
    });

    it('change de jour et d\'employé', () => {
        expect(deplacer(shift(), { deltaJours: 2, userId: 12 })).toMatchObject({ date: '2027-03-03', user_id: 12 });
    });

    it('passer minuit change de jour', () => {
        const apres = deplacer(shift({ debut: '22:00', fin: '23:00' }), { deltaMinutes: 120 });
        expect(apres).toMatchObject({ date: '2027-03-02', heure_debut: '00:00', heure_fin: '01:00' });
    });

    it('déplace une nuit sans perdre sa durée', () => {
        const nuit = shift({ debut: '22:00', fin_date: '2027-03-02', fin: '06:00' });
        const apres = deplacer(nuit, { deltaMinutes: -60, deltaJours: 1 });
        expect(apres).toMatchObject({ date: '2027-03-02', heure_debut: '21:00', heure_fin: '05:00' });
    });

    it('redimensionne la fin sans passer sous la durée minimale', () => {
        expect(redimensionner(shift(), 60).heure_fin).toBe('18:00');
        expect(redimensionner(shift(), -10_000).heure_fin).toBe('09:15');
        expect(redimensionner(shift({ debut: '22:00', fin_date: '2027-03-02', fin: '06:00' }), 60)).toMatchObject({
            date: '2027-03-01',
            heure_fin: '07:00',
        });
    });

    it('reconnaît un déplacement sans effet', () => {
        expect(estInchange(shift(), deplacer(shift()))).toBe(true);
        expect(estInchange(shift(), deplacer(shift(), { deltaMinutes: 15 }))).toBe(false);
    });

    it("l'aperçu d'un déplacement garde les champs du shift et recalcule le jour de fin", () => {
        const nuit = shift({ debut: '22:00', fin_date: '2027-03-02', fin: '06:00', notes: 'x' });
        const apres = appliquer(nuit, deplacer(nuit, { deltaJours: 1 }));
        expect(apres).toMatchObject({ id: 1, notes: 'x', date: '2027-03-02', debut: '22:00', fin_date: '2027-03-03', fin: '06:00' });
        expect(appliquer(shift(), { date: '2027-03-01', heure_debut: '20:00', heure_fin: '00:00', user_id: 10 }).fin_date).toBe('2027-03-02');
    });
});
