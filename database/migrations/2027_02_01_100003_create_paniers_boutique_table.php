<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paniers_boutique', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institut_id')->constrained('instituts')->cascadeOnDelete();
            $table->string('token', 48)->unique();
            // Empreinte du contact (anti-doublon) + contact chiffré (relance).
            $table->string('contact_hash', 64)->nullable();
            $table->text('contact_chiffre')->nullable();
            $table->json('panier');
            $table->decimal('total', 10, 2)->default(0);
            $table->timestamp('relance_envoyee_at')->nullable();
            $table->uuid('converti_commande_id')->nullable();
            $table->timestamps();

            $table->index(['institut_id', 'relance_envoyee_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paniers_boutique');
    }
};
