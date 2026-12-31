<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\Institut;
use App\Models\Parrainage;
use App\Models\User;
use App\Models\PlanAbonnement;
use App\Models\EtablissementType;
use App\Mail\BienvenueMaelya;
use App\Mail\CommercialNouveauFilleul;
use App\Mail\NouvelInstitutInscrit;
use App\Services\GeolocalisationPaysService;
use App\Support\PaysAfriqueOuest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;

class InscriptionController extends Controller
{
    public function index()
    {
        $etablissementTypes = EtablissementType::actifs()->ordered()->get();
        $paysIndicatifs = PaysAfriqueOuest::PAYS;
        $paysDefaut = PaysAfriqueOuest::PAYS_DEFAUT;
        return view('auth.inscription', compact('etablissementTypes', 'paysIndicatifs', 'paysDefaut'));
    }

    /**
     * Pays du visiteur déduit de son adresse IP (présélection du champ
     * « Pays » sur le formulaire d'inscription). Renvoie `null` quand le pays
     * n'a pas pu être déterminé : le formulaire garde alors son pays par défaut.
     */
    public function paysDepuisIp(Request $request, GeolocalisationPaysService $geolocalisation): JsonResponse
    {
        return response()->json([
            'pays' => $geolocalisation->paysDepuisIp($request->ip()),
        ]);
    }

