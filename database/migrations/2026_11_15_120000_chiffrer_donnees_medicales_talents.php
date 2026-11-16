<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chiffrement des données médicales (blessure, localisation, avis du médecin) :
 * illisibles dans la base, une sauvegarde ou un vol de données sans la clé APP_KEY.
 * Les colonnes passent en TEXT car une valeur chiffrée est plus longue que le texte d'origine.
 */
return new class extends Migration
{
    private const COLONNES = ['type_blessure', 'localisation', 'avis_medical'];

    public function up(): void
    {
        Schema::table('talent_suivis_medicaux', function (Blueprint $table) {
            $table->text('type_blessure')->nullable()->change();
            $table->text('localisation')->nullable()->change();
        });

        \App\Casts\ChiffrementProgressif::oublier();
        $this->convertir(fn (string $valeur) => $this->estChiffre($valeur) ? $valeur : Crypt::encryptString($valeur));
    }

    public function down(): void
    {
        $this->convertir(fn (string $valeur) => $this->estChiffre($valeur) ? Crypt::decryptString($valeur) : $valeur);

        Schema::table('talent_suivis_medicaux', function (Blueprint $table) {
            $table->string('type_blessure')->nullable()->change();
            $table->string('localisation')->nullable()->change();
        });
        \App\Casts\ChiffrementProgressif::oublier();
    }

    /**
     * Conversion dans une transaction : en cas d'erreur, aucune ligne n'est à moitié traitée.
     * Rejouable sans risque : une valeur déjà chiffrée n'est pas chiffrée une seconde fois.
     */
    private function convertir(callable $transformer): void
    {
        DB::transaction(fn () => DB::table('talent_suivis_medicaux')->lazyById()->each(function ($ligne) use ($transformer) {
            $valeurs = [];
            foreach (self::COLONNES as $colonne) {
                if ($ligne->$colonne !== null && $ligne->$colonne !== '') {
                    $valeurs[$colonne] = $transformer($ligne->$colonne);
                }
            }
            if ($valeurs) {
                DB::table('talent_suivis_medicaux')->where('id', $ligne->id)->update($valeurs);
            }
        }));
    }

    private function estChiffre(string $valeur): bool
    {
        try {
            Crypt::decryptString($valeur);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
