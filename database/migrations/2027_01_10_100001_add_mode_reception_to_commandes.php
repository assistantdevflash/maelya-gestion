<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commandes', function (Blueprint $table) {
            // Livraison à domicile ou retrait en boutique (click & collect).
            // Défaut `livraison` : les commandes déjà enregistrées gardent leur
            // fonctionnement d'origine.
            $table->string('mode_reception', 20)->default('livraison')->after('client_adresse');

            // Une commande en retrait n'a pas d'adresse : la colonne doit
            // accepter NULL (elle était NOT NULL depuis la création de la table).
            $table->string('client_adresse')->nullable()->change();

            // Tournée / filtres du gérant par date et par créneau.
            $table->index(
                ['institut_id', 'date_livraison_prevue', 'creneau_livraison'],
                'commandes_tournee_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('commandes', function (Blueprint $table) {
            $table->dropIndex('commandes_tournee_index');
            $table->dropColumn('mode_reception');
        });

        // Remise en NOT NULL : les commandes en retrait n'ont pas d'adresse,
        // on les marque vide pour ne pas bloquer le rollback.
        \Illuminate\Support\Facades\DB::table('commandes')
            ->whereNull('client_adresse')
            ->update(['client_adresse' => '']);

        Schema::table('commandes', function (Blueprint $table) {
            $table->string('client_adresse')->nullable(false)->change();
        });
    }
};
