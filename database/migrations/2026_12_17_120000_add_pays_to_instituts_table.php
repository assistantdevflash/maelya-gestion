<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('instituts', 'pays')) {
            Schema::table('instituts', function (Blueprint $table) {
                $table->string('pays', 100)->nullable()->after('ville');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('instituts', 'pays')) {
            Schema::table('instituts', function (Blueprint $table) {
                $table->dropColumn('pays');
            });
        }
    }
};
