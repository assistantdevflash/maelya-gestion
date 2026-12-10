<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Credit;
use App\Models\Echeance;
use App\Models\PaiementCredit;
use App\Models\SportAbonnement;
use App\Models\SportCours;
use App\Models\SportCoursInscription;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Logique métier du module « salle de sport ».
 *
 * Tout encaissement crée une vente réelle : la recette de la salle est donc
 * comptée une seule fois, par la caisse et les rapports existants.
 * Voir docs/MODULE-METIER-SALLE-DE-SPORT.md §5.
 */
class SportService
{
    public const MODES_PAIEMENT = ['cash', 'mobile_money', 'carte'];

    public function __construct(private CreditService $credits) {}

    // ─────────────────────────────────────────────────────────────────────
    // Membres
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Crée une fiche membre en réutilisant le client existant du même
     * téléphone (ou du même e-mail), pour ne pas dupliquer la personne déjà
     * connue de la caisse.
     *
     * @param  array{prenom?:?string,nom?:?string,telephone?:?string,email?:?string,objectif?:?string,niveau?:?string,date_inscription?:?string,contact_urgence_nom?:?string,contact_urgence_telephone?:?string,certificat_medical_le?:?string,notes?:?string}  $data
     */
    public function creerMembre(array $data, User $user): SportMembre
    {
        // Le téléphone est la clé de recherche au comptoir et la colonne
        // `clients.telephone` est obligatoire : on refuse tôt, avec un message
        // clair, plutôt que de laisser MySQL renvoyer une erreur 500.
        $telephone = trim((string) ($data['telephone'] ?? ''));

        if ($telephone === '') {
            throw new \InvalidArgumentException(
                'Le téléphone est obligatoire pour créer un membre : il sert à le retrouver à l’accueil.'
            );
        }

        $institutId = session('current_institut_id', $user->institut_id);
        $donnees = array_merge($data, ['telephone' => $telephone]);

        return DB::transaction(function () use ($donnees, $institutId) {
            $client = $this->clientExistant($institutId, $donnees) ?? Client::create([
                'institut_id' => $institutId,
                'prenom' => $donnees['prenom'] ?? null,
                'nom' => $donnees['nom'] ?? null,
                'telephone' => $donnees['telephone'],
                'email' => $donnees['email'] ?? null,
                'actif' => true,
            ]);

            $dejaMembre = SportMembre::where('client_id', $client->id)->first();

            if ($dejaMembre) {
                throw new \InvalidArgumentException('Cette personne est déjà membre de la salle ('.$dejaMembre->numero.').');
            }

            return SportMembre::create([
                'institut_id' => $institutId,
                'client_id' => $client->id,
                'numero' => $this->prochainNumero($institutId),
                'objectif' => $donnees['objectif'] ?? null,
                'niveau' => $donnees['niveau'] ?? null,
                'date_inscription' => $donnees['date_inscription'] ?? now()->toDateString(),
                'contact_urgence_nom' => $donnees['contact_urgence_nom'] ?? null,
                'contact_urgence_telephone' => $donnees['contact_urgence_telephone'] ?? null,
                'certificat_medical_le' => $donnees['certificat_medical_le'] ?? null,
                'notes' => $donnees['notes'] ?? null,
                'actif' => true,
            ]);
        });
    }

    private function clientExistant(string $institutId, array $data): ?Client
    {
        $telephone = trim((string) ($data['telephone'] ?? ''));

        if ($telephone !== '') {
            $trouve = Client::where('institut_id', $institutId)->where('telephone', $telephone)->first();

            if ($trouve) {
                return $trouve;
            }
        }

        $email = trim((string) ($data['email'] ?? ''));

        if ($email !== '') {
            return Client::where('institut_id', $institutId)->where('email', $email)->first();
        }

        return null;
    }

    /** Numéro de membre suivant : M-0001, M-0002, … */
    public function prochainNumero(string $institutId): string
    {
        $dernier = (int) SportMembre::withTrashed()
            ->where('institut_id', $institutId)
            ->count();

        do {
            $dernier++;
            $numero = 'M-'.str_pad((string) $dernier, 4, '0', STR_PAD_LEFT);
        } while (SportMembre::withTrashed()->where('institut_id', $institutId)->where('numero', $numero)->exists());

        return $numero;
    }

