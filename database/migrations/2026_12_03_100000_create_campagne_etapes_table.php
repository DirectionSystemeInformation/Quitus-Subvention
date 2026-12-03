<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique daté des étapes de chaque campagne (délais du circuit) : une ligne par passage dans une
 * étape, ouverte à l'entrée et fermée à la sortie (ou à la clôture de la campagne). Une étape peut avoir
 * plusieurs passages, par exemple une répartition renvoyée par le DG.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campagne_etapes')) {
            return;
        }
        Schema::create('campagne_etapes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->unsignedTinyInteger('etape');
            $table->dateTime('debut');
            $table->dateTime('fin')->nullable();
            $table->timestamps();
            $table->index(['campaign_id', 'debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campagne_etapes');
    }
};
