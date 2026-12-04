// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp } from 'vue';
import { definirLangue } from '../i18n.js';
import PlanningApp from './PlanningApp.vue';

// jsdom n'implémente pas <dialog> modal.
HTMLDialogElement.prototype.showModal = function showModal() {
    this.setAttribute('open', '');
};
HTMLDialogElement.prototype.close = function close() {
    this.removeAttribute('open');
    this.dispatchEvent(new Event('close'));
};

const shiftJour = {
    id: 1, store_id: 1, user_id: 10, employe: 'Ana', type_id: 5,
    date: '2027-03-29', debut: '09:00', fin_date: '2027-03-29', fin: '17:00',
    pause_minutes: 30, duree_minutes: 450, notes: null,
};
const shiftNuit = {
    id: 2, store_id: 1, user_id: 11, employe: 'Bob', type_id: null,
    date: '2027-03-28', debut: '22:00', fin_date: '2027-03-29', fin: '06:00',
    pause_minutes: 0, duree_minutes: 480, notes: null,
};

function donnees(droits = { creer: true, modifier: true, supprimer: true }) {
    return {
        magasin: { id: 1, nom: 'A', fuseau: 'Europe/Paris', semaine_debut: 1, aujourdhui: '2027-03-29' },
        magasins: [{ id: 1, nom: 'A' }],
        employes: [{ id: 10, nom: 'Ana' }, { id: 11, nom: 'Bob' }],
        types: [{ id: 5, nom: 'Matin', couleur: '#112233', heure_debut: '09:00', heure_fin: '17:00', pause_minutes: 30 }],
        shifts: [structuredClone(shiftJour), structuredClone(shiftNuit)],
        droits,
    };
}

function reponse(statut, corps) {
    return { status: statut, json: async () => corps };
}

const attendre = async () => {
    for (let i = 0; i < 6; i++) {
        await new Promise((resolu) => setTimeout(resolu, 0));
    }
};

let conteneur;
let application;
let appel;

/** @param {(url: string, options: any) => any} routeur */
async function monter(routeur, droits) {
    appel = vi.fn(async (url, options = {}) => routeur(url, options) ?? reponse(200, donnees(droits)));
    globalThis.fetch = appel;
    conteneur = document.createElement('div');
    document.body.append(conteneur);
    application = createApp(PlanningApp, {
        config: {
            vue: 'semaine', date: '2027-03-29', magasin: 1, aujourdhui: '2027-03-29', csrf: 'jeton',
            urls: { donnees: '/d', shifts: '/s', impression: '/i', mois: '/m', liste: '/l' },
        },
    });
    application.mount(conteneur);
    await attendre();
}

const blocs = () => [...conteneur.querySelectorAll('[role="button"].bloc')];
const blocDe = (nom) => blocs().find((bloc) => bloc.getAttribute('aria-label').startsWith(nom + ','));
const ecritures = () => appel.mock.calls.filter(([, options]) => options?.method && options.method !== 'GET');
const touche = (element, key, extra = {}) => element.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, ...extra }));

beforeEach(() =>
    definirLangue('fr', {
        'planning.shift_label': ':employe, de :debut à :fin, :date, :type',
        'planning.moved': 'Déplacé : :employe :debut-:fin',
        'planning.view_day': 'Jour',
    }),
);
afterEach(() => {
    // Démonter retire aussi les écouteurs de fenêtre d'un glisser resté en cours.
    application?.unmount();
    conteneur?.remove();
    document.body.innerHTML = '';
});

