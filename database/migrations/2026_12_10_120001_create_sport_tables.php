<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module métier « Salle de sport / Fitness ».
 *
 * Idempotente : chaque table et colonne est créée seulement si elle manque.
 * Les établissements qui n'ont pas ce type de module ne voient aucun
 * changement (voir docs/MODULE-METIER-SALLE-DE-SPORT.md §3).
 */
return new class extends Migration
{
    /** Codes de type d'établissement rattachés au module. */
    private const CODES_TYPES = [
        'salle_de_sport',
        'salle_de_sport_et_fitness',
        'salle_de_sport_fitness',
        'salle_sport',
        'sport_fitness',
        'fitness',
    ];

    public function up(): void
    {
        $this->rattacherTypes();
        $this->creerTables();
        $this->ajouterColonnesVentes();
    }

    /**
     * Rattache le type « salle de sport » au module, et le crée s'il n'existe
     * pas encore (installation dont le seeder a tourné avant ce module).
     */
    private function rattacherTypes(): void
    {
        if (! Schema::hasTable('etablissement_types') || ! Schema::hasColumn('etablissement_types', 'module_metier')) {
            return;
        }

        DB::table('etablissement_types')
            ->whereIn('code', self::CODES_TYPES)
            ->whereNull('module_metier')
            ->update(['module_metier' => 'salle_de_sport']);

        // Sur une installation déjà en service, la table est peuplée mais
        // aucun type « salle de sport » n'existe : on le crée pour que le
        // module soit sélectionnable sans passer par l'administration.
        // Sur une installation neuve (table vide), le seeder s'en charge :
        // créer la ligne ici empêcherait le seed complet de tourner.
        $aucunTypeConnu = DB::table('etablissement_types')->whereIn('code', self::CODES_TYPES)->exists();

        if ($aucunTypeConnu || DB::table('etablissement_types')->count() === 0) {
            return;
        }

        DB::table('etablissement_types')->insert([
            'code' => 'salle_de_sport',
            'libelle' => 'Salle de sport',
            'module_metier' => 'salle_de_sport',
            'actif' => true,
            'position' => 18,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function creerTables(): void
    {
        if (! Schema::hasTable('sport_formules')) {
            Schema::create('sport_formules', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->string('nom', 120);
                $table->string('type', 20)->default('mois');
                $table->integer('duree_jours')->nullable();
                $table->integer('nb_seances')->nullable();
                $table->boolean('acces_cours')->default(false);
                $table->integer('prix')->default(0);
                $table->boolean('actif')->default(true);
                $table->integer('ordre')->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->index(['institut_id', 'actif']);
            });
        }

        if (! Schema::hasTable('sport_membres')) {
            Schema::create('sport_membres', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->uuid('client_id');
                $table->string('numero', 20);
                $table->string('objectif', 30)->nullable();
                $table->string('niveau', 20)->nullable();
                $table->date('date_inscription');
                $table->string('contact_urgence_nom', 120)->nullable();
                $table->string('contact_urgence_telephone', 30)->nullable();
                $table->date('certificat_medical_le')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->foreign('client_id')->references('id')->on('clients')->cascadeOnDelete();
                $table->unique(['institut_id', 'client_id']);
                $table->unique(['institut_id', 'numero']);
                $table->index(['institut_id', 'actif']);
            });
        }

        if (! Schema::hasTable('sport_abonnements')) {
            Schema::create('sport_abonnements', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->uuid('membre_id');
                $table->uuid('formule_id')->nullable();
                $table->uuid('user_id');
                $table->uuid('vente_id')->nullable();
                $table->uuid('credit_id')->nullable();
                $table->string('libelle', 150);
                $table->date('date_debut');
                $table->date('date_fin')->nullable();
                $table->integer('montant_total')->default(0);
                $table->integer('montant_paye')->default(0);
                $table->integer('nb_seances')->nullable();
                $table->integer('seances_utilisees')->default(0);
                $table->string('statut', 20)->default('actif');
                $table->string('statut_paiement', 20)->default('impaye');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->foreign('membre_id')->references('id')->on('sport_membres')->cascadeOnDelete();
                $table->foreign('formule_id')->references('id')->on('sport_formules')->nullOnDelete();
                $table->index(['institut_id', 'statut']);
                $table->index(['institut_id', 'date_fin']);
                $table->index('membre_id');
            });
        }

        if (! Schema::hasTable('sport_cours')) {
            Schema::create('sport_cours', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->uuid('coach_id')->nullable();
                $table->string('nom', 120);
                $table->integer('jour_semaine')->default(1);
                $table->string('heure_debut', 5)->default('18:00');
                $table->integer('duree_minutes')->default(45);
                $table->integer('capacite')->default(15);
                $table->string('salle', 50)->nullable();
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->index(['institut_id', 'actif']);
                $table->index(['institut_id', 'jour_semaine']);
            });
        }

        if (! Schema::hasTable('sport_passages')) {
            Schema::create('sport_passages', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->uuid('membre_id');
                $table->uuid('abonnement_id')->nullable();
                $table->uuid('inscription_id')->nullable();
                $table->uuid('user_id');
                $table->uuid('vente_id')->nullable();
                $table->timestamp('date_entree')->useCurrent();
                $table->string('type', 20)->default('abonnement');
                $table->integer('montant')->default(0);
                $table->integer('montant_paye')->default(0);
                $table->string('statut_paiement', 20)->default('sans_objet');
                $table->text('notes')->nullable();
                $table->timestamp('annule_le')->nullable();
                $table->timestamps();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->foreign('membre_id')->references('id')->on('sport_membres')->cascadeOnDelete();
                $table->foreign('abonnement_id')->references('id')->on('sport_abonnements')->nullOnDelete();
                $table->index(['institut_id', 'date_entree']);
                $table->index(['institut_id', 'statut_paiement']);
                $table->index('membre_id');
            });
        }

        if (! Schema::hasTable('sport_cours_inscriptions')) {
            Schema::create('sport_cours_inscriptions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->uuid('cours_id');
                $table->uuid('membre_id');
                $table->uuid('user_id')->nullable();
                $table->uuid('passage_id')->nullable();
                $table->date('date_seance');
                $table->string('statut', 20)->default('inscrit');
                $table->timestamps();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->foreign('cours_id')->references('id')->on('sport_cours')->cascadeOnDelete();
                $table->foreign('membre_id')->references('id')->on('sport_membres')->cascadeOnDelete();
                $table->unique(['cours_id', 'membre_id', 'date_seance'], 'sport_inscription_unique');
                $table->index(['institut_id', 'date_seance']);
            });
        }
    }

    /**
     * Colonnes de rattachement sur les ventes : la recette de la salle est
     * reconnue une seule fois, comme pour les autres modules.
     */
    private function ajouterColonnesVentes(): void
    {
        if (! Schema::hasTable('ventes') || Schema::hasColumn('ventes', 'sport_abonnement_id')) {
            return;
        }

        Schema::table('ventes', function (Blueprint $table) {
            $table->uuid('sport_abonnement_id')->nullable();
            $table->uuid('sport_passage_id')->nullable();
            $table->index('sport_abonnement_id');
            $table->index('sport_passage_id');
            $table->foreign('sport_abonnement_id')
                ->references('id')
                ->on('sport_abonnements')
                ->nullOnDelete();
            $table->foreign('sport_passage_id')
                ->references('id')
                ->on('sport_passages')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ventes', 'sport_abonnement_id')) {
            Schema::table('ventes', function (Blueprint $table) {
                $table->dropForeign(['sport_abonnement_id']);
                $table->dropForeign(['sport_passage_id']);
                $table->dropIndex(['sport_abonnement_id']);
                $table->dropIndex(['sport_passage_id']);
                $table->dropColumn(['sport_abonnement_id', 'sport_passage_id']);
            });
        }

        Schema::dropIfExists('sport_cours_inscriptions');
        Schema::dropIfExists('sport_passages');
        Schema::dropIfExists('sport_cours');
        Schema::dropIfExists('sport_abonnements');
        Schema::dropIfExists('sport_membres');
        Schema::dropIfExists('sport_formules');
    }
};
