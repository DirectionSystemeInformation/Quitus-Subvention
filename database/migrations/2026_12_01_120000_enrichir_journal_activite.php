<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Traçabilité : le journal d'activité indique désormais sur quoi porte chaque action
 * (type d'élément + identifiant), la fédération concernée, l'adresse IP de l'auteur et,
 * pour une modification, les valeurs avant / après.
 *
 * - description passe en TEXT : un motif de rejet (jusqu'à 500 caractères) dépassait les
 *   255 caractères de la colonne et faisait échouer l'enregistrement sous MySQL strict ;
 * - index sur created_at : filtres par période rapides, même après des années de journal ;
 * - lignes existantes : type et fédération déduits quand la description est sans ambiguïté.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->text('description')->change();
            if (! Schema::hasColumn('activity_logs', 'subject_type')) {
                $table->string('subject_type', 40)->nullable()->after('subject_id');
                $table->unsignedBigInteger('federation_id')->nullable()->after('subject_name');
                $table->string('ip', 45)->nullable()->after('description');
                $table->json('details')->nullable()->after('ip');
                $table->index(['subject_type', 'subject_id']);
                $table->index('federation_id');
                $table->index('created_at');
            }
        });

        $this->completerLignesExistantes();
    }

    private function completerLignesExistantes(): void
    {
        $lignes = DB::table('activity_logs')->whereNull('subject_type')->whereNotNull('subject_id')->get(['id', 'subject_id', 'description']);

        foreach ($lignes as $ligne) {
            $description = $ligne->description;
            [$type, $federation] = match (true) {
                str_contains($description, "l'activité") => ['activite', DB::table('federation_activities')->where('id', $ligne->subject_id)->value('user_id')],
                (bool) preg_match('/(validé|rejeté) le (rapport|programme|projet)/iu', $description) => ['document', DB::table('reports')->where('id', $ligne->subject_id)->value('user_id')],
                str_contains($description, 'quitus') || str_contains($description, 'ouverture exceptionnelle') => ['federation', $ligne->subject_id],
                (bool) preg_match('/la campagne|la répartition|la pondération|la catégorisation|l\'arbitrage|barème/u', $description) => ['campagne', null],
                str_contains($description, 'fiche de renseignement') => ['federation', $ligne->subject_id],
                str_contains($description, 'compte') || str_contains($description, 'mot de passe') || str_contains($description, 'informations') || str_contains($description, 'la saisie') => [
                    DB::table('users')->where('id', $ligne->subject_id)->value('role') === 'federation' ? 'federation' : 'compte',
                    DB::table('users')->where('id', $ligne->subject_id)->where('role', 'federation')->value('id'),
                ],
                default => [null, null],
            };

            if ($type) {
                DB::table('activity_logs')->where('id', $ligne->id)->update(['subject_type' => $type, 'federation_id' => $federation]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id']);
            $table->dropIndex(['federation_id']);
            $table->dropIndex(['created_at']);
            $table->dropColumn(['subject_type', 'federation_id', 'ip', 'details']);
        });
    }
};
