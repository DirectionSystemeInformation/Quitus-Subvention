<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Contribution des partenaires : un montant en FCFA (colonne décimale) au lieu d'un texte libre.
 * Les valeurs existantes écrites en chiffres (« 1 500 000 », « 1.500.000 », « 500000 FCFA ») sont converties ;
 * un texte libre n'est pas perdu : il passe dans les observations de la ligne.
 */
return new class extends Migration
{
    private const TABLES = ['budget_lines', 'federation_activities'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'contribution_partenaires')) {
                continue;
            }
            $observations = Schema::hasColumn($table, 'observations');
            DB::table($table)->whereNotNull('contribution_partenaires')->orderBy('id')
                ->each(function ($ligne) use ($table, $observations) {
                    $texte = trim((string) $ligne->contribution_partenaires);
                    $montant = $this->montant($texte);
                    $maj = ['contribution_partenaires' => $montant];
                    if ($montant === null && $texte !== '' && $observations) {
                        $maj['observations'] = Str::limit(trim(($ligne->observations ? $ligne->observations.' · ' : '').'Contribution des partenaires : '.$texte), 250, '…');
                    }
                    DB::table($table)->where('id', $ligne->id)->update($maj);
                });
            Schema::table($table, fn (Blueprint $t) => $t->decimal('contribution_partenaires', 14, 2)->nullable()->change());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'contribution_partenaires')) {
                Schema::table($table, fn (Blueprint $t) => $t->string('contribution_partenaires')->nullable()->change());
            }
        }
    }

    /** Montant en chiffres, ou null pour un texte libre. */
    private function montant(string $texte): ?string
    {
        $t = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $texte);
        $t = preg_replace('/(f\.?cfa|francs?cfa|francs?|f)$/iu', '', $t);
        if ($t === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $t)) {
            return str_replace(['.', ','], '', $t);
        }
        if (preg_match('/^\d+([.,]\d{1,2})?$/', $t)) {
            return str_replace(',', '.', $t);
        }

        return null;
    }
};
