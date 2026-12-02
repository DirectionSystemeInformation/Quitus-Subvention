<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aide à la pondération : la plateforme propose une note par critère à partir du
 * dossier de la fédération (voir App\Support\PropositionPonderation).
 *
 * - ponderation_criteres.proposition : règle de proposition du critère (source de
 *   la donnée et seuils), réglable par la DSHN sur la page « Grille de pondération » ;
 * - campaign_allocations.criteres_propositions : propositions affichées lors du dernier
 *   enregistrement des notes (comparaison et traçabilité) ;
 * - campaign_allocations.criteres_commentaires : commentaire facultatif de la DSHN quand
 *   sa note s'écarte nettement de la proposition.
 *
 * Les critères de la grille officielle reçoivent leur source par défaut ; les seuils
 * par défaut sont calculés par la plateforme tant que la DSHN ne les a pas réglés.
 */
return new class extends Migration
{
    private const SOURCES = [
        'gouv_1' => 'assemblee_generale', 'gouv_2' => 'arrete', 'gouv_3' => 'taux_realisation',
        'gouv_4' => 'programme_budgetise', 'gouv_5' => 'part_femmes', 'gouv_6' => 'cadres_formes',
        'acti_1' => 'activites_nationales', 'acti_2' => 'competitions_hors_zone',
        'perf_1' => 'points_medailles', 'perf_2' => 'reprise', 'perf_3' => 'reprise', 'perf_4' => 'reprise', 'perf_5' => 'reprise',
        'fin_1' => 'part_partenaires', 'fin_2' => 'justifications_delai', 'fin_3' => 'part_fonds_propres',
        'couv_1' => 'reprise', 'infra_1' => 'reprise', 'infra_2' => 'reprise', 'infra_3' => 'reprise',
        'capa_1' => 'reprise', 'capa_2' => 'reprise', 'capa_3' => 'reprise',
    ];

    public function up(): void
    {
        if (Schema::hasTable('ponderation_criteres') && ! Schema::hasColumn('ponderation_criteres', 'proposition')) {
            Schema::table('ponderation_criteres', function (Blueprint $table) {
                $table->json('proposition')->nullable()->after('points_max');
            });
            foreach (self::SOURCES as $slug => $source) {
                DB::table('ponderation_criteres')->where('slug', $slug)->whereNull('proposition')
                    ->update(['proposition' => json_encode(['source' => $source])]);
            }
        }

        if (Schema::hasTable('campaign_allocations') && ! Schema::hasColumn('campaign_allocations', 'criteres_propositions')) {
            Schema::table('campaign_allocations', function (Blueprint $table) {
                $table->json('criteres_propositions')->nullable()->after('criteres_scores');
                $table->json('criteres_commentaires')->nullable()->after('criteres_propositions');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ponderation_criteres', 'proposition')) {
            Schema::table('ponderation_criteres', fn (Blueprint $table) => $table->dropColumn('proposition'));
        }
        if (Schema::hasColumn('campaign_allocations', 'criteres_propositions')) {
            Schema::table('campaign_allocations', fn (Blueprint $table) => $table->dropColumn(['criteres_propositions', 'criteres_commentaires']));
        }
    }
};
