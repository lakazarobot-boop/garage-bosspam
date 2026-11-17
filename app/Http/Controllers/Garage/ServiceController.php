<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Enums\ModeConfirmation;
use App\Enums\TypePrix;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ServiceRequest;
use App\Models\Service;
use App\Support\Format;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Services du garage (cahier M9). Toutes les routes exigent le droit « Services et prix ».
 * Un service ne se supprime pas : il se désactive (les rendez-vous passés le gardent).
 */
class ServiceController extends Controller
{
    public function index(): View
    {
        return view('garage.services.index', ['services' => Service::query()->ordonnes()->get()]);
    }

    public function create(): View
    {
        return view('garage.services.create', ['service' => new Service([
            'duration_minutes' => 60,
            'buffer_minutes' => 30,
            'price_type' => TypePrix::Fixe,
            'show_price' => true,
            'approval_mode' => ModeConfirmation::Automatique,
        ])]);
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        $service = Service::create($request->donnees());
        Journal::consigner($request->user('garage'), ActionJournal::ServiceCree, $service, ['nom' => $service->name]);

        return redirect()->route('garage.services')->with('statut', 'Service « '.$service->name.' » créé.');
    }

    public function edit(Service $service): View
    {
        return view('garage.services.edit', compact('service'));
    }

    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        $avant = $service->replicate();
        $service->fill($request->donnees());
        $champs = array_keys($service->getDirty());

        if ($champs === []) {
            return redirect()->route('garage.services.edit', $service)->with('statut', 'Aucun changement à enregistrer.');
        }

        $service->save();

        Journal::consigner($request->user('garage'), ActionJournal::ServiceModifie, $service, [
            'nom' => $service->name,
            'champs' => array_map(fn ($champ) => ServiceRequest::LIBELLES[$champ] ?? $champ, $champs),
            'valeurs' => self::valeursChangees($avant, $service, $champs),
        ]);

        return redirect()->route('garage.services')->with('statut', 'Service « '.$service->name.' » enregistré.');
    }

    /** Monter ou descendre d'un rang : l'ordre est celui que verront les clients. */
    public function deplacer(Request $request, Service $service, string $sens): RedirectResponse
    {
        DB::transaction(function () use ($service, $sens) {
            // Identifiants typés : en production, MySQL peut les rendre en chaînes (leçon Nethairu).
            $ordre = array_map('intval', Service::query()->ordonnes()->lockForUpdate()->pluck('id')->all());
            $i = array_search((int) $service->id, $ordre, true);
            $j = $sens === 'monter' ? $i - 1 : $i + 1;

            if ($i === false || ! isset($ordre[$j])) {
                return;
            }

            // Échange, puis rangs renumérotés de 1 à n : deux services n'ont jamais le même.
            [$ordre[$i], $ordre[$j]] = [$ordre[$j], $ordre[$i]];

            foreach ($ordre as $rang => $id) {
                Service::query()->whereKey($id)->update(['sort_order' => $rang + 1]);
            }
        });

        return redirect()->to(route('garage.services').'#service-'.$service->slug);
    }

    public function desactiver(Request $request, Service $service): RedirectResponse
    {
        if (! $service->is_active) {
            return back();
        }

        $service->forceFill(['is_active' => false])->save();
        Journal::consigner($request->user('garage'), ActionJournal::ServiceDesactive, $service, ['nom' => $service->name]);

        return redirect()->route('garage.services')
            ->with('statut', 'Service « '.$service->name.' » désactivé : il n\'est plus proposé aux clients. Les rendez-vous déjà pris le gardent.');
    }

    public function reactiver(Request $request, Service $service): RedirectResponse
    {
        if ($service->is_active) {
            return back();
        }

        $service->forceFill(['is_active' => true])->save();
        Journal::consigner($request->user('garage'), ActionJournal::ServiceReactive, $service, ['nom' => $service->name]);

        return redirect()->route('garage.services')->with('statut', 'Service « '.$service->name.' » réactivé.');
    }

    /**
     * Valeurs avant → après, lisibles. Un service ne contient aucun renseignement personnel : le journal peut
     * garder les montants et les durées (utile pour savoir qui a changé un prix). Les textes libres, non.
     *
     * @param  list<string>  $champs
     * @return array<string, string>
     */
    private static function valeursChangees(Service $avant, Service $apres, array $champs): array
    {
        $lisible = fn (Service $s, string $champ): ?string => match ($champ) {
            'name' => $s->name,
            'duration_minutes' => Format::duree($s->duration_minutes),
            'buffer_minutes' => Format::duree($s->buffer_minutes),
            'price_type' => $s->price_type->libelle(),
            'price_cents' => $s->price_cents === null ? 'aucun' : Format::montant($s->price_cents),
            'show_price' => $s->show_price ? 'affiché' : 'masqué',
            'approval_mode' => $s->approval_mode->libelle(),
            'suspended_until' => $s->suspended_until ? 'jusqu\'au '.Format::date($s->suspended_until) : 'aucune',
            default => null,
        };

        $valeurs = [];

        foreach ($champs as $champ) {
            $avantTexte = $lisible($avant, $champ);

            if ($avantTexte !== null) {
                $valeurs[ServiceRequest::LIBELLES[$champ]] = $avantTexte.' → '.$lisible($apres, $champ);
            }
        }

        return $valeurs;
    }
}