    // ─────────────────────────────────────────────────────────────────────
    // Abonnements
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Souscrit une formule pour un membre.
     *
     * @param  array{paiement_mode?:string,montant_verse?:int,nb_echeances?:int,frequence?:string,forcer_plafond?:bool,date_debut?:?string,notes?:?string}  $options
     */
    public function souscrire(SportMembre $membre, SportFormule $formule, array $options, User $user): SportAbonnement
    {
        if ((int) $formule->prix <= 0) {
            throw new \InvalidArgumentException('Cette formule est gratuite : elle ne peut pas être vendue.');
        }

        $mode = $options['paiement_mode'] ?? 'comptant';

        if (! in_array($mode, ['comptant', 'partiel', 'echelonne'], true)) {
            throw new \InvalidArgumentException('Mode de paiement inconnu.');
        }

        $debut = isset($options['date_debut']) && $options['date_debut']
            ? Carbon::parse($options['date_debut'])->startOfDay()
            : now()->startOfDay();

        $fin = $formule->duree_jours ? $debut->copy()->addDays((int) $formule->duree_jours - 1) : null;

        $verse = match ($mode) {
            'comptant' => (int) $formule->prix,
            'partiel' => max(0, min((int) $formule->prix, (int) ($options['montant_verse'] ?? 0))),
            'echelonne' => max(0, min((int) $formule->prix, (int) ($options['montant_verse'] ?? 0))),
        };

        if ($mode === 'echelonne') {
            $this->verifierAccesCredits($membre, (int) $formule->prix, $verse, (bool) ($options['forcer_plafond'] ?? false));
        }

        return DB::transaction(function () use ($membre, $formule, $options, $user, $debut, $fin, $mode, $verse) {
            $abonnement = SportAbonnement::create([
                'institut_id' => $membre->institut_id,
                'membre_id' => $membre->id,
                'formule_id' => $formule->id,
                'user_id' => $user->id,
                'libelle' => $formule->nom,
                'date_debut' => $debut->toDateString(),
                'date_fin' => $fin?->toDateString(),
                'montant_total' => (int) $formule->prix,
                'montant_paye' => 0,
                'nb_seances' => $formule->nb_seances,
                'seances_utilisees' => 0,
                'statut' => 'actif',
                'statut_paiement' => 'impaye',
                'notes' => $options['notes'] ?? null,
            ]);

            if ($verse <= 0) {
                return $abonnement->fresh();
            }

            if ($mode === 'echelonne') {
                $this->ouvrirCredit($abonnement, $membre, $formule, (int) $formule->prix, $verse, (int) ($options['nb_echeances'] ?? 2), $options['frequence'] ?? 'mensuelle', $user);

                return $abonnement->fresh(['credit']);
            }

            $vente = $this->creerVente(
                $abonnement->institut_id,
                $membre->client_id,
                $user,
                'Abonnement '.$formule->nom.' – '.$membre->numero,
                $verse,
                (string) ($options['mode'] ?? 'cash'),
                $options['reference'] ?? null,
                ['sport_abonnement_id' => $abonnement->id],
            );

            $abonnement->montant_paye = $verse;
            $abonnement->vente_id = $vente->id;
            $abonnement->recalculerPaiement();
            $abonnement->save();

            return $abonnement->fresh();
        });
    }

    /** Encaisse tout ou partie du reste à payer d'un abonnement. */
    public function encaisserAbonnement(SportAbonnement $abonnement, int $montant, string $mode, ?string $reference, User $user): Vente
    {
        if ($abonnement->statut === 'annule') {
            throw new \InvalidArgumentException('Impossible d’encaisser un abonnement annulé.');
        }

        if ($montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à zéro.');
        }

        if ($montant > $abonnement->montant_restant) {
            throw new \InvalidArgumentException('Le montant dépasse le reste à payer.');
        }

        $mode = in_array($mode, self::MODES_PAIEMENT, true) ? $mode : 'cash';

        return DB::transaction(function () use ($abonnement, $montant, $mode, $reference, $user) {
            $vente = $this->creerVente(
                $abonnement->institut_id,
                $abonnement->membre?->client_id,
                $user,
                'Abonnement '.$abonnement->libelle,
                $montant,
                $mode,
                $reference,
                ['sport_abonnement_id' => $abonnement->id],
            );

            $abonnement->montant_paye = (int) $abonnement->montant_paye + $montant;
            $abonnement->libelle = $abonnement->libelle;
            $abonnement->recalculerPaiement();
            $abonnement->save();

            return $vente;
        });
    }

