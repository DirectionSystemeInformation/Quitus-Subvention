<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fiche de renseignement : évaluation annuelle d'exécution du programme
 * d'activités d'une fédération (modèle DSHN). Remplie par la fédération,
 * vérifiée, modifiable et validée par la DSHN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiches_renseignement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->string('statut', 20)->default('brouillon');
            $table->json('donnees')->nullable();
            $table->string('motif_correction', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'annee']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiches_renseignement');
    }
};
