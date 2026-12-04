<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pressing_depots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('institut_id');
            $table->uuid('client_id')->nullable();
            $table->uuid('user_id');
            $table->string('numero', 30);
            $table->string('code_retrait', 12)->nullable();
            $table->string('statut', 20)->default('depose');
            $table->string('statut_paiement', 20)->default('impaye');
            $table->timestamp('date_depot')->useCurrent();
            $table->date('date_retrait_prevue')->nullable();
            $table->timestamp('retire_le')->nullable();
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
            $table->unique(['institut_id', 'numero']);
            $table->index(['institut_id', 'statut']);
            $table->index(['institut_id', 'date_retrait_prevue']);
            $table->index('client_id');
        });

        Schema::create('pressing_depot_lignes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('depot_id');
            $table->uuid('prestation_id')->nullable();
            $table->string('designation', 150);
            $table->string('type_piece', 50)->nullable();
            $table->integer('quantite')->default(1);
            $table->integer('prix_unitaire')->default(0);
            $table->integer('sous_total')->default(0);
            $table->json('options')->nullable();
            $table->text('observations')->nullable();
            $table->timestamps();

            $table->foreign('depot_id')->references('id')->on('pressing_depots')->cascadeOnDelete();
            $table->foreign('prestation_id')->references('id')->on('prestations')->nullOnDelete();
            $table->index('depot_id');
        });

        Schema::create('pressing_depot_statuts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('depot_id');
            $table->string('statut', 20);
            $table->uuid('user_id')->nullable();
            $table->text('commentaire')->nullable();
            $table->timestamps();

            $table->foreign('depot_id')->references('id')->on('pressing_depots')->cascadeOnDelete();
            $table->index(['depot_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pressing_depot_statuts');
        Schema::dropIfExists('pressing_depot_lignes');
        Schema::dropIfExists('pressing_depots');
    }
};
