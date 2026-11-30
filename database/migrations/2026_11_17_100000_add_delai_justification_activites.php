<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Délai de soumission des pièces justificatives d'une activité réalisée.
 *
 * - parametres : réglages modifiables par la DSHN (ici la durée du délai, 1 mois par défaut) ;
 * - federation_activities.delai_depuis : point de départ du délai = date de déclaration de
 *   l'activité, ou date du rejet par la DGF (nouveau délai pour corriger).
 *
 * Activités existantes : le délai part de la mise en service de la règle, pour ne pénaliser
 * aucune fédération sur des activités déclarées avant qu'elle existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parametres')) {
            Schema::create('parametres', function (Blueprint $table) {
                $table->id();
                $table->string('cle', 100)->unique();
                $table->text('valeur')->nullable();
                $table->timestamps();
            });
        }

        DB::table('parametres')->insertOrIgnore([
            'cle' => 'delai_justification_mois', 'valeur' => '1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('federation_activities', function (Blueprint $table) {
            $table->timestamp('delai_depuis')->nullable()->after('submitted_at');
        });

        DB::table('federation_activities')->whereNull('delai_depuis')->update(['delai_depuis' => now()]);
    }

    public function down(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            $table->dropColumn('delai_depuis');
        });
        Schema::dropIfExists('parametres');
    }
};
