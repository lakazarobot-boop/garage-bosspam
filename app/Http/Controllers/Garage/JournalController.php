<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Journal d'activité (cahier M11) : propriétaire seulement. Gardé 12 mois (cahier § 7.1).
 */
class JournalController extends Controller
{
    public const CATEGORIES = ['clients' => 'Clients', 'demandes' => 'Demandes', 'services' => 'Services', 'parametres' => 'Paramètres', 'equipe' => 'Équipe'];

    public function index(Request $request): View
    {
        $categorie = array_key_exists((string) $request->query('categorie'), self::CATEGORIES) ? $request->query('categorie') : null;
        $personnes = User::query()->orderBy('name')->get(['id', 'ref', 'name']);
        $personne = $personnes->firstWhere('ref', (string) $request->query('personne'));

        $entrees = ActivityLog::query()
            ->with(['auteur', 'sujet'])
            ->when($categorie, fn ($q) => $q->whereIn('action', array_map(
                fn (ActionJournal $action) => $action->value,
                ActionJournal::deLaCategorie($categorie),
            )))
            ->when($personne, fn ($q) => $q->where('user_id', $personne->id))
            ->latest('created_at')->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('garage.journal.index', [
            'entrees' => $entrees,
            'categorie' => $categorie,
            'personnes' => $personnes,
            'personne' => $personne,
            'categories' => self::CATEGORIES,
        ]);
    }
}