    /** Renouvelle un abonnement avec la même formule (nouvelle période). */
    public function renouveler(SportAbonnement $abonnement, array $options, User $user): SportAbonnement
    {
        $formule = $abonnement->formule;

        if (! $formule) {
            throw new \InvalidArgumentException('La formule d’origine n’existe plus : créez une nouvelle souscription.');
        }

        // La nouvelle période démarre le lendemain de la fin de la précédente
        // si celle-ci est encore valable, sinon aujourd'hui.
        $debut = $abonnement->date_fin && $abonnement->date_fin->isFuture()
            ? $abonnement->date_fin->copy()->addDay()
            : now()->startOfDay();

        return $this->souscrire($abonnement->membre, $formule, $options + ['date_debut' => $debut->toDateString()], $user);
    }

    /** Annule un abonnement (les ventes déjà encaissées restent au CA). */
    public function annulerAbonnement(SportAbonnement $abonnement): SportAbonnement
    {
        if ($abonnement->statut === 'annule') {
            return $abonnement;
        }

        $abonnement->statut = 'annule';
        $abonnement->save();

        return $abonnement;
    }

    /** Bascule actif ↔ suspendu. */
    public function basculerStatut(SportAbonnement $abonnement): SportAbonnement
    {
        if ($abonnement->statut === 'annule') {
            throw new \InvalidArgumentException('Un abonnement annulé ne peut plus être réactivé.');
        }

        $abonnement->statut = $abonnement->statut === 'actif' ? 'suspendu' : 'actif';
        $abonnement->save();

        return $abonnement;
    }

    // ─────────────────────────────────────────────────────────────────────
    // Pointage
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Pointe l'entrée d'un membre.
     *
     * - abonnement valide → passage couvert (une séance décomptée) ;
     * - sinon → séance à l'unité, montant à encaisser.
     *
     * `ignorer_abonnement` neutralise l'abonnement même s'il est valide :
     * utilisé pour un cours que la formule du membre ne couvre pas.
     *
     * @param  array{abonnement_id?:?string,montant?:?int,notes?:?string,mode?:?string,ignorer_abonnement?:bool}  $options
     */
    public function pointer(SportMembre $membre, array $options, User $user): SportPassage
    {
        $abonnement = null;

        // `ignorer_abonnement` force la séance à l'unité (cours non couvert
        // par la formule du membre).
        if (empty($options['ignorer_abonnement'])) {
            if (! empty($options['abonnement_id'])) {
                $abonnement = SportAbonnement::where('membre_id', $membre->id)->find($options['abonnement_id']);

                if (! $abonnement || ! $abonnement->estUtilisable()) {
                    $abonnement = null;
                }
            }

            $abonnement ??= $membre->abonnementValide();
        }

        return DB::transaction(function () use ($membre, $abonnement, $options, $user) {
            if ($abonnement) {
                $passage = SportPassage::create([
                    'institut_id' => $membre->institut_id,
                    'membre_id' => $membre->id,
                    'abonnement_id' => $abonnement->id,
                    'user_id' => $user->id,
                    'date_entree' => now(),
                    'type' => 'abonnement',
                    'montant' => 0,
                    'montant_paye' => 0,
                    'statut_paiement' => 'sans_objet',
                    'notes' => $options['notes'] ?? null,
                ]);

                if ($abonnement->nb_seances !== null) {
                    $abonnement->seances_utilisees = (int) $abonnement->seances_utilisees + 1;
                    $abonnement->save();
                }

                return $passage;
            }

            $montant = array_key_exists('montant', $options) && $options['montant'] !== null
                ? max(0, (int) $options['montant'])
                : $this->prixSeanceUnite($membre->institut_id);

            $passage = SportPassage::create([
                'institut_id' => $membre->institut_id,
                'membre_id' => $membre->id,
                'user_id' => $user->id,
                'date_entree' => now(),
                'type' => 'seance',
                'montant' => $montant,
                'montant_paye' => 0,
                'statut_paiement' => $montant > 0 ? 'impaye' : 'sans_objet',
                'notes' => $options['notes'] ?? null,
            ]);

            if ($montant > 0 && ! empty($options['mode'])) {
                $this->encaisserPassage($passage, $montant, (string) $options['mode'], null, $user);
            }

            return $passage->fresh();
        });
    }

