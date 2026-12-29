<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avis_produits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institut_id')->constrained('instituts')->cascadeOnDelete();
            $table->foreignUuid('produit_id')->constrained('produits')->cascadeOnDelete();
            $table->uuid('commande_id')->nullable();
            $table->uuid('client_id')->nullable();

            $table->string('auteur_nom', 100);
            $table->unsignedTinyInteger('note');
            $table->text('commentaire')->nullable();

            // Modération a priori : un avis n'est visible qu'après approbation.
            $table->string('statut', 20)->default('en_attente');
            $table->text('reponse_proprietaire')->nullable();
            $table->timestamp('reponse_le')->nullable();
            $table->uuid('moderateur_id')->nullable();

            // Anti-spam : empreinte IP + produit, sans stocker l'adresse en clair.
            $table->string('ip_hash', 64)->nullable();

            $table->timestamps();

            $table->index(['produit_id', 'statut']);
            $table->index(['institut_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avis_produits');
    }
};
