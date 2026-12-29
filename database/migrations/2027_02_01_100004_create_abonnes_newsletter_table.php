<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abonnes_newsletter', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('institut_id')->constrained('instituts')->cascadeOnDelete();
            $table->string('email');
            $table->timestamp('optin_le')->nullable();
            $table->timestamp('desinscrit_le')->nullable();
            $table->timestamps();

            $table->unique(['institut_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abonnes_newsletter');
    }
};