    /** Prix de la séance à l'unité : formule « seance » active la moins chère. */
    /**
     * Formule « Séance à l'unité » appliquée au comptoir.
     *
     * S'il en existe plusieurs, c'est la **moins chère** des actives qui est
     * retenue (règle historique du module) : d'où l'avertissement affiché sur
     * la page Formules quand plusieurs sont actives.
     */
    public function formuleSeanceUnite(?string $institutId = null): ?SportFormule
    {
        return SportFormule::query()
            ->when($institutId, fn ($q) => $q->where('institut_id', $institutId))
            ->where('type', 'seance')
            ->where('actif', true)
            ->orderBy('prix')
            ->orderBy('nom')
            ->first();
    }

    public function prixSeanceUnite(string $institutId): int
    {
        return (int) $this->formuleSeanceUnite($institutId)?->prix;
    }

    public function encaisserPassage(SportPassage $passage, int $montant, string $mode, ?string $reference, User $user): Vente
    {
        if ($passage->annule_le) {
            throw new \InvalidArgumentException('Impossible d’encaisser un passage annulé.');
        }

        if ($montant <= 0) {
            throw new \InvalidArgumentException('Le montant doit être supérieur à zéro.');
        }

        if ($montant > $passage->montant_restant) {
            throw new \InvalidArgumentException('Le montant dépasse le reste à payer.');
        }

        $mode = in_array($mode, self::MODES_PAIEMENT, true) ? $mode : 'cash';

        return DB::transaction(function () use ($passage, $montant, $mode, $reference, $user) {
            $vente = $this->creerVente(
                $passage->institut_id,
                $passage->membre?->client_id,
                $user,
                'Séance – '.$passage->membre?->numero,
                $montant,
                $mode,
                $reference,
                ['sport_passage_id' => $passage->id],
            );

            $passage->montant_paye = (int) $passage->montant_paye + $montant;
            $passage->vente_id = $vente->id;
            $passage->recalculerPaiement();
            $passage->save();

            return $vente;
        });
    }

    /** Annule un pointage saisi par erreur et recrédite la séance. */
    public function annulerPassage(SportPassage $passage): SportPassage
    {
        if ($passage->annule_le) {
            return $passage;
        }

        if ((int) $passage->montant_paye > 0) {
            throw new \InvalidArgumentException('Ce passage a été encaissé : annulez d’abord la vente correspondante.');
        }

        return DB::transaction(function () use ($passage) {
            if ($passage->abonnement && $passage->abonnement->nb_seances !== null) {
                $abonnement = $passage->abonnement;
                $abonnement->seances_utilisees = max(0, (int) $abonnement->seances_utilisees - 1);
                $abonnement->save();
            }

            $passage->annule_le = now();
            $passage->save();

            return $passage;
        });
    }

    // ─────────────────────────────────────────────────────────────────────
    // Cours collectifs
    // ─────────────────────────────────────────────────────────────────────

