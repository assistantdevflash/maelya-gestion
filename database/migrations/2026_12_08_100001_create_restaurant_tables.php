<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Codes de types d'établissement qui relèvent de la restauration. */
    private const CODES = [
        'restaurant', 'resto', 'restauration', 'restaurant_bar',
        'resto_bar', 'maquis', 'fast_food', 'snack', 'snack_bar', 'pizzeria',
    ];

    public function up(): void
    {
        // Rattachement du type « restaurant » au module métier : le menu et les
        // routes apparaissent sans passer par l'administration.
        if (Schema::hasColumn('etablissement_types', 'module_metier')) {
            DB::table('etablissement_types')
                ->whereIn('code', self::CODES)
                ->whereNull('module_metier')
                ->update(['module_metier' => 'restaurant']);
        }

        if (! Schema::hasTable('restaurant_tables')) {
            Schema::create('restaurant_tables', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->string('nom', 30);
                $table->string('zone', 30)->default('salle');
                $table->integer('capacite')->default(2);
                $table->integer('position')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->unique(['institut_id', 'nom']);
                $table->index(['institut_id', 'active']);
            });
        }

        if (! Schema::hasTable('restaurant_commandes')) {
            Schema::create('restaurant_commandes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->uuid('client_id')->nullable();
                $table->uuid('table_id')->nullable();
                $table->uuid('user_id');
                $table->string('numero', 30);
                $table->string('type_service', 20)->default('sur_place');
                $table->integer('couverts')->default(1);
                $table->string('statut', 20)->default('en_cours');
                $table->string('statut_paiement', 20)->default('impaye');
                $table->integer('montant_total')->default(0);
                $table->integer('montant_paye')->default(0);
                $table->text('notes')->nullable();
                $table->timestamp('ouverte_le')->useCurrent();
                $table->timestamp('servie_le')->nullable();
                $table->timestamp('encaissee_le')->nullable();
                $table->timestamp('annule_le')->nullable();
                $table->uuid('annule_par')->nullable();
                $table->string('motif_annulation', 255)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->foreign('client_id')->references('id')->on('clients')->nullOnDelete();
                $table->foreign('table_id')->references('id')->on('restaurant_tables')->nullOnDelete();
                $table->unique(['institut_id', 'numero']);
                $table->index(['institut_id', 'statut']);
                $table->index(['institut_id', 'ouverte_le']);
                $table->index('table_id');
                $table->index('client_id');
            });
        }

        if (! Schema::hasTable('restaurant_commande_lignes')) {
            Schema::create('restaurant_commande_lignes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('commande_id');
                $table->uuid('prestation_id')->nullable();
                $table->string('designation', 150);
                $table->integer('quantite')->default(1);
                $table->integer('prix_unitaire')->default(0);
                $table->integer('sous_total')->default(0);
                $table->string('statut', 20)->default('en_attente');
                $table->string('notes', 255)->nullable();
                $table->timestamp('envoye_le')->nullable();
                $table->timestamps();

                $table->foreign('commande_id')->references('id')->on('restaurant_commandes')->cascadeOnDelete();
                $table->foreign('prestation_id')->references('id')->on('prestations')->nullOnDelete();
                $table->index(['commande_id', 'statut']);
            });
        }

        if (! Schema::hasTable('restaurant_commande_statuts')) {
            Schema::create('restaurant_commande_statuts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('commande_id');
                $table->string('statut', 20);
                $table->uuid('user_id')->nullable();
                $table->text('commentaire')->nullable();
                $table->timestamps();

                $table->foreign('commande_id')->references('id')->on('restaurant_commandes')->cascadeOnDelete();
                $table->index(['commande_id', 'created_at']);
            });
        }

        if (Schema::hasTable('ventes') && ! Schema::hasColumn('ventes', 'restaurant_commande_id')) {
            Schema::table('ventes', function (Blueprint $table) {
                $table->uuid('restaurant_commande_id')->nullable();
                $table->index('restaurant_commande_id');
                $table->foreign('restaurant_commande_id')
                    ->references('id')
                    ->on('restaurant_commandes')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ventes') && Schema::hasColumn('ventes', 'restaurant_commande_id')) {
            Schema::table('ventes', function (Blueprint $table) {
                $table->dropForeign(['restaurant_commande_id']);
                $table->dropIndex(['restaurant_commande_id']);
                $table->dropColumn('restaurant_commande_id');
            });
        }

        Schema::dropIfExists('restaurant_commande_statuts');
        Schema::dropIfExists('restaurant_commande_lignes');
        Schema::dropIfExists('restaurant_commandes');
        Schema::dropIfExists('restaurant_tables');
    }
};
