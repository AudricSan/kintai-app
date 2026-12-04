// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installerConfirmation } from './confirm.js';

const demander = vi.fn();
let installe = false;

beforeEach(() => {
    demander.mockReset();
    if (!installe) {
        installerConfirmation(document, (message) => demander(message));
        installe = true;
    }
});

function clic(element) {
    const evenement = new MouseEvent('click', { bubbles: true, cancelable: true });
    element.dispatchEvent(evenement);

    return evenement;
}

describe('data-confirm', () => {
    it("annule le clic quand l'utilisateur refuse", () => {
        document.body.innerHTML = '<button data-confirm="Supprimer ?"><span id="i">x</span></button>';
        demander.mockReturnValue(false);
        const gestionnaire = vi.fn();
        document.querySelector('button').addEventListener('click', gestionnaire);

        const evenement = clic(document.getElementById('i'));

        expect(demander).toHaveBeenCalledWith('Supprimer ?');
        expect(evenement.defaultPrevented).toBe(true);
        expect(gestionnaire).not.toHaveBeenCalled();
    });

    it("laisse passer le clic quand l'utilisateur accepte", () => {
        document.body.innerHTML = '<button data-confirm="Supprimer ?">x</button>';
        demander.mockReturnValue(true);

        expect(clic(document.querySelector('button')).defaultPrevented).toBe(false);
    });

    it('ne demande rien pour un élément sans data-confirm', () => {
        document.body.innerHTML = '<button>x</button>';

        clic(document.querySelector('button'));

        expect(demander).not.toHaveBeenCalled();
    });

    it('annule la soumission d\'un formulaire refusé, sans double confirmation du bouton', () => {
        document.body.innerHTML = '<form data-confirm="Sûr ?"><button type="submit">ok</button></form>';
        demander.mockReturnValue(false);
        const soumis = vi.fn((e) => e.preventDefault());
        document.querySelector('form').addEventListener('submit', soumis);

        // Le clic sur le bouton de soumission déclenche lui-même l'événement submit (comportement natif).
        clic(document.querySelector('button'));

        expect(demander).toHaveBeenCalledTimes(1);
        expect(soumis).not.toHaveBeenCalled();
    });

    it('laisse soumettre un formulaire confirmé', () => {
        document.body.innerHTML = '<form data-confirm="Sûr ?"></form>';
        demander.mockReturnValue(true);
        const soumis = vi.fn((e) => e.preventDefault());
        document.querySelector('form').addEventListener('submit', soumis);

        document.querySelector('form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

        expect(soumis).toHaveBeenCalledTimes(1);
    });
});
