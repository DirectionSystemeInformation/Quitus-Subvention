<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super administrateur (techniciens chargés de la maintenance) : rôle « superadmin », distinct de
 * l'administrateur métier (« admin », inchangé).
 *
 * mot_de_passe_a_changer : posé quand un mot de passe temporaire est remis (accès de secours) ;
 * le compte doit en choisir un nouveau à sa prochaine connexion.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('federation', 'dshn', 'admin', 'dg', 'comite_arbitrage', 'ministre', 'dgf', 'talents', 'superadmin') NOT NULL DEFAULT 'federation'");
        }

        if (! Schema::hasColumn('users', 'mot_de_passe_a_changer')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('mot_de_passe_a_changer')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'mot_de_passe_a_changer')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('mot_de_passe_a_changer');
            });
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("DELETE FROM users WHERE role = 'superadmin'");
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('federation', 'dshn', 'admin', 'dg', 'comite_arbitrage', 'ministre', 'dgf', 'talents') NOT NULL DEFAULT 'federation'");
        }
    }
};
