<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alertes_stock', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institut_id')->constrained('instituts')->cascadeOnDelete();
            $table->foreignUuid('produit_id')->constrained('produits')->cascadeOnDelete();

            // Contact normalisé (e-mail en minuscules ou 8 derniers chiffres du
            // téléphone) : sert de clé anti-doublon.
            $table->string('contact', 255);
            $table->string('email')->nullable();
            $table->string('telephone', 30)->nullable();

            $table->timestamp('envoye_le')->nullable();
            $table->timestamps();

            $table->unique(['produit_id', 'contact']);
            $table->index(['produit_id', 'envoye_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alertes_stock');
    }
};
