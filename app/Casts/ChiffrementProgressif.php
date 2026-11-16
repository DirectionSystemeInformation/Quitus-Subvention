<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Chiffrement des données sensibles, sans rupture pendant la mise à jour d'un poste ou d'un serveur :
 * - lecture : une valeur chiffrée est déchiffrée, une ancienne valeur en clair est rendue telle quelle ;
 * - écriture : la valeur n'est chiffrée qu'une fois la migration de chiffrement passée (colonnes
 *   élargies), sinon elle est enregistrée comme avant ; la migration la chiffrera ensuite.
 * Ainsi, récupérer le code sans lancer immédiatement « php artisan migrate » ne casse rien.
 */
class ChiffrementProgressif implements CastsAttributes
{
    private static ?bool $actif = null;

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value; // donnée antérieure au chiffrement
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return self::actif() ? Crypt::encryptString((string) $value) : (string) $value;
    }

    /**
     * La migration de chiffrement a-t-elle été jouée sur cette base ? Elle élargit les colonnes en TEXT,
     * seule taille capable de recevoir une valeur chiffrée. Vérifié une fois par requête.
     */
    public static function actif(): bool
    {
        if (self::$actif !== null) {
            return self::$actif;
        }

        try {
            return self::$actif = in_array(strtolower(Schema::getColumnType('talent_suivis_medicaux', 'type_blessure')), ['text', 'mediumtext', 'longtext'], true);
        } catch (Throwable) {
            return self::$actif = false;
        }
    }

    /** Remise à zéro (tests, migration). */
    public static function oublier(): void
    {
        self::$actif = null;
    }
}
