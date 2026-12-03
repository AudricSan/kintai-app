<?php

declare(strict_types=1);

namespace App\Licence;

/**
 * Actions sur la licence : activer une clé, revalider, oublier. Seul point d'écriture de l'état de licence.
 *
 * - Un refus explicite du serveur (`valid: false`) retire les droits (jeton effacé, motif gardé) ; une
 *   activation refusée ne touche jamais à la licence déjà en place.
 * - Serveur injoignable, clé produit refusée, réponse sans jeton ou jeton qui ne se vérifie pas : le dernier
 *   jeton valide est gardé (mode dégradé), jamais retiré. Jamais de blocage des données.
 */
class ActionsLicence
{
    public function __construct(
        private readonly Licence $licence,
        private readonly LicenceClient $client,
        private readonly ReglagesCentraux $reglages,
    ) {}

    /** Active une clé pour cette installation (prend un siège côté serveur). */
    public function activer(string $cle): ReponseLicence
    {
        $cle = trim($cle);

        return $this->appliquer($this->client->activer($cle, $this->licence->instanceId(), $this->libelleInstance()), $cle);
    }

    /** Revalide la licence en place (tâche planifiée ou bouton). Sans clé : rien à faire. */
    public function verifier(): ?ReponseLicence
    {
        if ($this->licence->cle() === '') {
            return null;
        }

        return $this->appliquer($this->client->valider($this->licence->cle(), $this->licence->instanceId()), null);
    }

    /** Libère le siège côté serveur (au mieux) puis oublie la licence : retour au palier gratuit. */
    public function oublier(): void
    {
        if ($this->licence->cle() !== '') {
            $this->client->desactiver($this->licence->cle(), $this->licence->instanceId());
        }

        foreach (['licence.cle', 'licence.jeton', 'licence.refus', 'licence.derniere_erreur', 'licence.valide_le'] as $cle) {
            $this->reglages->oublier($cle);
        }
    }

    private function appliquer(ReponseLicence $reponse, ?string $nouvelleCle): ReponseLicence
    {
        // Un jeton absent ou qui ne se vérifie pas (clé du serveur cassée...) n'est pas un refus du serveur.
        if ($reponse->estValide() && ! $this->jetonValable((string) $reponse->jeton)) {
            $reponse = new ReponseLicence(ReponseLicence::INJOIGNABLE, 'invalid_token', null, $reponse->statutHttp);
        }

        if ($reponse->estValide()) {
            $valeurs = [
                'licence.jeton' => (string) $reponse->jeton,
                'licence.valide_le' => now()->toIso8601String(),
            ];

            if ($nouvelleCle !== null) {
                $valeurs['licence.cle'] = $nouvelleCle;
            }

            $this->reglages->definirPlusieurs($valeurs);
            $this->reglages->oublier('licence.refus');
            $this->reglages->oublier('licence.derniere_erreur');

            return $reponse;
        }

        if ($reponse->estRefusee()) {
            if ($nouvelleCle === null) {
                $this->reglages->oublier('licence.jeton');
                $this->reglages->oublier('licence.derniere_erreur');
                $this->reglages->definir('licence.refus', (string) $reponse->erreur);
            }

            return $reponse;
        }

        // Injoignable ou rejetée : on garde le jeton, on note seulement le mode dégradé et sa cause.
        if ($nouvelleCle === null && $this->licence->cle() !== '') {
            $this->reglages->definir(
                'licence.derniere_erreur',
                $reponse->cleProduitRefusee() ? LicenceEtat::DIAGNOSTIC_CLE_PRODUIT_REFUSEE : LicenceEtat::DIAGNOSTIC_INJOIGNABLE,
            );
        }

        return $reponse;
    }

    private function jetonValable(string $jeton): bool
    {
        return $this->licence->verifierJeton($jeton)['claims'] !== null;
    }

    private function libelleInstance(): string
    {
        $hote = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($hote) && $hote !== '' ? $hote : (string) config('app.name');
    }
}