    public function inscrire(SportCours $cours, SportMembre $membre, string $date, User $user, bool $forcer = false): SportCoursInscription
    {
        if (! $cours->actif) {
            throw new \InvalidArgumentException('Ce cours n’est plus au planning.');
        }

        $jour = Carbon::parse($date)->startOfDay();

        if ($jour->lt(now()->startOfDay())) {
            throw new \InvalidArgumentException('Impossible de réserver une séance passée.');
        }

        // Une formule qui n'ouvre pas les cours n'y donne pas accès : le
        // comptoir peut forcer, la séance sera alors facturée à l'unité.
        $abonnement = $membre->abonnementValide();

        if (! $forcer && $abonnement?->formule && ! $abonnement->formule->acces_cours) {
            throw new \InvalidArgumentException(
                'La formule « '.$abonnement->formule->nom.' » n’inclut pas les cours collectifs. '
                .'Inscrivez malgré tout : la séance sera facturée à l’unité.'
            );
        }

        $existante = SportCoursInscription::where('cours_id', $cours->id)
            ->where('membre_id', $membre->id)
            ->whereDate('date_seance', $jour->toDateString())
            ->first();

        if ($existante && $existante->statut !== 'annule') {
            throw new \InvalidArgumentException('Ce membre est déjà inscrit à cette séance.');
        }

        $places = SportCoursInscription::where('cours_id', $cours->id)
            ->whereDate('date_seance', $jour->toDateString())
            ->whereIn('statut', ['inscrit', 'present'])
            ->count();

        if ($places >= (int) $cours->capacite) {
            throw new \InvalidArgumentException('Ce cours est complet ('.$cours->capacite.' places).');
        }

        if ($existante) {
            $existante->update(['statut' => 'inscrit', 'user_id' => $user->id, 'passage_id' => null]);

            return $existante->fresh();
        }

        return SportCoursInscription::create([
            'institut_id' => $cours->institut_id,
            'cours_id' => $cours->id,
            'membre_id' => $membre->id,
            'user_id' => $user->id,
            'date_seance' => $jour->toDateString(),
            'statut' => 'inscrit',
        ]);
    }

    /**
     * Marque une présence (crée le pointage) ou une absence (libère la place).
     */
    public function marquerPresence(SportCoursInscription $inscription, string $statut, User $user): SportCoursInscription
    {
        if (! in_array($statut, ['present', 'absent', 'annule'], true)) {
            throw new \InvalidArgumentException('Statut de présence inconnu.');
        }

        return DB::transaction(function () use ($inscription, $statut, $user) {
            if ($statut === 'present' && ! $inscription->passage_id) {
                $abonnement = $inscription->membre->abonnementValide();
                $options = ['notes' => 'Cours : '.$inscription->cours?->nom];

                // Formule sans accès aux cours : l'abonnement ne couvre pas la
                // séance, elle est encaissée à l'unité.
                if ($abonnement?->formule && ! $abonnement->formule->acces_cours) {
                    $options['ignorer_abonnement'] = true;
                }

                $passage = $this->pointer($inscription->membre, $options, $user);
                $passage->type = 'cours';
                $passage->inscription_id = $inscription->id;
                $passage->save();

                $inscription->passage_id = $passage->id;
            }

            $inscription->statut = $statut;
            $inscription->user_id = $user->id;
            $inscription->save();

            return $inscription->fresh();
        });
    }

    // ─────────────────────────────────────────────────────────────────────
    // Statistiques
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Recette réellement encaissée par le module sur une période.
     *
     * Même règle que le tableau de bord et l'historique des ventes : une vente
     * à crédit ne compte que son versement (`montant_paye`), les autres modes
     * comptent le total puisqu'ils sont réglés d'un coup. Un abonnement vendu
     * 140 000 F avec 30 000 F d'apport entre donc pour 30 000 F, pas 140 000.
     *
     * @param  string|null  $institutId  null = tous les établissements de l'utilisateur
     */
    public function recette(?string $institutId = null, ?Carbon $debut = null, ?Carbon $fin = null): int
    {
        return (int) Vente::query()
            ->when($institutId, fn ($q) => $q->where('institut_id', $institutId))
            ->where('statut', 'validee')
            ->where(fn ($q) => $q->whereNotNull('sport_abonnement_id')->orWhereNotNull('sport_passage_id'))
            ->when($debut, fn ($q) => $q->whereDate('created_at', '>=', $debut->toDateString()))
            ->when($fin, fn ($q) => $q->whereDate('created_at', '<=', $fin->toDateString()))
            ->sum(DB::raw("CASE WHEN mode_paiement = 'credit' THEN COALESCE(montant_paye, 0) ELSE total END"));
    }

