<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            if (! Schema::hasColumn('produits', 'slug')) {
                $table->string('slug')->nullable()->after('nom');
                $table->index(['institut_id', 'slug']);
            }
        });

        Schema::table('categories_produits', function (Blueprint $table) {
            if (! Schema::hasColumn('categories_produits', 'slug')) {
                $table->string('slug')->nullable()->after('nom');
                $table->index(['institut_id', 'slug']);
            }
        });

        // Backfill : les fiches existantes reçoivent un slug unique par établissement.
        foreach (['produits', 'categories_produits'] as $table) {
            $vus = [];

            DB::table($table)->whereNull('slug')->orderBy('created_at')->get(['id', 'institut_id', 'nom'])
                ->each(function ($ligne) use ($table, &$vus) {
                    $base = Str::slug((string) $ligne->nom) ?: 'element';
                    $slug = $base;
                    $cle = $ligne->institut_id . '|' . $slug;
                    $i = 2;

                    while (isset($vus[$cle]) || DB::table($table)
                        ->where('institut_id', $ligne->institut_id)->where('slug', $slug)->exists()) {
                        $slug = $base . '-' . $i;
                        $cle = $ligne->institut_id . '|' . $slug;
                        $i++;
                    }

                    $vus[$cle] = true;
                    DB::table($table)->where('id', $ligne->id)->update(['slug' => $slug]);
                });
        }
    }

    public function down(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            if (Schema::hasColumn('produits', 'slug')) {
                $table->dropIndex(['institut_id', 'slug']);
                $table->dropColumn('slug');
            }
        });

        Schema::table('categories_produits', function (Blueprint $table) {
            if (Schema::hasColumn('categories_produits', 'slug')) {
                $table->dropIndex(['institut_id', 'slug']);
                $table->dropColumn('slug');
            }
        });
    }
};
