<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal de sécurité : connexions, échecs, blocages, accès refusés, changements de droits...
 * Distinct du journal des actions métier (activity_logs), conservé un an.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60)->index();
            $table->string('niveau', 20)->index(); // info, avertissement, critique
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('identifiant')->nullable(); // identifiant saisi (tentatives sur des comptes inexistants)
            $table->string('ip', 45)->nullable()->index();
            $table->string('user_agent')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('description');
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