    /** @return array<string, mixed> */
    public function statistiques(string $institutId): array
    {
        $debutMois = now()->startOfMonth();

        $abonnementsActifs = SportAbonnement::where('institut_id', $institutId)
            ->where('statut', 'actif')
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', now()->toDateString()));

        $impayes = (int) SportAbonnement::where('institut_id', $institutId)
            ->where('statut', '!=', 'annule')
            ->whereColumn('montant_paye', '<', 'montant_total')
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) as total')
            ->value('total');

        $passagesJour = SportPassage::where('institut_id', $institutId)
            ->whereNull('annule_le')
            ->whereDate('date_entree', now()->toDateString())
            ->count();

        $passagesSemaine = SportPassage::where('institut_id', $institutId)
            ->whereNull('annule_le')
            ->whereDate('date_entree', '>=', now()->subDays(6)->toDateString())
            ->count();

        $coursActifs = SportCours::where('institut_id', $institutId)->where('actif', true)->get();
        $placesOffertes = (int) $coursActifs->sum('capacite');
        $placesReservees = $placesOffertes > 0
            ? SportCoursInscription::where('institut_id', $institutId)
                ->whereIn('statut', ['inscrit', 'present'])
                ->whereDate('date_seance', '>=', now()->toDateString())
                ->whereDate('date_seance', '<=', now()->addDays(6)->toDateString())
                ->count()
            : 0;

