<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasUuids, SoftDeletes, BelongsToInstitut, \App\Traits\Auditable, \App\Traits\EnregistreActivite;

    /** @var array Colonnes à ignorer (points_fidelite tracé par HistoriquePoints) */
    protected array $auditExclude = ['points_fidelite'];

    public function auditLabel(): string
    {
        return 'Client ' . trim(($this->prenom ?? '') . ' ' . ($this->nom ?? ''));
    }

    protected $fillable = [
        'institut_id', 'code_client', 'type_client', 'est_patient', 'raison_sociale', 'numero_registre_commerce',
        'adresse_entreprise', 'prenom', 'nom', 'telephone', 'adresse', 'piece_identite', 'email',
        'date_naissance', 'notes', 'points_fidelite', 'fidelite_token', 'actif',
        'credit_plafond',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'est_patient' => 'boolean',
        'points_fidelite' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            if (empty($c->fidelite_token)) {
                $c->fidelite_token = \Illuminate\Support\Str::random(40);
            }

            if (empty($c->code_client) && ! empty($c->institut_id)) {
                $c->code_client = self::genererCodeClient($c->institut_id);
            }
        });
    }

    /**
     * Prochain code client de l'établissement : CL-0001, CL-0002…
     *
     * Numérotation séquentielle par établissement, courte et dictable au
     * comptoir. L'index unique `(institut_id, code_client)` reste le garde-fou :
     * en cas de création simultanée, le premier code libre est pris.
     */
    public static function genererCodeClient(?string $institutId): ?string
    {
        if (! $institutId) {
            return null;
        }

        // Sans les scopes : un client archivé (supprimé logiquement) garde son
        // code, sinon le numéro serait réattribué à un autre client.
        $codes = self::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->whereNotNull('code_client')
            ->pluck('code_client');

        $max = 0;

        foreach ($codes as $code) {
            if (preg_match('/^CL-(\d+)$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        $suivant = $max + 1;

        do {
            $code = sprintf('CL-%04d', $suivant++);
        } while ($codes->contains($code));

        return $code;
    }

    public function lavagePassages()
    {
        return $this->hasMany(LavagePassage::class, 'client_id')->latest('date_passage');
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class, 'client_id');
    }

    public function credits()
    {
        return $this->hasMany(Credit::class);
    }

    public function pressingDepots()
    {
        return $this->hasMany(PressingDepot::class, 'client_id')->latest('date_depot');
    }

    public function avoirs()
    {
        return $this->hasMany(Avoir::class, 'client_id');
    }

    public function photos()
    {
        return $this->hasMany(ClientPhoto::class)->latest('date_prise');
    }

    public function historiquePoints()
    {
        return $this->hasMany(HistoriquePoints::class, 'client_id');
    }

    public function devis()
    {
        return $this->hasMany(Devis::class);
    }

    public function factures()
    {
        return $this->hasMany(Facture::class);
    }

    public function commandes()
    {
        return $this->hasMany(Commande::class);
    }

    public function getNomCompletAttribute(): string
    {
        if ($this->isEntreprise()) {
            return $this->raison_sociale ?: ($this->prenom . ' ' . $this->nom);
        }
        return trim($this->prenom . ' ' . $this->nom);
    }

    public function isEntreprise(): bool
    {
        return $this->type_client === 'entreprise';
    }

    public function isPersonnePhysique(): bool
    {
        return $this->type_client === 'personne_physique';
    }

    public function getNomAffichageAttribute(): string
    {
        if ($this->isEntreprise()) {
            return $this->raison_sociale ?: ($this->prenom . ' ' . $this->nom);
        }
        return $this->prenom . ' ' . $this->nom;
    }

    /**
     * Chaîne utilisée par les sélecteurs de client (recherche côté navigateur).
     * Elle doit contenir la raison sociale, sans quoi les entreprises sont
     * introuvables.
     */
    public function getCleRechercheAttribute(): string
    {
        return mb_strtolower(trim(implode(' ', array_filter([
            $this->raison_sociale,
            $this->prenom,
            $this->nom,
            $this->telephone,
            $this->email,
        ]))));
    }

    /**
     * Recherche libre sur l'identité d'un client.
     *
     * Couvre les personnes physiques ET les entreprises (raison sociale,
     * registre de commerce), le téléphone et l'e-mail. Un terme composé de
     * plusieurs mots (« sarl faba ») exige que chaque mot soit présent.
     */
    public function scopeRecherche($query, ?string $terme)
    {
        $terme = trim((string) $terme);
        if ($terme === '') {
            return $query;
        }

        foreach (preg_split('/\s+/', $terme) as $mot) {
            if ($mot === '') {
                continue;
            }

            $like = '%' . $mot . '%';

            $query->where(function ($q) use ($like) {
                $q->where('prenom', 'like', $like)
                  ->orWhere('nom', 'like', $like)
                  ->orWhere('raison_sociale', 'like', $like)
                  ->orWhere('numero_registre_commerce', 'like', $like)
                  ->orWhere('telephone', 'like', $like)
                  ->orWhere('email', 'like', $like)
                  ->orWhere('code_client', 'like', $like);
            });
        }

        return $query;
    }

    public function isAnniversaire(): bool
    {
        return $this->date_naissance !== null
            && $this->date_naissance === now()->format('m-d');
    }

    public function getNaissanceFormateeAttribute(): ?string
    {
        if (!$this->date_naissance) return null;
        $mois = ['01'=>'janvier','02'=>'février','03'=>'mars','04'=>'avril',
                 '05'=>'mai','06'=>'juin','07'=>'juillet','08'=>'août',
                 '09'=>'septembre','10'=>'octobre','11'=>'novembre','12'=>'décembre'];
        [$m, $j] = explode('-', $this->date_naissance);
        return intval($j) . ' ' . ($mois[$m] ?? $m);
    }

    public function getTotalDepenseAttribute(): float
    {
        return $this->ventes()->where('statut', 'validee')->sum('total');
    }

    public function getNombreVisitesAttribute(): int
    {
        return $this->ventes()->where('statut', 'validee')->count();
    }

    public function getDerniereVisiteAttribute()
    {
        // Valeur pré-calculée par withMax() sur la liste : évite une requête par client
        if (array_key_exists('derniere_vente_le', $this->attributes)) {
            return $this->attributes['derniere_vente_le']
                ? \Illuminate\Support\Carbon::parse($this->attributes['derniere_vente_le'])
                : null;
        }

        return $this->ventes()->where('statut', 'validee')->latest()->value('created_at');
    }

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    public function rendezVous()
    {
        return $this->hasMany(RendezVous::class, 'client_id')->orderBy('debut_le', 'desc');
    }

    public function prochainRdv()
    {
        return $this->hasOne(RendezVous::class, 'client_id')
                    ->where('debut_le', '>=', now())
                    ->whereIn('statut', ['en_attente', 'confirme'])
                    ->orderBy('debut_le', 'asc');
    }

    public function codesReduction()
    {
        return $this->hasMany(CodeReduction::class, 'client_id');
    }

    public function codesReductionFidelite()
    {
        return $this->hasMany(CodeReduction::class, 'client_id')
            ->where('code', 'like', 'FID-%');
    }

    public function getScoreCreditsAttribute(): int
    {
        $credits = $this->credits;
        if ($credits->isEmpty()) return 0;
        $total   = $credits->count();
        $retards = $credits->where('statut', 'retard')->count();
        return max(1, min(5, (int) round((($total - $retards) / max($total, 1)) * 5)));
    }

    /**
     * Retrouve un client de l'établissement par téléphone OU e-mail.
     *
     * Critère d'unicité utilisé partout où une fiche peut être créée
     * automatiquement (caisse, RDV vitrine…) : sans ce contrôle, un même
     * client se retrouve avec plusieurs fiches et perd son historique.
     *
     * Les numéros sont comparés sans espaces, points ni tirets : « 07 01 02 03 04 »
     * et « 0701020304 » désignent la même personne.
     */
    public static function trouverParTelephoneOuEmail(
        string $institutId,
        ?string $telephone,
        ?string $email
    ): ?self {
        $tel = static::normaliserTelephone($telephone);
        $mail = $email ? mb_strtolower(trim($email)) : null;

        if (! $tel && ! $mail) {
            return null;
        }

        $query = static::withoutGlobalScopes()->where('institut_id', $institutId);

        return $query->where(function ($q) use ($tel, $mail) {
            if ($tel) {
                // Comparaison insensible aux espaces / points / tirets
                $q->whereRaw(
                    "REPLACE(REPLACE(REPLACE(REPLACE(telephone, ' ', ''), '.', ''), '-', ''), '+', '') = ?",
                    [$tel]
                );
            }
            if ($mail) {
                $q->orWhereRaw('LOWER(email) = ?', [$mail]);
            }
        })->orderBy('created_at')->first();
    }

    /** Normalise un numéro pour la comparaison (chiffres uniquement). */
    public static function normaliserTelephone(?string $telephone): ?string
    {
        if (! $telephone) {
            return null;
        }

        $tel = preg_replace('/\D+/', '', $telephone);

        return $tel === '' ? null : $tel;
    }
}
