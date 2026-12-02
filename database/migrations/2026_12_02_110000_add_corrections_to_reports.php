<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corrections ciblées : quand la DSHN renvoie un programme (budgétisé ou réaménagé),
 * elle signale les lignes à reprendre avec la correction attendue pour chacune.
 *
 * reports.corrections : { demandees_le, lignes: [{ cle « sous-axe|numéro », sous_axe,
 * sous_axe_label, numero, designation, montant, commentaire }] }. Les lignes d'un
 * programme sont recréées à chaque enregistrement : la clé et la désignation copiée
 * permettent de les retrouver dans le formulaire de la fédération, puis à la DSHN de
 * vérifier les corrections au nouvel examen. Effacées à la validation du document.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reports') && ! Schema::hasColumn('reports', 'corrections')) {
            Schema::table('reports', function (Blueprint $table) {
                $table->json('corrections')->nullable()->after('rejection_reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reports', 'corrections')) {
            Schema::table('reports', fn (Blueprint $table) => $table->dropColumn('corrections'));
        }
    }
};
