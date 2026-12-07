<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // PDF de l'arrêté de validation du MSJE joint à la demande de compte (disque privé « local »).
            $table->string('arrete_fichier')->nullable()->after('arrete_date');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('arrete_fichier');
        });
    }
};
