<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Réglages de la plateforme modifiables par la DSHN (clé / valeur), mis en cache.
 */
class Parametre extends Model
{
    protected $table = 'parametres';

    protected $fillable = ['cle', 'valeur'];

    private const CACHE = 'parametres';

    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        try {
            $tous = Cache::rememberForever(self::CACHE, fn () => static::pluck('valeur', 'cle')->all());
        } catch (Throwable) {
            return $defaut; // base pas encore migrée : valeur par défaut
        }

        return $tous[$cle] ?? $defaut;
    }

    public static function definir(string $cle, mixed $valeur): void
    {
        static::updateOrCreate(['cle' => $cle], ['valeur' => (string) $valeur]);
        Cache::forget(self::CACHE);
    }
}
