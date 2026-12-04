// Confirmation avant action : un bouton, un lien ou un formulaire portant data-confirm="message" demande
// confirmation (window.confirm) ; si l'utilisateur refuse, l'action est annulée. Aucun script inline (CSP).

/**
 * @param {Document} document
 * @param {(message: string) => boolean} demander
 */
export function installerConfirmation(document, demander = (message) => window.confirm(message)) {
    function refuse(element) {
        return !demander(element.getAttribute('data-confirm') ?? '');
    }

    // Phase de capture : avant les gestionnaires Livewire (wire:click) qui se lient en phase de bulle.
    document.addEventListener(
        'click',
        (evenement) => {
            const cible = evenement.target instanceof Element ? evenement.target.closest('[data-confirm]') : null;

            // Un formulaire portant l'attribut est géré par son événement submit.
            if (cible === null || cible instanceof HTMLFormElement) {
                return;
            }

            if (refuse(cible)) {
                evenement.preventDefault();
                evenement.stopImmediatePropagation();
            }
        },
        true,
    );

    document.addEventListener(
        'submit',
        (evenement) => {
            const formulaire = evenement.target;

            if (formulaire instanceof HTMLFormElement && formulaire.hasAttribute('data-confirm') && refuse(formulaire)) {
                evenement.preventDefault();
                evenement.stopImmediatePropagation();
            }
        },
        true,
    );
}
