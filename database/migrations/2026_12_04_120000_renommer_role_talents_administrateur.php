<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Portail « Suivi des talents » : le rôle de l'administrateur (toutes les permissions) s'appelait
 * « Super administrateur », ce qui le confondait avec le super administrateur technique de la plateforme.
 * Il devient « Administrateur » ; ses permissions et ses comptes ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->renommer('Super administrateur', 'Administrateur');
    }

    public function down(): void
    {
        $this->renommer('Administrateur', 'Super administrateur');
    }

    private function renommer(string $ancien, string $nouveau): void
    {
        $table = config('permission.table_names.roles', 'talent_roles');
        if (DB::table($table)->where('name', $nouveau)->exists()) {
            return;
        }
        DB::table($table)->where('name', $ancien)->update(['name' => $nouveau]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