    /**
     * Vérification en direct du nom d'établissement (étape 1 de l'inscription).
     *
     * Appelée quand le visiteur clique sur « Étape suivante » : la même règle
     * qu'à l'enregistrement est appliquée et l'étape 2 reste bloquée tant que
     * le nom n'est pas acceptable. Le serveur reste seul juge.
     */
    public function verifierNom(Request $request): JsonResponse
    {
        $nom = trim((string) $request->input('nom', ''));
        $type = (string) $request->input('type_institut', '');

        $libelleType = $type !== '' ? EtablissementType::libellePour($type) : null;
        $raison = \App\Support\NomEtablissement::raisonRejet($nom, $libelleType);

        return response()->json([
            'ok' => $raison === null,
            'message' => $raison,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'nom_institut' => [
                'required', 'string', 'min:2', 'max:100',
                new \App\Rules\NomEtablissementValide(EtablissementType::libellePour($request->type_institut)),
            ],
            'type_institut' => ['required', Rule::exists('etablissement_types', 'code')->where('actif', true)],
            'pays' => ['required', 'string', Rule::in(PaysAfriqueOuest::noms())],
            'ville' => ['required', 'string', 'max:100'],
            'telephone_institut' => ['required', 'string', 'max:24', 'regex:/^\+?[0-9\s().-]{6,24}$/'],
            'prenom' => ['required', 'string', 'min:2', 'max:50'],
            'nom_famille' => ['required', 'string', 'min:2', 'max:50'],
            'email' => ['required', 'email', 'unique:users,email', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::min(8)],
            'cgu' => ['required', 'accepted'],
            // Honeypot anti-bot : champ invisible qui doit rester vide.
            'website' => ['max:0'],
            'code_parrainage' => ['nullable', 'string', 'max:10', function ($attribute, $value, $fail) {
                if ($value) {
                    $code = strtoupper($value);
                    $existsCommercial = \App\Models\CommercialProfile::where('code', $code)
                        ->whereHas('user', fn($q) => $q->where('actif', true))
                        ->exists();
                    $parrain = \App\Models\User::where('code_parrainage', $code)
                        ->where('role', 'admin')
                        ->first();
                    if (!$existsCommercial && !$parrain) {
                        $fail('Ce code est invalide ou n\'existe pas.');
                        return;
                    }
                    // Vérifier que le parrain a un abonnement actif (code suspendu sinon)
                    if ($parrain && !$parrain->isParrainageActif()) {
                        $fail('Ce code de parrainage est temporairement suspendu. Son propriétaire doit renouveler son abonnement.');
                    }
                }
            }],
        ], [
            'nom_institut.required' => "Le nom de l'institut est requis.",
            'type_institut.required' => "Le type d'institut est requis.",
            'pays.required' => 'Le pays est requis.',
            'pays.in' => 'Veuillez choisir un pays de la liste.',
            'ville.required' => 'La ville est requise.',
            'telephone_institut.required' => 'Le numéro de téléphone est requis.',
            'telephone_institut.regex' => 'Le numéro de téléphone est invalide.',
            'telephone_institut.max' => 'Le numéro de téléphone est trop long.',
            'prenom.required' => 'Le prénom est requis.',
            'nom_famille.required' => 'Le nom est requis.',
            'email.required' => "L'email est requis.",
            'email.unique' => 'Un compte existe déjà avec cet email.',
            'password.required' => 'Le mot de passe est requis.',
            'password.confirmed' => 'Les mots de passe ne correspondent pas.',
            'cgu.required' => 'Vous devez accepter les CGU.',
            'cgu.accepted' => 'Vous devez accepter les CGU.',
            'website.max' => 'Une erreur est survenue. Veuillez réessayer.',
        ]);

        $pays = (string) $request->pays;
        $telephoneInstitut = PaysAfriqueOuest::normaliserTelephone($request->telephone_institut, $pays);

        $newUser = null;
        $commercialParrainageCreated = null;
        $essaiCree = false;
        $dureeEssai = 14;

        DB::transaction(function () use ($request, &$newUser, &$commercialParrainageCreated, &$essaiCree, &$dureeEssai, $pays, $telephoneInstitut) {
            // Vérifier le code de parrainage — commercial d'abord, puis parrain classique
            $parrain = null;
            $commercialProfile = null;
            if ($request->filled('code_parrainage')) {
                $code = strtoupper($request->code_parrainage);

                // 1. Code commercial ?
                $commercialProfile = \App\Models\CommercialProfile::where('code', $code)
                    ->whereHas('user', fn($q) => $q->where('actif', true))
                    ->first();

                // 2. Sinon, code parrainage classique
                if (!$commercialProfile) {
                    $parrain = User::where('code_parrainage', $code)
                        ->where('role', 'admin')
                        ->first();
                }
            }

            $institut = Institut::create([
                'nom' => $request->nom_institut,
                'email' => $request->email,
                'telephone' => $telephoneInstitut,
                'ville' => $request->ville,
                'pays' => $pays,
                'type' => $request->type_institut,
                'actif' => true,
            ]);

            $newUser = $user = User::create([
                'institut_id' => $institut->id,
                'prenom' => $request->prenom,
                'nom_famille' => $request->nom_famille,
                'name' => $request->prenom . ' ' . $request->nom_famille,
                'email' => $request->email,
                'telephone' => $request->telephone,
                'password' => Hash::make($request->password),
                'role' => 'admin',
                'actif' => true,
                'parraine_par' => $parrain?->id,
            ]);

            // Lier le propriétaire à l'institut
            $institut->forceFill(['proprietaire_id' => $user->id])->save();

            Auth::login($user);

            // ── Plan d'essai gratuit (lié au user) ───────────────────────────────
            // On cherche le plan d'essai par slug, avec repli sur tout plan actif
            // de type « essai » (nom ou slug différent selon la configuration).
            $planEssai = PlanAbonnement::where('slug', 'essai')->first()
                ?? PlanAbonnement::where('duree_type', 'essai')->where('actif', true)->orderBy('ordre')->first();
            if ($planEssai) {
                $dureeEssai = max(1, (int) ($planEssai->duree_jours ?: 14));
                Abonnement::create([
                    'user_id'   => $user->id,
                    'plan_id'   => $planEssai->id,
                    'montant'   => 0,
                    'periode'   => 'mensuel',
                    'statut'    => 'actif',
                    'reference_transfert' => 'ESSAI-' . strtoupper(substr(md5($user->id), 0, 8)),
                    'debut_le'  => now()->toDateString(),
                    'expire_le' => now()->addDays($dureeEssai)->toDateString(),
                    'metadata'  => [
                        'boutique' => true,
                        'boutique_prix' => 0, // gratuit pendant l'essai
                    ],
                ]);
                $essaiCree = true;
            }
            // ── Créer le parrainage commercial si code commercial utilisé ─────────
            if ($commercialProfile) {
                $config = \DB::table('commercial_config')->first();
                $duree = $config?->duree_mois ?? 6;
                $commercialParrainageCreated = \App\Models\CommercialParrainage::create([
                    'commercial_id'   => $commercialProfile->id,
                    'proprietaire_id' => $user->id,
                    'institut_id'     => $institut->id,
                    'expire_le'       => now()->addMonths($duree)->toDateString(),
                    'source'          => 'code',
                ]);
                $commercialParrainageCreated->setRelation('commercial', $commercialProfile);
                $commercialProfile->loadMissing('user');
                $commercialParrainageCreated->setRelation('commercialUser', $commercialProfile->user);
            }
            // ── Créer le parrainage (en attente de validation d'abonnement payant) ──
            if ($parrain) {
                Parrainage::create([
                    'parrain_id' => $parrain->id,
                    'filleul_id' => $user->id,
                    'jours_offerts_parrain' => 15,
                    'jours_offerts_filleul' => 7,
                    'statut' => 'en_attente',
                ]);
            }        });

        // Email de bienvenue — un incident SMTP ne doit pas faire échouer
        // l'inscription : le compte est déjà créé à ce stade.
        if ($newUser) {
            try {
                Mail::to($newUser->email)->send(new BienvenueMaelya($newUser));
            } catch (\Throwable $e) { \Log::warning('[Mail Bienvenue] ' . $e->getMessage()); }

            // Notifier tous les super-admins (email + push)
            $superAdmins = User::where('role', 'super_admin')->get();
            $institut = $newUser->institut;
            foreach ($superAdmins as $admin) {
                try {
                    Mail::to($admin->email)->send(new NouvelInstitutInscrit($newUser, $institut));
                } catch (\Throwable $e) { \Log::warning('[Mail NouvelInstitut] ' . $e->getMessage()); }
            }
            try {
                app(\App\Services\PushNotificationService::class)->sendToAdmins(
                    '🏠 Nouvel établissement inscrit',
                    ($institut?->nom ?? 'Un établissement') . ' vient de rejoindre Maëlya Gestion.',
                    '/admin/instituts'
                );
            } catch (\Throwable $e) { \Log::warning('[Push] ' . $e->getMessage()); }
            \App\Services\NotificationService::notifyAdmins(
                'nouvel_institut',
                '🏠 Nouvel établissement inscrit',
                ($institut?->nom ?? 'Un établissement') . ' (' . ($newUser->prenom ?? $newUser->name) . ') vient de rejoindre Maëlya Gestion.',
                '/admin/instituts'
            );
            // In-app bienvenue pour le nouvel utilisateur
            \App\Services\NotificationService::notifyUser(
                $newUser,
                'bienvenue',
                '🎉 Bienvenue sur ' . config('app.name') . ' !',
                'Votre essai gratuit de 14 jours est activé. Explorez toutes les fonctionnalités.',
                '/dashboard'
            );

            // Notifier le commercial si parrainage commercial créé
            if ($commercialParrainageCreated) {
                $commercialUser = $commercialParrainageCreated->getRelation('commercialUser');
                if ($commercialUser?->email) {
                    try {
                        Mail::to($commercialUser->email)->send(
                            new CommercialNouveauFilleul($commercialUser, $newUser, $commercialParrainageCreated)
                        );
                    } catch (\Throwable $e) { \Log::warning('[Mail Commercial] ' . $e->getMessage()); }
                }
                if ($commercialUser) {
                    try {
                        app(\App\Services\PushNotificationService::class)->sendToUser(
                            $commercialUser,
                            '🎉 Nouveau filleul inscrit !',
                            ($newUser->prenom ?? 'Un établissement') . ' vient de s\'inscrire avec votre code.',
                            '/commercial'
                        );
                    } catch (\Throwable $e) { \Log::warning('[Push Commercial] ' . $e->getMessage()); }
                    \App\Services\NotificationService::notifyUser(
                        $commercialUser,
                        'nouveau_filleul',
                        '🎉 Nouveau filleul — ' . ($newUser->prenom ?? $newUser->name),
                        ($newUser->prenom ?? $newUser->name) . ' vient de s\'inscrire avec votre code de parrainage.',
                        '/commercial'
                    );
                }
            }
        }

        $message = $essaiCree
            ? "Bienvenue ! Votre essai gratuit de {$dureeEssai} jours est activé. 🎉"
            : 'Bienvenue ! Votre compte est créé. Choisissez un abonnement pour activer votre établissement.';

        return redirect()->route('dashboard.index')->with('success', $message);
    }
}
