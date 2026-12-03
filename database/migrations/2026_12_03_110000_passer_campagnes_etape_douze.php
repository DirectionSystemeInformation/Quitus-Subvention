<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 12 (délivrance du quitus) : une campagne y passe désormais au premier quitus délivré. Les campagnes
 * restées à l'étape 11 alors qu'au moins un quitus est délivré y passent maintenant ; leur historique
 * d'étapes, s'il existe, est fermé à la date du premier quitus.
 */
return new class extends Migration
{
    public function up(): void
    {
        $quitus = DB::table('campaign_allocations')->whereNotNull('quitus_delivered_at')
            ->selectRaw('campaign_id, MIN(quitus_delivered_at) as premier, MAX(quitus_delivered_at) as dernier')->groupBy('campaign_id')->get()->keyBy('campaign_id');
        $campagnes = DB::table('campaigns')->where('etape', 11)->whereIn('id', $quitus->keys())->get(['id', 'statut']);

        foreach ($campagnes as $campagne) {
            DB::table('campaigns')->where('id', $campagne->id)->update(['etape' => 12]);
            if (! Schema::hasTable('campagne_etapes')) {
                continue;
            }
            $dates = $quitus[$campagne->id];
            $ouvert = DB::table('campagne_etapes')->where('campaign_id', $campagne->id)->where('etape', 11)->orderByDesc('debut')->first();
            if ($ouvert && ($ouvert->fin === null || $ouvert->fin > $dates->premier)) {
                DB::table('campagne_etapes')->where('id', $ouvert->id)->update(['fin' => $dates->premier]);
                DB::table('campagne_etapes')->insert(['campaign_id' => $campagne->id, 'etape' => 12, 'debut' => $dates->premier,
                    'fin' => $campagne->statut === 'termine' ? $dates->dernier : null, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('campaigns')->where('etape', 12)->update(['etape' => 11]);
        if (Schema::hasTable('campagne_etapes')) {
            DB::table('campagne_etapes')->where('etape', 12)->delete();
        }
    }
};
