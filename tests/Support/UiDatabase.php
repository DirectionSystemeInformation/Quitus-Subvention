<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class UiDatabase
{
    // A portable test schema avoids the historical MySQL-only role migrations.
    public static function create(): void
    {
        $database = str_replace('\\', '/', DB::connection()->getDatabaseName());
        $temporaryPrefix = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/').'/quitus-ui-';
        if (DB::getDriverName() !== 'sqlite' || ($database !== ':memory:' && ! str_starts_with($database, $temporaryPrefix))) {
            throw new \RuntimeException('UI fixtures require an isolated SQLite database.');
        }
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('federation');
            $table->string('status')->default('active');
            $table->string('federation_name')->nullable();
            $table->string('arrete_numero')->nullable();
            $table->date('arrete_date')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        // Liens de réinitialisation du mot de passe (table créée par la première migration de Laravel)
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->unsignedSmallInteger('year');
            $table->enum('status', ['soumis', 'valide', 'rejete'])->default('soumis');
            $table->string('file_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_09_08_000001_allow_draft_status_on_reports_table.php'))->up();
        foreach ([
            '2026_07_21_120631_create_canvas_axes_table.php',
            '2026_07_21_120631_create_canvas_sous_axes_table.php',
            '2026_07_13_205820_create_budget_lines_table.php',
            '2026_07_27_220945_create_campaigns_table.php',
            '2026_07_27_220946_create_campaign_allocations_table.php',
            '2026_07_22_094249_create_activity_logs_table.php',
            '2026_09_07_133908_create_federation_activities_table.php',
            '2026_09_07_133909_create_federation_activity_documents_table.php',
            '2026_11_16_100000_add_programme_line_id_to_federation_activities_table.php',
            '2026_11_16_120000_add_first_submitted_at_to_federation_activities_table.php',
            '2026_09_30_120000_create_ouvertures_saisie_table.php',
            '2026_11_30_100000_create_delais_et_periodes.php',
            '2026_11_30_110000_create_fiches_renseignement_table.php',
            '2026_12_01_100000_create_avis_tables.php',
            '2026_12_01_120000_enrichir_journal_activite.php',
            '2026_12_02_100000_add_propositions_ponderation.php',
            '2026_12_02_110000_add_corrections_to_reports.php',
            '2026_12_03_100000_create_campagne_etapes_table.php',
            '2026_12_03_110000_passer_campagnes_etape_douze.php',
            '2026_12_03_120000_contribution_partenaires_numerique.php',
            '2026_12_04_100000_ajouter_role_superadmin.php',
            '2026_12_07_100000_add_arrete_fichier_to_users_table.php',
            '2026_12_09_100000_add_demande_corrigee_at_to_users_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('budget_lines', function (Blueprint $table) {
            $table->string('axe_label')->nullable();
            $table->foreignId('canvas_sous_axe_id')->nullable()->constrained('canvas_sous_axes')->nullOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained('federation_activities')->nullOnDelete();
        });

        // Portail « Suivi des talents » (migrations portables MySQL / SQLite)
        foreach ([
            '2026_10_26_200000_create_talent_permission_tables.php',
            '2026_10_26_200100_create_talent_referentiel_tables.php',
            '2026_10_26_200200_create_talents_tables.php',
            '2026_10_26_200300_create_talent_suivi_tables.php',
            '2026_11_15_120000_chiffrer_donnees_medicales_talents.php',
            '2026_11_15_130000_create_security_events_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }
}
