<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Journal d'activité : les sauvegardes lancées à la main étaient notées avec le nom technique de la copie
 * (« a lancé une sauvegarde de la plateforme (base-2026-12-03-163301.sql.gz) »). Le nom est retiré :
 * il n'apporte rien aux administrateurs et la copie se retrouve par sa date.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('activity_logs')
            ->where('description', 'like', 'a lancé une sauvegarde de la plateforme (%')
            ->update(['description' => 'a lancé une sauvegarde de la plateforme']);
    }

    public function down(): void
    {
        // Rien à rétablir : le nom de la copie n'est pas conservé.
    }
};
