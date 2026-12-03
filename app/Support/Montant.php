<?php

namespace App\Support;

/**
 * Montant saisi en FCFA : « 1 500 000 », « 1.500.000 », « 1500000 FCFA » deviennent « 1500000 ».
 * Un texte libre est rendu tel quel, pour que la validation (numérique) le refuse avec un message clair.
 */
final class Montant
{
    public static function normaliser(mixed $valeur): mixed
    {
        if (! is_string($valeur)) {
            return $valeur;
        }
        $texte = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $valeur);
        $texte = preg_replace('/(f\.?cfa|francs?cfa|francs?|f)$/iu', '', $texte);
        if ($texte === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $texte)) {
            return str_replace(['.', ','], '', $texte);
        }
        if (preg_match('/^\d+([.,]\d{1,2})?$/', $texte)) {
            return str_replace(',', '.', $texte);
        }

        return $valeur;
    }
}
