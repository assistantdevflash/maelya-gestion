<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rattachement du type « lavage auto » au module métier.
        if (Schema::hasColumn('etablissement_types', 'module_metier')) {
            DB::table('etablissement_types')
                ->whereIn('code', ['lavage_auto', 'car_wash', 'lavage'])
                ->whereNull('module_metier')
                ->update(['module_metier' => 'lavage_auto']);
        }

        Schema::create('lavage_vehicules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('institut_id');
            $table->uuid('client_id')->nullable();
            $table->string('plaque', 20);
            $table->string('marque', 50)->nullable();
            $table->string('modele', 50)->nullable();
            $table->string('couleur', 30)->nullable();
            $table->string('type_vehicule', 20)->default('citadine');
            $table->text('notes')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
            $table->foreign('client_id')->references('id')->on('clients')->nullOnDelete();
            $table->unique(['institut_id', 'plaque']);
            $table->index('client_id');
        });

        Schema::create('lavage_abonnements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('institut_id');
            $table->uuid('client_id')->nullable();
            $table->uuid('vehicule_id')->nullable();
            $table->uuid('prestation_id')->nullable();
            $table->uuid('user_id');
            $table->uuid('vente_id')->nullable();
            $table->string('libelle', 150);
            $table->integer('nb_lavages')->default(1);
            $table->integer('lavages_utilises')->default(0);
            $table->integer('prix_total')->default(0);
            $table->string('statut', 20)->default('actif');
            $table->timestamp('achete_le')->useCurrent();
            $table->date('expire_le')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
            $table->foreign('client_id')->references('id')->on('clients')->nullOnDelete();
            $table->foreign('vehicule_id')->references('id')->on('lavage_vehicules')->nullOnDelete();
            $table->foreign('prestation_id')->references('id')->on('prestations')->nullOnDelete();
            $table->foreign('vente_id')->references('id')->on('ventes')->nullOnDelete();
            $table->index(['institut_id', 'statut']);
            $table->index('vehicule_id');
            $table->index('client_id');
        });

        Schema::create('lavage_passages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('institut_id');
            $table->uuid('client_id')->nullable();
            $table->uuid('vehicule_id')->nullable();
            $table->uuid('user_id');
            $table->uuid('employe_id')->nullable();
            $table->uuid('abonnement_id')->nullable();
            $table->string('numero', 30);
            $table->string('code_suivi', 12)->nullable();
            $table->string('statut', 20)->default('en_attente');
            $table->string('statut_paiement', 20)->default('impaye');
            $table->timestamp('date_passage')->useCurrent();
            $table->timestamp('termine_le')->nullable();
            $table->integer('montant_total')->default(0);
            $table->integer('montant_paye')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('annule_le')->nullable();
            $table->uuid('annule_par')->nullable();
            $table->string('motif_annulation', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
            $table->foreign('client_id')->references('id')->on('clients')->nullOnDelete();
            $table->foreign('vehicule_id')->references('id')->on('lavage_vehicules')->nullOnDelete();
            $table->foreign('abonnement_id')->references('id')->on('lavage_abonnements')->nullOnDelete();
            $table->unique(['institut_id', 'numero']);
            $table->index(['institut_id', 'statut']);
            $table->index(['institut_id', 'date_passage']);
            $table->index(['institut_id', 'employe_id']);
            $table->index('client_id');
            $table->index('vehicule_id');
        });

        Schema::create('lavage_passage_lignes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('passage_id');
            $table->uuid('prestation_id')->nullable();
            $table->string('designation', 150);
            $table->integer('quantite')->default(1);
            $table->integer('prix_unitaire')->default(0);
            $table->integer('sous_total')->default(0);
            $table->text('observations')->nullable();
            $table->timestamps();

            $table->foreign('passage_id')->references('id')->on('lavage_passages')->cascadeOnDelete();
            $table->foreign('prestation_id')->references('id')->on('prestations')->nullOnDelete();
            $table->index('passage_id');
        });

        Schema::create('lavage_passage_statuts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('passage_id');
            $table->string('statut', 20);
            $table->uuid('user_id')->nullable();
            $table->text('commentaire')->nullable();
            $table->timestamps();

            $table->foreign('passage_id')->references('id')->on('lavage_passages')->cascadeOnDelete();
            $table->index(['passage_id', 'created_at']);
        });

        Schema::create('lavage_abonnement_utilisations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('abonnement_id');
            $table->uuid('passage_id');
            $table->uuid('user_id')->nullable();
            $table->timestamps();

            $table->foreign('abonnement_id')->references('id')->on('lavage_abonnements')->cascadeOnDelete();
            $table->foreign('passage_id')->references('id')->on('lavage_passages')->cascadeOnDelete();
            $table->index(['abonnement_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lavage_abonnement_utilisations');
        Schema::dropIfExists('lavage_passage_statuts');
        Schema::dropIfExists('lavage_passage_lignes');
        Schema::dropIfExists('lavage_passages');
        Schema::dropIfExists('lavage_abonnements');
        Schema::dropIfExists('lavage_vehicules');
    }
};
