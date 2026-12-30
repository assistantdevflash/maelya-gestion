<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Code client lisible et unique par établissement (CL-0001, CL-0002…).
 *
 * L'écran affichait jusqu'ici `substr(clients.id, 0, 12)` : les 12 premiers
 * caractères d'un UUID v7, donc un horodatage hexadécimal tronqué — deux
 * clients créés le même jour avaient un « code » quasi identique et rien ne
 * permettait de le rechercher. La colonne existe maintenant pour de vrai :
 * elle est générée à la création, reprise dans la recherche (liste, caisse,
 * recherche globale), la fiche et les PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clients')) {
            return;
        }

        if (! Schema::hasColumn('clients', 'code_client')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('code_client', 20)->nullable()->after('id');
            });
        }

        // Reprise des clients existants : numérotation par établissement dans
        // l'ordre de création (les clients supprimés restent numérotés).
        $instituts = DB::table('clients')->select('institut_id')->distinct()->pluck('institut_id');

        foreach ($instituts as $institutId) {
            $compteur = 0;

            $ids = DB::table('clients')
                ->where('institut_id', $institutId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids as $id) {
                $compteur++;
                DB::table('clients')
                    ->where('id', $id)
                    ->whereNull('code_client')
                    ->update(['code_client' => sprintf('CL-%04d', $compteur)]);
            }
        }

        Schema::table('clients', function (Blueprint $table) {
            $table->unique(['institut_id', 'code_client'], 'clients_institut_code_client_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('clients') || ! Schema::hasColumn('clients', 'code_client')) {
            return;
        }

        Schema::table('clients', function (Blueprint $table) {
            $table->dropUnique('clients_institut_code_client_unique');
            $table->dropColumn('code_client');
        });
    }
};
