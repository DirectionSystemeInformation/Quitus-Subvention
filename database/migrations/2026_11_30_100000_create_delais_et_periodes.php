<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Délais paramétrés par la DSHN et période de réalisation des activités.
 *
 * - budget_lines.date_fin : fin de la période prévue (budget_lines.date en est le début) ;
 * - campaign_allocations.delai_justification_jours : délai figé sur le quitus
 *   (pièces à déposer N jours après la fin réelle de chaque activité) ;
 * - sessions_depot : session de dépôt d'un programme budgétisé (ouverture, clôture) ;
 * - parametres : réglages de la plateforme (délai de justification par défaut…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_lines', function (Blueprint $table) {
            $table->date('date_fin')->nullable();
        });

        Schema::table('campaign_allocations', function (Blueprint $table) {
            $table->unsignedSmallInteger('delai_justification_jours')->nullable();
        });

        Schema::create('sessions_depot', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->unsignedSmallInteger('annee');
            $table->date('ouvre_le');
            $table->date('ferme_le');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'annee']);
        });

        Schema::create('parametres', function (Blueprint $table) {
            $table->string('cle', 80)->primary();
            $table->string('valeur', 255)->nullable();
            $table->timestamps();
        });

        DB::table('parametres')->insert(['cle' => 'delai_justification_jours', 'valeur' => '30', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres');
        Schema::dropIfExists('sessions_depot');
        Schema::table('campaign_allocations', function (Blueprint $table) {
            $table->dropColumn('delai_justification_jours');
        });
        Schema::table('budget_lines', function (Blueprint $table) {
            $table->dropColumn('date_fin');
        });
    }
};
