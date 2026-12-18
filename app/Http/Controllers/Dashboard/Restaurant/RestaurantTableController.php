<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\RestaurantCommande;
use App\Models\RestaurantTable;
use App\Support\FragmentPage;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Salle : tables de l'établissement et leur occupation.
 *
 * L'occupation n'est jamais saisie : elle se déduit des commandes encore
 * ouvertes (en cours ou servies non payées).
 */
class RestaurantTableController extends Controller
{
    public function index()
    {
        return view('dashboard.restaurant.salle', self::donnees());
    }

    /**
     * Variables de la page « Salle » (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(): array
    {
        $tables = RestaurantTable::query()->ordonnees()->get();

        $commandesOuvertes = RestaurantCommande::query()
            ->ouvertes()
            ->whereNotNull('table_id')
            ->get()
            ->keyBy('table_id');

        $zones = $tables
            ->groupBy(fn (RestaurantTable $table) => $table->zone_label)
            ->map(fn ($groupe, $zone) => [
                'zone' => $zone,
                'tables' => $groupe,
            ])
            ->values();

        return compact('tables', 'commandesOuvertes', 'zones');
    }

    /** Fragment de la page Salle (AJAX) ou redirection + flash. */
    private function repondre(Request $request, string $message, ?string $tableId = null, string $etat = 'modifiee'): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.restaurant._salle',
            self::donnees(),
            $message,
            $tableId ? FragmentPage::cible('table', $tableId, $etat) : null
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:30'],
            'zone' => ['required', 'string', 'max:30'],
            'capacite' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $nom = $this->nomNormalise($data['nom']);
        $this->verifierNomLibre($nom);

        try {
            $table = RestaurantTable::create([
                'nom' => $nom,
                'zone' => $data['zone'],
                'capacite' => max(1, (int) ($data['capacite'] ?? 2)),
                'position' => (int) RestaurantTable::query()->max('position') + 1,
                'active' => true,
            ]);
        } catch (QueryException $e) {
            // Filet de sécurité : l'index unique est la seule garantie réelle.
            throw ValidationException::withMessages(['nom' => 'Une table porte déjà ce nom.']);
        }

        return $this->repondre($request, 'Table ajoutée à la salle.', $table->id, 'nouvelle');
    }

    public function update(Request $request, RestaurantTable $table)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:30'],
            'zone' => ['required', 'string', 'max:30'],
            'capacite' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $nom = $this->nomNormalise($data['nom']);
        $this->verifierNomLibre($nom, $table->id);

        try {
            $table->update([
                'nom' => $nom,
                'zone' => $data['zone'],
                'capacite' => max(1, (int) ($data['capacite'] ?? 2)),
            ]);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['nom' => 'Une table porte déjà ce nom.']);
        }

        return $this->repondre($request, 'Table mise à jour.', $table->id);
    }

    public function toggle(Request $request, RestaurantTable $table)
    {
        $table->update(['active' => ! $table->active]);

        return $this->repondre($request, $table->active ? 'Table activée.' : 'Table désactivée.', $table->id);
    }

    /**
     * Une table ne se supprime que si aucune commande n'y est rattachée :
     * sinon, on la désactive pour conserver l'historique du service.
     */
    public function destroy(Request $request, RestaurantTable $table)
    {
        if ($table->commandes()->exists()) {
            return $request->expectsJson() ? FragmentPage::refus('Cette table a déjà servi : désactivez-la plutôt que de la supprimer.') : back()->with('error', 'Cette table a déjà servi : désactivez-la plutôt que de la supprimer.');
        }

        $id = $table->id;
        $table->delete();

        return $this->repondre($request, 'Table supprimée.', $id);
    }

    /**
     * Les noms sont stockés en majuscules : la comparaison est ainsi identique
     * quel que soit le moteur de base (SQLite est sensible à la casse, MySQL
     * non) et « t1 » ne peut pas doubler « T1 ».
     */
    private function nomNormalise(string $nom): string
    {
        return Str::upper(trim($nom));
    }

    private function verifierNomLibre(string $nom, ?string $ignoreId = null): void
    {
        $existe = RestaurantTable::withTrashed()
            ->where('nom', $nom)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($existe) {
            throw ValidationException::withMessages(['nom' => 'Une table porte déjà ce nom.']);
        }
    }
}
