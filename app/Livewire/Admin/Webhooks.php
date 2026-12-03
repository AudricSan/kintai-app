<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AutorisePermissions;
use App\Models\WebhookEndpoint;
use App\Webhooks\CibleWebhook;
use App\Webhooks\Evenements;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Écran « Webhooks » (rôle global avec `admin.webhooks`) : points de terminaison, événements abonnés, activation,
 * suppression, état des dernières livraisons. Le secret de signature n'est montré qu'à la création (effacé à
 * l'action suivante) ; il est chiffré en base. L'adresse est contrôlée comme à l'envoi (SSRF en SaaS).
 */
class Webhooks extends Component
{
    use AutorisePermissions;

    private const MAX_POINTS = 20;

    public string $nom = '';

    public string $url = '';

    /** @var list<string> */
    public array $evenements = [];

    #[Locked]
    public string $secretClair = '';

    public function mount(): void
    {
        $this->autoriser('admin.webhooks');
    }

    public function creer(CibleWebhook $cible, Evenements $catalogue): void
    {
        $this->autoriser('admin.webhooks');
        $this->secretClair = '';

        $this->validate([
            'nom' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:500'],
            'evenements' => ['required', 'array', 'min:1'],
            'evenements.*' => ['string'],
        ]);

        if (($erreur = $cible->erreur($this->url)) !== null) {
            $this->addError('url', __($erreur));

            return;
        }

        $connus = [...$catalogue->tous(), '*'];

        if (array_diff($this->evenements, $connus) !== []) {
            $this->addError('evenements', __('webhooks.error_events'));

            return;
        }

        if (WebhookEndpoint::query()->count() >= self::MAX_POINTS) {
            $this->addError('nom', __('webhooks.error_too_many'));

            return;
        }

        $secret = 'whsec_'.Str::random(40);
        WebhookEndpoint::query()->create([
            'nom' => trim($this->nom),
            'url' => trim($this->url),
            'secret' => $secret,
            'evenements' => in_array('*', $this->evenements, true) ? ['*'] : $this->evenements,
            'actif' => true,
        ]);

        $this->secretClair = $secret;
        $this->reset('nom', 'url', 'evenements');
    }

    public function basculer(int $id): void
    {
        $this->autoriser('admin.webhooks');
        $this->secretClair = '';

        $point = WebhookEndpoint::query()->findOrFail($id);
        $point->forceFill(['actif' => ! $point->actif])->save();
    }

    public function supprimer(int $id): void
    {
        $this->autoriser('admin.webhooks');
        $this->secretClair = '';

        $point = WebhookEndpoint::query()->findOrFail($id);
        $point->livraisons()->delete();
        $point->delete();
    }

    public function masquer(): void
    {
        $this->autoriser('admin.webhooks');
        $this->secretClair = '';
    }

    public function render(Evenements $catalogue): View
    {
        $this->autoriser('admin.webhooks');

        return view('livewire.admin.webhooks', [
            'points' => WebhookEndpoint::query()->with(['livraisons' => fn ($q) => $q->limit(5)])->orderBy('id')->get(),
            'catalogue' => $catalogue->tous(),
        ])->layout('layouts.app', ['titre' => __('webhooks.title')]);
    }
}
