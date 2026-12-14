<?php

namespace App\Models;

use App\Traits\BelongsToInstitut;
use App\Traits\EnregistreActivite;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Fiche membre d'une salle de sport.
 *
 * La personne elle-même vit dans `clients` (caisse, crédits, fidélité) ; ce
 * modèle porte les informations propres à la salle et sert de point d'entrée
 * au pointage, aux abonnements et aux cours.
 */
class SportMembre extends Model
{
    use BelongsToInstitut, EnregistreActivite, HasUuids, SoftDeletes;

    public const OBJECTIFS = [
        'perte_de_poids' => 'Perte de poids',
        'prise_de_masse' => 'Prise de masse',
        'remise_en_forme' => 'Remise en forme',
        'performance' => 'Performance',
        'sante' => 'Santé / rééducation',
    ];

    public const NIVEAUX = [
        'debutant' => 'Débutant',
        'intermediaire' => 'Intermédiaire',
        'avance' => 'Avancé',
    ];

    protected $table = 'sport_membres';

    protected $fillable = [
        'institut_id', 'client_id', 'numero', 'objectif', 'niveau',
        'date_inscription', 'contact_urgence_nom', 'contact_urgence_telephone',
        'certificat_medical_le', 'notes', 'actif',
    ];

    protected $casts = [
        'date_inscription' => 'date',
        'certificat_medical_le' => 'date',
        'actif' => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function abonnements()
    {
        return $this->hasMany(SportAbonnement::class, 'membre_id')->latest('date_debut');
    }

    public function passages()
    {
        return $this->hasMany(SportPassage::class, 'membre_id')->latest('date_entree');
    }

    public function inscriptions()
    {
        return $this->hasMany(SportCoursInscription::class, 'membre_id');
    }

    public function scopeActifs($query)
    {
        return $query->where('actif', true);
    }

    /**
     * Abonnements utilisables aujourd'hui, dans l'ordre où ils sont consommés.
     *
     * Un membre peut avoir plusieurs abonnements en cours (renouvellement
     * anticipé, changement de formule…) : ils sont décomptés **un seul à la
     * fois**, en commençant par celui qui expire le plus tôt, pour ne pas
     * perdre de séances à l'échéance. À échéance égale, le plus ancien passe
     * d'abord. Les abonnements sans échéance viennent en dernier.
     */
    public function abonnementsValides(): Collection
    {
        return $this->abonnements()
            ->reorder()
            ->where('statut', 'actif')
            ->whereDate('date_debut', '<=', now()->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', now()->toDateString()))
            ->orderByRaw('date_fin IS NULL')
            ->orderBy('date_fin')
            ->orderBy('date_debut')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (SportAbonnement $abo) => $abo->seancesRestantes() !== 0)
            ->values();
    }

    /** Abonnement utilisable aujourd'hui, s'il en existe un. */
    public function abonnementValide(): ?SportAbonnement
    {
        return $this->abonnementsValides()->first();
    }

    public function getNomCompletAttribute(): string
    {
        $client = $this->client;

        if (! $client) {
            return 'Membre '.$this->numero;
        }

        return trim(($client->prenom ?? '').' '.($client->nom ?? '')) ?: ('Membre '.$this->numero);
    }

    public function getLibelleObjectifAttribute(): ?string
    {
        return $this->objectif ? (self::OBJECTIFS[$this->objectif] ?? ucfirst($this->objectif)) : null;
    }

    public function getLibelleNiveauAttribute(): ?string
    {
        return $this->niveau ? (self::NIVEAUX[$this->niveau] ?? ucfirst($this->niveau)) : null;
    }
}
