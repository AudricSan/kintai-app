// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { enregistrerServiceWorker } from './pwa.js';

function page(adresse) {
    document.head.innerHTML = adresse === null ? '' : `<meta name="kintai-sw" content="${adresse}">`;

    return document;
}

describe('enregistrerServiceWorker', () => {
    it("enregistre l'adresse déclarée par le layout, à la racine", async () => {
        const register = vi.fn().mockResolvedValue({ scope: '/' });

        const resultat = await enregistrerServiceWorker(page('/sw.js'), { serviceWorker: { register } });

        expect(register).toHaveBeenCalledWith('/sw.js', { scope: '/' });
        expect(resultat).toEqual({ scope: '/' });
    });

    it('ne fait rien sans balise ou sans prise en charge', async () => {
        const register = vi.fn();

        expect(await enregistrerServiceWorker(page(null), { serviceWorker: { register } })).toBeNull();
        expect(await enregistrerServiceWorker(page('/sw.js'), {})).toBeNull();
        expect(register).not.toHaveBeenCalled();
    });

    it("avale l'échec d'enregistrement (la page doit continuer à fonctionner)", async () => {
        const register = vi.fn().mockRejectedValue(new Error('refusé'));

        expect(await enregistrerServiceWorker(page('/sw.js'), { serviceWorker: { register } })).toBeNull();
    });
});