        return [
            'recette_jour' => $this->recette($institutId, now(), now()),
            'recette_mois' => $this->recette($institutId, $debutMois, now()),
            'membres_actifs' => SportMembre::where('institut_id', $institutId)->where('actif', true)->count(),
            'nouveaux_membres' => SportMembre::where('institut_id', $institutId)
                ->whereDate('date_inscription', '>=', $debutMois->toDateString())
                ->count(),
            'abonnements_actifs' => $abonnementsActifs->count(),
            'expirations_proches' => (clone $abonnementsActifs)
                ->whereNotNull('date_fin')
                ->whereDate('date_fin', '<=', now()->addDays(7)->toDateString())
                ->count(),
            'impayes' => $impayes,
            'passages_jour' => $passagesJour,
            'moyenne_passages' => round($passagesSemaine / 7, 1),
            'cours_actifs' => $coursActifs->count(),
            'taux_remplissage' => $placesOffertes > 0 ? (int) round($placesReservees / $placesOffertes * 100) : null,
            'derniers_passages' => SportPassage::where('institut_id', $institutId)
                ->whereNull('annule_le')
                ->with('membre.client')
                ->latest('date_entree')
                ->limit(8)
                ->get(),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    // Interne
    // ─────────────────────────────────────────────────────────────────────

    /** Crée une vente réelle rattachée au module (recette reconnue une fois). */
    private function creerVente(
        string $institutId,
        ?string $clientId,
        User $user,
        string $designation,
        int $montant,
        string $mode,
        ?string $reference,
        array $rattachement
    ): Vente {
        $vente = Vente::create(array_merge([
            'institut_id' => $institutId,
            'client_id' => $clientId,
            'user_id' => $user->id,
            'total' => $montant,
            'montant_paye' => $montant,
            'mode_paiement' => $mode,
            'reference_paiement' => $reference,
            'statut' => 'validee',
            'montant_cash' => $mode === 'cash' ? $montant : 0,
            'montant_mobile' => $mode === 'mobile_money' ? $montant : 0,
            'montant_carte' => $mode === 'carte' ? $montant : 0,
            'notes' => $designation,
            'ip_address' => request()->ip(),
        ], $rattachement));

        $vente->items()->create([
            'type' => 'libre',
            'item_id' => null,
            'type_libre' => 'prestation',
            'nom_snapshot' => $designation,
            'prix_snapshot' => $montant,
            'quantite' => 1,
            'sous_total' => $montant,
        ]);

        app(FideliteService::class)->attribuerPointsPourVente($vente, $user->id);

        return $vente;
    }

    private function verifierAccesCredits(SportMembre $membre, int $total, int $verse, bool $forcer): void
    {
        $user = auth()->user();

        if (! $user || ! $user->aFonctionnalite('credits')) {
            throw new \InvalidArgumentException('Le paiement échelonné nécessite la fonctionnalité « Crédits clients ».');
        }

        if (! $membre->client) {
            throw new \InvalidArgumentException('Aucun client rattaché à ce membre : le crédit est impossible.');
        }

        $verif = $this->credits->verifierPlafond($membre->client, max(0, $total - $verse));

        if ($verif['depasse'] && ! $forcer) {
            throw new \InvalidArgumentException($verif['message'].' Cochez « passer outre le plafond » pour continuer.');
        }
    }

    /**
     * Ouvre le crédit lié à un abonnement échelonné : vente à crédit,
     * échéancier et apport initial, exactement comme une vente à crédit.
     */
    private function ouvrirCredit(
        SportAbonnement $abonnement,
        SportMembre $membre,
        SportFormule $formule,
        int $total,
        int $apport,
        int $nbEcheances,
        string $frequence,
        User $user
    ): Credit {
        $nbEcheances = max(1, $nbEcheances);
        $frequence = in_array($frequence, ['mensuelle', 'hebdomadaire'], true) ? $frequence : 'mensuelle';
        $reste = max(0, $total - $apport);

        $vente = Vente::create([
            'institut_id' => $abonnement->institut_id,
            'client_id' => $membre->client_id,
            'user_id' => $user->id,
            'total' => $total,
            'montant_paye' => $apport,
            'mode_paiement' => 'credit',
            'credit_statut' => $reste > 0 ? 'en_cours' : 'solde',
            'statut' => 'validee',
            'notes' => 'Abonnement '.$formule->nom.' – '.$membre->numero,
            'sport_abonnement_id' => $abonnement->id,
            'ip_address' => request()->ip(),
        ]);

        $vente->items()->create([
            'type' => 'libre',
            'item_id' => null,
            'type_libre' => 'prestation',
            'nom_snapshot' => 'Abonnement '.$formule->nom,
            'prix_snapshot' => $total,
            'quantite' => 1,
            'sous_total' => $total,
        ]);

        $credit = Credit::create([
            'vente_id' => $vente->id,
            'institut_id' => $abonnement->institut_id,
            'client_id' => $membre->client_id,
            'titre' => 'Abonnement '.$formule->nom.' – '.$membre->numero,
            'montant_total' => $total,
            'apport_initial' => $apport,
            'reste_a_payer' => $reste,
            'nb_echeances' => $nbEcheances,
            'frequence' => $frequence,
            'date_debut' => now()->toDateString(),
            'date_fin_prevue' => $this->dateFinEcheancier(now(), $nbEcheances, $frequence)->toDateString(),
            'statut' => $reste > 0 ? 'en_cours' : 'solde',
            'notes' => 'Abonnement salle de sport',
        ]);

        if ($reste > 0) {
            $part = (int) round($reste / $nbEcheances);
            $date = now()->copy();

            for ($i = 0; $i < $nbEcheances; $i++) {
                $date = $frequence === 'hebdomadaire' ? $date->addWeek() : $date->addMonth();
                $montant = $i === $nbEcheances - 1 ? $reste - ($part * ($nbEcheances - 1)) : $part;

                Echeance::create([
                    'credit_id' => $credit->id,
                    'institut_id' => $abonnement->institut_id,
                    'numero' => $i + 1,
                    'date_prevue' => $date->copy(),
                    'montant' => max(0, $montant),
                    'statut' => 'en_attente',
                ]);
            }
        }

        if ($apport > 0) {
            PaiementCredit::create([
                'credit_id' => $credit->id,
                'institut_id' => $abonnement->institut_id,
                'montant' => $apport,
                'mode_paiement' => 'cash',
                'encaisse_par' => $user->id,
                'notes' => 'Apport initial',
            ]);
        }

        $abonnement->montant_paye = $apport;
        $abonnement->vente_id = $vente->id;
        $abonnement->credit_id = $credit->id;
        $abonnement->statut_paiement = 'credit';
        $abonnement->save();

        app(FideliteService::class)->attribuerPointsPourVente($vente, $user->id);

        return $credit;
    }

    private function dateFinEcheancier(Carbon $date, int $nb, string $frequence): Carbon
    {
        $fin = $date->copy();

        for ($i = 0; $i < $nb; $i++) {
            $fin = $frequence === 'hebdomadaire' ? $fin->addWeek() : $fin->addMonth();
        }

        return $fin;
    }
}