describe('grille de planning (composant)', () => {
    it('affiche 7 colonnes et coupe la nuit à minuit en deux segments', async () => {
        await monter(() => null);

        expect(conteneur.querySelectorAll('.grille__colonne')).toHaveLength(7);
        // La nuit a commencé le dimanche, veille de la fenêtre : seule sa suite (lundi 00:00-06:00) se dessine.
        expect(blocs()).toHaveLength(2);
        expect(conteneur.querySelectorAll('.bloc--suite')).toHaveLength(1);
    });

    it('affiche le coût fourni par le serveur une seule fois (pas sur la suite d une nuit), avec le repère ajusté', async () => {
        definirLangue('fr', { 'planning.shift_label': ':employe', 'planning.cost_unknown': 'Aucun taux', 'planning.cost_adjusted': 'ajusté', 'planning.continued': 'suite' });
        const avecCout = donnees();
        avecCout.shifts[0] = { ...avecCout.shifts[0], cout: 10000, cout_ajuste: true, cout_libelle: '10 000 JPY' };
        avecCout.shifts[1] = { ...avecCout.shifts[1], cout: null, cout_ajuste: false, cout_libelle: null };
        await monter((url, options) => (options.method === 'GET' ? reponse(200, avecCout) : null));

        const couts = [...conteneur.querySelectorAll('.bloc__cout')].map((element) => element.textContent);

        // La nuit (Bob) a commencé la veille de la fenêtre : seule sa suite est dessinée, donc aucun coût en double.
        expect(couts).toEqual(['10 000 JPY (ajusté)']);
    });

    it('sans coût dans la réponse (pas de salaries.view), aucun coût n est dessiné', async () => {
        await monter(() => null);

        expect(conteneur.querySelectorAll('.bloc__cout')).toHaveLength(0);
    });

    it('affiche le total de coût de chaque jour sous son en-tête, seulement si le serveur le fournit', async () => {
        definirLangue('fr', { 'planning.shift_label': ':employe', 'planning.cost_total': 'Coût' });
        const avecTotaux = { ...donnees(), totaux_cout: { total: 10000, total_libelle: '10 000 JPY', sans_taux: 0, par_jour: { '2027-03-29': '10 000 JPY' }, par_employe: {} } };
        await monter((url, options) => (options.method === 'GET' ? reponse(200, avecTotaux) : null));

        expect([...conteneur.querySelectorAll('.grille__total')].map((element) => element.textContent.trim())).toEqual(['Coût : 10 000 JPY']);
    });

    it('sans totaux dans la réponse, aucun total n est dessiné', async () => {
        await monter(() => null);

        expect(conteneur.querySelectorAll('.grille__total')).toHaveLength(0);
    });

    it('affiche les absences fournies par le serveur sous le jour concerné, avec le nom de l employé', async () => {
        const absences = [{ user_id: 10, debut: '2027-03-30', fin: '2027-03-31', libelle: 'Congé', bloquante: true }];
        await monter((url, options) => (options.method === 'GET' ? reponse(200, { ...donnees(), absences }) : null));

        const entetes = [...conteneur.querySelectorAll('.grille__titre')];
        const textes = entetes.map((entete) => [...entete.querySelectorAll('.grille__absence')].map((li) => li.textContent));

        // Semaine du lundi 29 mars : mardi 30 et mercredi 31 seulement.
        expect(textes).toEqual([[], ['Ana : Congé'], ['Ana : Congé'], [], [], [], []]);
    });

    it('sans absence, aucun bloc d absence n est dessiné', async () => {
        await monter(() => null);

        expect(conteneur.querySelectorAll('.grille__absences')).toHaveLength(0);
    });

    it('en vue jour, l absence est sous la colonne de l employé concerné', async () => {
        const absences = [{ user_id: 11, debut: '2027-03-29', fin: '2027-03-29', libelle: 'Congé', bloquante: true }];
        await monter((url, options) => (options.method === 'GET' ? reponse(200, { ...donnees(), absences }) : null));

        [...conteneur.querySelectorAll('button')].find((bouton) => bouton.textContent === 'Jour')?.click();
        await attendre();

        const entetes = [...conteneur.querySelectorAll('.grille__titre')];
        expect(entetes.map((entete) => entete.querySelectorAll('.grille__absence').length)).toEqual([0, 1]);
        expect(entetes[1].textContent).toContain('Congé');
    });

    it('envoie les cookies et jetons attendus pour la lecture', async () => {
        await monter(() => null);

        const [url, options] = appel.mock.calls[0];
        expect(url).toContain('/d?');
        expect(url).toContain('debut=2027-03-29');
        expect(url).toContain('fin=2027-04-04');
        expect(options.headers.Accept).toBe('application/json');
        expect(options.headers['X-CSRF-TOKEN']).toBe('jeton');
    });

    it('pose positions et couleurs par propriétés personnalisées, jamais par attribut style en chaîne', async () => {
        await monter(() => null);

        const bloc = blocDe('Ana');
        expect(bloc.style.getPropertyValue('--k-top')).toBe('540');
        expect(bloc.style.getPropertyValue('--k-hauteur')).toBe('480');
        expect(bloc.style.getPropertyValue('--color-chip')).toBe('#112233');
    });

    it('flèche bas : déplace de 15 minutes en ne renvoyant que date, heures et employé', async () => {
        await monter((url, options) => {
            if (options.method === 'PATCH') {
                return reponse(200, { shift: { ...shiftJour, debut: '09:15', fin: '17:15' } });
            }
        });

        touche(blocDe('Ana'), 'ArrowDown');
        await attendre();

        const [[url, options]] = ecritures();
        expect(url).toBe('/s/1');
        expect(options.method).toBe('PATCH');
        expect(JSON.parse(options.body)).toEqual({ date: '2027-03-29', heure_debut: '09:15', heure_fin: '17:15', user_id: 10 });
        expect(blocDe('Ana').getAttribute('aria-label')).toContain('09:15');
        expect(conteneur.querySelector('[role="status"]').textContent).toContain('Déplacé : Ana 09:15-17:15');
    });

    it('flèche droite : passe au jour suivant ; flèche haut avec Maj : raccourcit la fin', async () => {
        await monter((url, options) => (options.method === 'PATCH' ? reponse(200, { shift: shiftJour }) : null));

        touche(blocDe('Ana'), 'ArrowRight');
        await attendre();
        touche(blocDe('Ana'), 'ArrowUp', { shiftKey: true });
        await attendre();

        const corps = ecritures().map(([, options]) => JSON.parse(options.body));
        expect(corps[0]).toMatchObject({ date: '2027-03-30', heure_debut: '09:00', heure_fin: '17:00' });
        expect(corps[1]).toMatchObject({ date: '2027-03-29', heure_debut: '09:00', heure_fin: '16:45' });
    });

    it('après un déplacement au clavier vers une autre colonne, le bloc déplacé garde le focus', async () => {
        await monter((url, options) => (options.method === 'PATCH' ? reponse(200, { shift: { ...shiftJour, date: '2027-03-30', fin_date: '2027-03-30' } }) : null));

        blocDe('Ana').focus();
        touche(blocDe('Ana'), 'ArrowRight');
        await attendre();

        const colonnes = [...conteneur.querySelectorAll('.grille__colonne')];
        expect(colonnes[1].contains(blocDe('Ana'))).toBe(true);
        expect(document.activeElement).toBe(blocDe('Ana'));
    });

    it('sans droit de modification, le clavier ne déplace rien', async () => {
        await monter(() => null, { creer: false, modifier: false, supprimer: false });

        touche(blocDe('Ana'), 'ArrowDown');
        await attendre();

        expect(ecritures()).toHaveLength(0);
    });

    it('un avertissement (409) demande confirmation puis renvoie avec confirmer', async () => {
        let essais = 0;
        await monter((url, options) => {
            if (options.method === 'PATCH') {
                essais++;

                return essais === 1
                    ? reponse(409, { confirmation_requise: true, avertissements: ['Indisponible ce jour-là'] })
                    : reponse(200, { shift: { ...shiftJour, date: '2027-03-30' } });
            }
        });

        touche(blocDe('Ana'), 'ArrowRight');
        await attendre();

        const dialogue = [...conteneur.querySelectorAll('dialog')].find((d) => d.textContent.includes('Indisponible ce jour-là'));
        expect(dialogue.hasAttribute('open')).toBe(true);
        expect(JSON.parse(ecritures()[0][1].body).confirmer).toBeUndefined();

        dialogue.querySelector('button').click();
        await attendre();

        expect(ecritures()).toHaveLength(2);
        expect(JSON.parse(ecritures()[1][1].body)).toMatchObject({ date: '2027-03-30', confirmer: true });
    });

    it('refuser la confirmation n\'écrit rien de plus', async () => {
        await monter((url, options) => (options.method === 'PATCH' ? reponse(409, { confirmation_requise: true, avertissements: ['Indisponible'] }) : null));

        touche(blocDe('Ana'), 'ArrowRight');
        await attendre();
        [...conteneur.querySelectorAll('dialog')].find((d) => d.textContent.includes('Indisponible')).querySelectorAll('button')[1].click();
        await attendre();

        expect(ecritures()).toHaveLength(1);
    });

    it('une erreur de validation du serveur est annoncée et laisse le shift en place', async () => {
        await monter((url, options) => (options.method === 'PATCH' ? reponse(422, { errors: { chevauchement: ['Déjà un shift sur ce créneau.'] } }) : null));

        touche(blocDe('Ana'), 'ArrowDown');
        await attendre();

        expect(conteneur.querySelector('.planning__erreur').textContent).toContain('Déjà un shift sur ce créneau.');
        expect(blocDe('Ana').getAttribute('aria-label')).toContain('09:00');
    });

    it('Entrée ouvre le shift dans un dialogue pré-rempli', async () => {
        await monter(() => null);

        touche(blocDe('Ana'), 'Enter');
        await attendre();

        const dialogue = conteneur.querySelector('dialog.dialogue[open]');
        expect(dialogue).not.toBeNull();
        expect(dialogue.querySelector('#planning-debut').value).toBe('09:00');
        expect(dialogue.querySelector('#planning-pause').value).toBe('30');
    });

    it('Entrée sur une colonne vide ouvre la création de ce jour', async () => {
        await monter(() => null);

        const colonne = conteneur.querySelectorAll('.grille__colonne')[2];
        colonne.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await attendre();

        expect(conteneur.querySelector('dialog.dialogue[open] #planning-date').value).toBe('2027-03-31');
    });

    it('le filtre employé s\'applique instantanément, sans bouton Filtrer', async () => {
        await monter(() => null);

        const filtre = conteneur.querySelector('#planning-filtre-employe');
        filtre.value = '11';
        filtre.dispatchEvent(new Event('change'));
        await attendre();

        expect(blocs().every((bloc) => bloc.getAttribute('aria-label').startsWith('Bob,'))).toBe(true);
        expect(conteneur.textContent).not.toContain('Filtrer');
    });

    it('la vue jour affiche une colonne par employé', async () => {
        await monter(() => null);

        [...conteneur.querySelectorAll('.planning__groupe button')].find((b) => b.textContent === 'Jour').click();
        await attendre();

        expect(conteneur.querySelectorAll('.grille__colonne')).toHaveLength(2);
    });

    describe('souris', () => {
        // jsdom ne fait pas de mise en page : 7 colonnes de 100 px de large, 40 px par heure, haut à 0.
        function simulerMiseEnPage() {
            conteneur.querySelectorAll('.grille__colonne').forEach((colonne, i) => {
                colonne.getBoundingClientRect = () => ({ left: i * 100, right: i * 100 + 100, top: 0, bottom: 960, width: 100, height: 960 });
            });
        }
        const souris = (cible, type, x, y) => cible.dispatchEvent(new MouseEvent(type, { clientX: x, clientY: y, button: 0, bubbles: true }));

        it("glisser un bloc de deux colonnes à droite et d'une heure vers le bas change jour et heure", async () => {
            await monter((url, options) => (options.method === 'PATCH' ? reponse(200, { shift: { ...shiftJour, date: '2027-03-31', debut: '10:00', fin_date: '2027-03-31', fin: '18:00' } }) : null));
            simulerMiseEnPage();

            souris(blocDe('Ana'), 'pointerdown', 50, 380);
            souris(window, 'pointermove', 250, 420);
            await attendre();
            expect(conteneur.querySelector('.bloc--fantome')).not.toBeNull();
            souris(window, 'pointerup', 250, 420);
            await attendre();

            expect(JSON.parse(ecritures()[0][1].body)).toEqual({ date: '2027-03-31', heure_debut: '10:00', heure_fin: '18:00', user_id: 10 });
        });

        it("un simple clic sur un bloc l'ouvre sans rien écrire", async () => {
            await monter(() => null);
            simulerMiseEnPage();

            souris(blocDe('Ana'), 'pointerdown', 50, 380);
            souris(window, 'pointerup', 50, 380);
            await attendre();

            expect(ecritures()).toHaveLength(0);
            expect(conteneur.querySelector('dialog.dialogue[open]')).not.toBeNull();
        });

        it('un toucher annulé (défilement) ne laisse pas un état qui ouvrirait le mauvais shift au geste suivant', async () => {
            await monter(() => null);
            simulerMiseEnPage();

            souris(blocDe('Ana'), 'pointerdown', 50, 380);
            window.dispatchEvent(new Event('pointercancel'));
            souris(blocDe('Bob'), 'pointerdown', 50, 20);
            souris(window, 'pointerup', 50, 20);
            await attendre();

            const dialogue = conteneur.querySelector('dialog.dialogue[open]');
            expect(dialogue.querySelector('#planning-employe').value).toBe('11');
        });

        it('la perte de focus de la fenêtre annule aussi le glisser', async () => {
            await monter(() => null);
            simulerMiseEnPage();

            souris(blocDe('Ana'), 'pointerdown', 50, 380);
            souris(window, 'pointermove', 250, 420);
            window.dispatchEvent(new Event('blur'));
            await attendre();

            expect(conteneur.querySelector('.bloc--fantome')).toBeNull();
            expect(ecritures()).toHaveLength(0);
        });

        it('Échap pendant un glisser annule sans rien envoyer', async () => {
            await monter(() => null);
            simulerMiseEnPage();

            souris(blocDe('Ana'), 'pointerdown', 50, 380);
            souris(window, 'pointermove', 250, 420);
            window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
            souris(window, 'pointerup', 250, 420);
            await attendre();

            expect(ecritures()).toHaveLength(0);
            expect(conteneur.querySelector('.bloc--fantome')).toBeNull();
        });

        it('sélectionner une zone vide ouvre la création sur ce créneau', async () => {
            await monter(() => null);
            simulerMiseEnPage();
            const colonne = conteneur.querySelectorAll('.grille__colonne')[3];

            // 12:00 -> 14:00 à 40 px par heure.
            souris(colonne, 'pointerdown', 350, 480);
            souris(window, 'pointermove', 350, 560);
            await attendre();
            expect(conteneur.querySelector('.selection')).not.toBeNull();
            souris(window, 'pointerup', 350, 560);
            await attendre();

            const dialogue = conteneur.querySelector('dialog.dialogue[open]');
            expect(dialogue.querySelector('#planning-date').value).toBe('2027-04-01');
            expect(dialogue.querySelector('#planning-debut').value).toBe('12:00');
            expect(dialogue.querySelector('#planning-fin').value).toBe('14:00');
        });

        it('un clic sans glisser sur une zone vide ne crée rien', async () => {
            await monter(() => null);
            simulerMiseEnPage();
            const colonne = conteneur.querySelectorAll('.grille__colonne')[3];

            souris(colonne, 'pointerdown', 350, 480);
            souris(window, 'pointerup', 350, 480);
            await attendre();

            expect(conteneur.querySelector('dialog.dialogue[open]')).toBeNull();
        });

        it('sans droit de création, la zone vide ne répond pas', async () => {
            await monter(() => null, { creer: false, modifier: false, supprimer: false });
            simulerMiseEnPage();
            const colonne = conteneur.querySelectorAll('.grille__colonne')[3];

            souris(colonne, 'pointerdown', 350, 480);
            souris(window, 'pointermove', 350, 560);
            await attendre();

            expect(conteneur.querySelector('.selection')).toBeNull();
        });
    });
});
