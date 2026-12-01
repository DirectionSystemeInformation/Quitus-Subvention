<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Réglage de la plateforme (clé / valeur), modifiable par la DSHN. */
class Parametre extends Model
{
    protected $table = 'parametres';

    protected $primaryKey = 'cle';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['cle', 'valeur'];

    public static function valeur(string $cle, ?string $defaut = null): ?string
    {
        return static::query()->whereKey($cle)->value('valeur') ?? $defaut;
    }

    public static function definir(string $cle, ?string $valeur): void
    {
        static::query()->updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
    }
}
