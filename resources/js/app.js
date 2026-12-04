import { installerConfirmation } from './confirm.js';
import { enregistrerServiceWorker } from './pwa.js';

installerConfirmation(document);

// PWA : le service worker (cache de l'app shell, page hors ligne) est enregistré une fois la page chargée.
window.addEventListener('load', () => enregistrerServiceWorker(document, navigator));

// Bascule de thème : l'attribut data-theme de <html> prime sur prefers-color-scheme.
// Le choix est mémorisé dans le navigateur (aucune donnée envoyée au serveur).
const CLE = 'kintai-theme';
const racine = document.documentElement;

try {
    const memorise = localStorage.getItem(CLE);
    if (memorise === 'light' || memorise === 'dark') {
        racine.dataset.theme = memorise;
    }
} catch {
    // Stockage indisponible (navigation privée stricte) : on reste sur le thème du système.
}

function themeEffectif() {
    if (racine.dataset.theme === 'light' || racine.dataset.theme === 'dark') {
        return racine.dataset.theme;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

document.addEventListener('click', (evenement) => {
    if (!(evenement.target instanceof Element) || !evenement.target.closest('[data-theme-toggle]')) {
        return;
    }

    const suivant = themeEffectif() === 'dark' ? 'light' : 'dark';
    racine.dataset.theme = suivant;

    try {
        localStorage.setItem(CLE, suivant);
    } catch {
        // Voir plus haut : le thème reste appliqué pour la page courante.
    }
});

// Pastilles de couleur (types de shift) : la CSP interdit l'attribut style, mais pas l'écriture d'une
// propriété CSS via le CSSOM. On copie data-couleur (#RRGGBB validé côté serveur) dans --color-chip,
// au chargement et après chaque rendu Livewire.
const MOTIF_COULEUR = /^#[0-9a-f]{6}$/i;

function appliquerCouleurs(portee) {
    portee.querySelectorAll('[data-couleur]').forEach((element) => {
        const couleur = element.dataset.couleur ?? '';
        if (MOTIF_COULEUR.test(couleur)) {
            element.style.setProperty('--color-chip', couleur);
        }
    });
}

appliquerCouleurs(document);
new MutationObserver(() => appliquerCouleurs(document)).observe(document.documentElement, {
    childList: true,
    subtree: true,
});

// Filtres instantanés (sans bouton « Filtrer ») : un formulaire marqué data-auto-submit se soumet à chaque changement.
document.addEventListener('change', (evenement) => {
    const formulaire = evenement.target instanceof Element ? evenement.target.closest('form[data-auto-submit]') : null;

    if (formulaire instanceof HTMLFormElement) {
        formulaire.requestSubmit();
    }
});

// Impression : un bouton [data-print] ouvre la boîte d'impression ; la page d'impression du planning la déclenche
// d'elle-même au chargement quand elle porte data-autoprint (jamais d'onclick : la CSP l'interdit).
document.addEventListener('click', (evenement) => {
    if (evenement.target instanceof Element && evenement.target.closest('[data-print]')) {
        window.print();
    }
});

if (document.body.dataset.autoprint !== undefined) {
    window.addEventListener('load', () => window.print());
}

// Grille de planning (îlot Vue) : le code n'est chargé que sur la page qui la porte.
const racinePlanning = document.querySelector('[data-planning]');

if (racinePlanning instanceof HTMLElement) {
    import('./planning/main.js').then((module) => module.monter(racinePlanning));
}
