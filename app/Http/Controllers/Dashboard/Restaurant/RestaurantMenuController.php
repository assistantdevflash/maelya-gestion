<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Institut;
use App\Models\Prestation;
use App\Models\RestaurantCommandeLigne;
use App\Scopes\InstitutScope;
use App\Support\FragmentPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Menu du restaurant : les sections de carte (entrées, plats, boissons…) sont
 * des catégories de prestation, les plats sont des prestations.
 *
 * On réutilise ainsi le catalogue existant : la caisse, l'historique et les
 * rapports connaissent déjà ces objets.
 */
class RestaurantMenuController extends Controller
{
    public const SECTIONS_DEFAUT = ['Entrées', 'Plats', 'Grillades', 'Boissons', 'Desserts'];

    public const MODULE = 'restaurant';

    public function index()
    {
        return view('dashboard.restaurant.menu', self::donnees());
    }

    /**
     * Variables de l'écran Menu (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(): array
    {
        $sections = CategoriePrestation::query()
            ->duModule(self::MODULE)
            ->with(['prestations' => fn ($q) => $q->orderBy('nom')])
            ->orderBy('ordre')
            ->orderBy('nom')
            ->get();

        // Aucune section marquée : la carte est « non cadrée ». On affiche tout
        // le catalogue (comme avant la mise à jour) et on invite à rattacher
        // les bonnes sections — un plat reste donc toujours créable.
        $carteCadree = $sections->isNotEmpty();

        if (! $carteCadree) {
            $sections = CategoriePrestation::query()
                ->with(['prestations' => fn ($q) => $q->orderBy('nom')])
                ->orderBy('ordre')
                ->orderBy('nom')
                ->get();
        }

        // Sections du catalogue qui ne sont pas encore rattachées à la carte :
        // on les propose au rattachement plutôt que d'en créer des doublons.
        $sectionsDisponibles = CategoriePrestation::query()
            ->where(fn ($q) => $q->whereNull('module_metier')->orWhere('module_metier', '!=', self::MODULE))
            ->orderBy('nom')
            ->get(['id', 'nom', 'module_metier']);

        // État de la boutique en ligne : sans elle, un plat marqué « En ligne »
        // ne sera vu par personne. On informe sans bloquer le réglage.
        $institut = Institut::find(Auth::user()->currentInstitutId());
        $boutiquePrete = $institut ? $institut->boutiqueAccessible() : false;

        $platsEnLigne = Prestation::query()
            ->whereHas('categorie', fn ($q) => $q->withoutGlobalScope(InstitutScope::class)
                ->where('categories_prestations.module_metier', self::MODULE))
            ->where('visible_boutique', true)
            ->count();

        // Fiche de menu publique (§3.12) : le QR code de l'écran Menu.
        $menuUrl = $institut ? route('public.menu', $institut->slug) : null;

        return compact(
            'sections', 'sectionsDisponibles', 'carteCadree', 'boutiquePrete', 'platsEnLigne', 'menuUrl', 'institut'
        );
    }

    /** Fragment de l'écran Menu (AJAX) ou redirection + flash. */
    private function repondre(Request $request, string $message, ?string $cibleId = null, string $type = 'plat', string $etat = 'modifiee'): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.restaurant._menu',
            self::donnees(),
            $message,
            $cibleId ? FragmentPage::cible($type, $cibleId, $etat) : null
        ));
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    private function refuser(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        return $request->expectsJson()
            ? FragmentPage::refus($message)
            : back()->with('error', $message);
    }

    public function storePlat(Request $request)
    {
        $data = $this->validerPlat($request);

        $this->verifierSection($data['categorie_id']);

        $plat = Prestation::create([
            'categorie_id' => $data['categorie_id'],
            'nom' => $data['nom'],
            'prix' => max(0, (int) $data['prix']),
            'prix_boutique' => $data['prix_boutique'] ?? null,
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
            'photo' => $this->enregistrerPhoto($request, null),
            'actif' => true,
            'visible_boutique' => $request->boolean('visible_boutique'),
            'menu_du_jour' => $request->boolean('menu_du_jour'),
        ]);

        $this->purgerCacheCaisse();

        return $this->repondre($request, 'Plat ajouté au menu.', $plat->id, 'plat', 'nouvelle');
    }

    public function updatePlat(Request $request, Prestation $plat)
    {
        $data = $this->validerPlat($request);

        $this->verifierSection($data['categorie_id']);

        $plat->update([
            'categorie_id' => $data['categorie_id'],
            'nom' => $data['nom'],
            'prix' => max(0, (int) $data['prix']),
            'prix_boutique' => $data['prix_boutique'] ?? null,
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
            'photo' => $this->enregistrerPhoto($request, $plat->photo),
            'visible_boutique' => $request->boolean('visible_boutique'),
            'menu_du_jour' => $request->boolean('menu_du_jour'),
        ]);

        $this->purgerCacheCaisse();

        return $this->repondre($request, 'Plat mis à jour.', $plat->id);
    }

    /** Publie ou retire un plat de la boutique en ligne (§3.11). */
    public function toggleEnLigne(Request $request, Prestation $plat)
    {
        $plat->update(['visible_boutique' => ! $plat->visible_boutique]);
        $this->purgerCacheCaisse();

        return $this->repondre(
            $request,
            $plat->visible_boutique
                ? '« '.$plat->nom.' » est proposé sur la boutique en ligne.'
                : '« '.$plat->nom.' » n\'est plus proposé en ligne.',
            $plat->id
        );
    }

    /**
     * Coche ou décoche un plat au menu du jour (§3.13).
     *
     * Appelée en AJAX par l'étoile de l'écran Menu (réponse JSON, sans
     * rechargement) ; un appel classique retombe sur un retour arrière.
     */
    public function toggleMenuDuJour(Request $request, Prestation $plat)
    {
        $plat->update(['menu_du_jour' => ! $plat->menu_du_jour]);

        $message = $plat->menu_du_jour
            ? '« '.$plat->nom.' » est au menu du jour.'
            : '« '.$plat->nom.' » n\'est plus au menu du jour.';

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'menu_du_jour' => (bool) $plat->menu_du_jour,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Active ou désactive un plat.
     *
     * Appelée en AJAX par le bouton ⏸ / ▶ de l'écran Menu (réponse JSON, sans
     * rechargement) ; un appel classique retombe sur un retour arrière.
     */
    public function togglePlat(Request $request, Prestation $plat)
    {
        $plat->update(['actif' => ! $plat->actif]);
        $this->purgerCacheCaisse();

        $message = $plat->actif ? 'Plat activé.' : 'Plat désactivé.';

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'actif' => (bool) $plat->actif,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroyPlat(Request $request, Prestation $plat)
    {
        // Un plat déjà commandé doit rester lisible : la ligne de commande
        // conserve son libellé et son prix, mais on préfère la désactivation.
        $utilise = RestaurantCommandeLigne::query()
            ->where('prestation_id', $plat->id)
            ->exists();

        if ($utilise) {
            return $this->refuser($request, 'Ce plat a déjà été commandé : désactivez-le plutôt que de le supprimer.');
        }

        $id = $plat->id;
        $this->supprimerFichierPhoto($plat->photo);
        $plat->delete();
        $this->purgerCacheCaisse();

        return $this->repondre($request, 'Plat supprimé.', $id);
    }

    public function storeSection(Request $request)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('categories_prestations', 'nom')->where('institut_id', $institutId),
            ],
        ], [
            'nom.unique' => 'Cette section existe déjà.',
        ]);

        $section = CategoriePrestation::create([
            'nom' => $data['nom'],
            'module_metier' => self::MODULE,
            'ordre' => (int) CategoriePrestation::query()->max('ordre') + 1,
        ]);

        return $this->repondre($request, 'Section ajoutée.', $section->id, 'section', 'nouvelle');
    }

    /** Rattache une catégorie existante à la carte du restaurant. */
    public function rattacherSection(Request $request)
    {
        $data = $request->validate([
            'categorie_id' => ['required', 'uuid'],
        ], [
            'categorie_id.required' => 'Choisissez une section à rattacher.',
        ]);

        $section = CategoriePrestation::query()->find($data['categorie_id']);

        if (! $section) {
            return $this->refuser($request, 'Cette section est introuvable.');
        }

        $section->update(['module_metier' => self::MODULE]);

        return $this->repondre($request, '« '.$section->nom.' » fait maintenant partie de la carte.', $section->id, 'section');
    }

    /** Retire une section de la carte sans toucher à la catégorie ni aux plats. */
    public function detacherSection(Request $request, CategoriePrestation $section)
    {
        $section->update(['module_metier' => null]);

        return $this->repondre($request, '« '.$section->nom.' » a été retirée de la carte.', $section->id, 'section');
    }

    public function updateSection(Request $request, CategoriePrestation $section)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('categories_prestations', 'nom')
                    ->where('institut_id', $institutId)
                    ->ignore($section->id),
            ],
        ], [
            'nom.unique' => 'Cette section existe déjà.',
        ]);

        $section->update(['nom' => $data['nom']]);

        return $this->repondre($request, 'Section renommée.', $section->id, 'section');
    }

    public function destroySection(Request $request, CategoriePrestation $section)
    {
        if ($section->prestations()->exists()) {
            return $this->refuser($request, 'Cette section contient des plats : déplacez-les ou supprimez-les d\'abord.');
        }

        $id = $section->id;
        $section->delete();

        return $this->repondre($request, 'Section supprimée.', $id, 'section');
    }

    /** Crée les sections standard d'un menu, sans doublon. */
    public function sectionsParDefaut(Request $request)
    {
        $existantes = CategoriePrestation::query()->pluck('nom')->map(fn ($n) => Str::lower($n))->all();
        $creees = 0;

        foreach (self::SECTIONS_DEFAUT as $index => $nom) {
            if (in_array(Str::lower($nom), $existantes, true)) {
                continue;
            }

            CategoriePrestation::create(['nom' => $nom, 'module_metier' => self::MODULE, 'ordre' => $index + 1]);
            $creees++;
        }

        return $this->repondre(
            $request,
            $creees > 0 ? $creees.' section(s) créée(s).' : 'Les sections standard existent déjà.'
        );
    }

    /**
     * Règles communes de création / mise à jour d'un plat : désignation, prix,
     * section, description et visuel (fichier ou adresse).
     */
    private function validerPlat(Request $request): array
    {
        return $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'categorie_id' => ['required', 'uuid'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'max:5120'],
            'photo_url' => ['nullable', 'url:http,https', 'max:2048'],
            'supprimer_photo' => ['nullable', 'boolean'],
            'prix_boutique' => ['nullable', 'integer', 'min:0'],
            'visible_boutique' => ['nullable', 'boolean'],
            'menu_du_jour' => ['nullable', 'boolean'],
        ], [
            'photo.image' => 'La photo doit être une image (JPG, PNG, WEBP…).',
            'photo.max' => 'La photo ne doit pas dépasser 5 Mo.',
            'photo_url.url' => 'L\'adresse de l\'image doit commencer par http:// ou https://.',
        ]);
    }

    /**
     * Applique le visuel du plat : fichier téléversé, adresse saisie, ou
     * suppression demandée. L'ancien fichier est effacé à chaque changement
     * pour ne pas laisser d'orphelins sur le disque.
     */
    private function enregistrerPhoto(Request $request, ?string $ancienne): ?string
    {
        if ($request->hasFile('photo')) {
            $nouvelle = $request->file('photo')->store('plats', 'public');
            $this->supprimerFichierPhoto($ancienne);

            return $nouvelle;
        }

        if (filled($request->input('photo_url'))) {
            $this->supprimerFichierPhoto($ancienne);

            return trim((string) $request->input('photo_url'));
        }

        if ($request->boolean('supprimer_photo')) {
            $this->supprimerFichierPhoto($ancienne);

            return null;
        }

        return $ancienne;
    }

    private function supprimerFichierPhoto(?string $photo): void
    {
        if (! $photo || preg_match('#^https?://#i', $photo) === 1) {
            return;
        }

        Storage::disk('public')->delete($photo);
    }

    /** Une section doit appartenir à l'établissement courant. */
    private function verifierSection(string $categorieId): void
    {
        $existe = CategoriePrestation::query()->where('id', $categorieId)->exists();

        if (! $existe) {
            abort(404);
        }
    }

    private function purgerCacheCaisse(): void
    {
        $institutId = Auth::user()->currentInstitutId();

        if ($institutId) {
            Cache::forget('caisse_catalog_'.$institutId);
        }
    }
}
