<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Une activité réalisée justifie une activité du programme réaménagé (ligne
     * budgétaire figurant sur le quitus). Une seule justification par ligne.
     */
    public function up(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            $table->foreignId('programme_line_id')->nullable()->after('budget_line_id')
                ->constrained('budget_lines')->nullOnDelete();
            $table->unique('programme_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('federation_activities', function (Blueprint $table) {
            $table->dropUnique(['programme_line_id']);
            $table->dropConstrainedForeignId('programme_line_id');
        });
    }
};
