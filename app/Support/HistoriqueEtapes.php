<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\CampagneEtape;
use App\Models\Campaign;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Historique des étapes d'une campagne : enregistré à chaque changement d'étape (modèle Campaign) ;
 * pour une campagne antérieure à cet enregistrement, reconstitué depuis le journal d'activité.
 * L'enregistrement ne bloque jamais le circuit : une erreur est seulement signalée dans les journaux.
 */
final class HistoriqueEtapes
{
    /** Ferme le passage en cours et ouvre celui de l'étape actuelle (rien à ouvrir une fois la campagne terminée). */
    public static function noter(Campaign $campagne): void
    {
        rescue(function () use ($campagne) {
            $ouvert = CampagneEtape::where('campaign_id', $campagne->id)->whereNull('fin')->orderByDesc('debut')->orderByDesc('id')->first();
            $termine = $campagne->statut === 'termine';
            if ($ouvert && $ouvert->etape === (int) $campagne->etape && ! $termine) {
                return;
            }
            $ouvert?->update(['fin' => now()]);
            if (! $termine) {
                CampagneEtape::create(['campaign_id' => $campagne->id, 'etape' => (int) $campagne->etape, 'debut' => now()]);
            }
        });
    }

    /**
     * Passages successifs : [etape, debut, fin (null si en cours), jours].
     *
     * @return Collection<int, array{etape: int, debut: CarbonInterface, fin: ?CarbonInterface, jours: float}>
     */
    public static function pour(Campaign $campagne): Collection
    {
        $lignes = CampagneEtape::where('campaign_id', $campagne->id)->orderBy('debut')->orderBy('id')->get()
            ->map(fn (CampagneEtape $e) => ['etape' => $e->etape, 'debut' => $e->debut, 'fin' => $e->fin]);
        $source = 'historique';
        if ($lignes->isEmpty()) {
            $lignes = self::depuisJournal($campagne);
            $source = 'journal';
        }

        return $lignes->map(fn (array $l) => $l + ['jours' => $l['debut']->diffInMinutes($l['fin'] ?? now()) / 1440, 'source' => $source]);
    }

    /** Transitions lues dans le journal (descriptions des actions de la campagne). */
    private static function depuisJournal(Campaign $campagne): Collection
    {
        $entrees = ActivityLog::where(fn ($q) => $q->where(fn ($s) => $s->where('subject_type', 'campagne')->where('subject_id', $campagne->id))
            ->orWhere(fn ($s) => $s->whereNull('subject_type')->where('description', 'like', '%campagne '.$campagne->annee_n1.'%')))
            ->orderBy('created_at')->orderBy('id')->get(['action', 'description', 'created_at']);
        $passages = collect();
        $actuelle = null;
        foreach ($entrees as $entree) {
            $d = $entree->description;
            $etape = match (true) {
                str_contains($d, 'a créé la campagne') => 3,
                str_contains($d, 'a lancé la pondération') => 4,
                str_contains($d, 'a validé la pondération') => 5,
                str_contains($d, 'a confirmé la catégorisation') => 6,
                str_contains($d, 'a soumis la répartition') => 7,
                str_contains($d, 'a pré-validé la répartition') => 8,
                str_contains($d, 'a rejeté la répartition') => $actuelle === 9 ? 8 : 6,
                str_contains($d, 'a finalisé l\'arbitrage'), str_contains($d, 'a finalisé l’arbitrage') => 9,
                str_contains($d, 'a validé la répartition') => 10,
                str_contains($d, 'a organisé la session d\'arbitrage'), str_contains($d, 'a organisé la session d’arbitrage') => 11,
                default => null,
            };
            if ($etape === null || $etape === $actuelle) {
                continue;
            }
            if ($passages->isNotEmpty()) {
                $passages->push(array_merge($passages->pop(), ['fin' => $entree->created_at]));
            }
            $passages->push(['etape' => $etape, 'debut' => $entree->created_at, 'fin' => null]);
            $actuelle = $etape;
        }
        // Étape 12 : elle commence avec le premier quitus délivré.
        $premierQuitus = $campagne->allocations()->min('quitus_delivered_at');
        if ($passages->isNotEmpty() && $premierQuitus && $actuelle !== 12 && Carbon::parse($premierQuitus)->gt($passages->last()['debut'])) {
            $passages->push(array_merge($passages->pop(), ['fin' => Carbon::parse($premierQuitus)]));
            $passages->push(['etape' => 12, 'debut' => Carbon::parse($premierQuitus), 'fin' => null]);
        }
        if ($passages->isNotEmpty() && $campagne->statut === 'termine') {
            $fin = $campagne->allocations()->max('quitus_delivered_at');
            $passages->push(array_merge($passages->pop(), ['fin' => $fin ? Carbon::parse($fin) : $campagne->updated_at]));
        }

        return $passages->values();
    }
}
