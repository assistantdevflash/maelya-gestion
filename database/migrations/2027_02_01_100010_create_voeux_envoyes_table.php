<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trace d'envoi des vœux de nouvel an : un seul e-mail par établissement et
 * par année (contrainte unique), même si la commande est relancée chaque jour
 * de janvier par le planificateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voeux_envoyes')) {
            return;
        }

        Schema::create('voeux_envoyes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institut_id')->constrained('instituts')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->timestamp('envoye_le');
            $table->timestamps();

            $table->unique(['institut_id', 'annee']);
            $table->index('annee');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voeux_envoyes');
    }
};
