<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rappels envoyés à la fédération avant l'échéance du délai de justification :
 * une fois à 7 jours de l'échéance, une fois la veille. Remis à zéro quand un rejet
 * de la DGF ouvre un nouveau délai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            if (! Schema::hasColumn('federation_activities', 'rappel_j7_at')) {
                $table->timestamp('rappel_j7_at')->nullable();
            }
            if (! Schema::hasColumn('federation_activities', 'rappel_j1_at')) {
                $table->timestamp('rappel_j1_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            $table->dropColumn(['rappel_j7_at', 'rappel_j1_at']);
        });
    }
};
