<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Date de la première transmission à la DGF. submitted_at change à chaque
 * nouvel envoi (file d'attente DGF) ; celle-ci reste fixe et dit si la
 * justification a été déposée dans le délai fixé sur le quitus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            $table->timestamp('first_submitted_at')->nullable();
        });

        if (Schema::hasColumn('federation_activities', 'submitted_at')) {
            DB::table('federation_activities')->whereNotNull('submitted_at')->update(['first_submitted_at' => DB::raw('submitted_at')]);
        }
    }

    public function down(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            $table->dropColumn('first_submitted_at');
        });
    }
};
