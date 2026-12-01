<?php

namespace App\Support;

use App\Http\Controllers\Dshn\ActivityLogController;
use App\Models\ActivityLog;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Rapport d'audit d'une période (PDF remis à un contrôleur) : synthèse des actions du journal
 * d'activité, décisions, actions sensibles et, pour l'administration, synthèse de sécurité.
 */
final class RapportAudit
{
    public static function construire(Carbon $du, Carbon $au, bool $avecSecurite): array
    {
        $periode = [$du->copy()->startOfDay(), $au->copy()->endOfDay()];
        $logs = ActivityLog::with('causer')->whereBetween('created_at', $periode)->orderBy('created_at')->orderBy('id')->get();

        $profil = fn (ActivityLog $l) => $l->causer ? PlatformNavigation::roleLabel($l->causer) : ($l->causer_name ? 'Compte supprimé' : 'Système');

        $sensibles = $logs->filter(fn (ActivityLog $l) => $l->action === 'deleted'
            || in_array($l->subject_type, ['compte', 'parametre'], true)
            || ($l->subject_type === 'federation' && in_array($l->action, ['updated', 'rejected'], true))
            || str_contains($l->description, 'ouverture exceptionnelle') || str_contains($l->description, 'ouvert exceptionnellement'))
            ->values();

        $decisions = $logs->whereIn('action', ['validated', 'rejected'])
            ->groupBy(fn (ActivityLog $l) => $l->typeLibelle() ?? 'Autre')
            ->map(fn ($g) => ['validees' => $g->where('action', 'validated')->count(), 'rejetees' => $g->where('action', 'rejected')->count()])
            ->sortKeys();

        $rapport = [
            'du' => $du, 'au' => $au, 'genere_le' => now(), 'genere_par' => auth()->user(),
            'total' => $logs->count(),
            'acteurs' => $logs->pluck('causer_id')->filter()->unique()->count(),
            'federations' => $logs->pluck('federation_id')->filter()->unique()->count(),
            'par_action' => collect(ActivityLogController::ACTIONS)->map(fn ($libelle, $cle) => $logs->where('action', $cle)->count())
                ->filter()->mapWithKeys(fn ($n, $cle) => [ActivityLogController::ACTIONS[$cle] => $n])->all(),
            'par_profil' => $logs->groupBy($profil)->map->count()->sortDesc()->all(),
            'par_type' => $logs->groupBy(fn (ActivityLog $l) => $l->typeLibelle() ?? 'Non précisé')->map->count()->sortDesc()->all(),
            'par_mois' => $logs->groupBy(fn (ActivityLog $l) => $l->created_at->format('Y-m'))->map->count()->sortKeys()
                ->mapWithKeys(fn ($n, $mois) => [ucfirst(Carbon::createFromFormat('Y-m', $mois)->locale('fr')->translatedFormat('F Y')) => $n])->all(),
            'acteurs_principaux' => $logs->filter(fn ($l) => $l->causer_id)->groupBy('causer_id')
                ->map(fn ($g) => ['nom' => $g->first()->causer_name, 'profil' => $profil($g->first()), 'actions' => $g->count(),
                    'validations' => $g->where('action', 'validated')->count(), 'rejets' => $g->where('action', 'rejected')->count()])
                ->sortByDesc('actions')->take(10)->values()->all(),
            'decisions' => $decisions->all(),
            'sensibles' => $sensibles->take(150),
            'sensibles_total' => $sensibles->count(),
            'securite' => null,
        ];

        if ($avecSecurite) {
            $evenements = SecurityEvent::whereBetween('created_at', $periode)->get();
            $compte = fn (string $type) => $evenements->where('type', $type)->sum(fn ($e) => $e->occurrences());
            $rapport['securite'] = [
                'connexions' => $compte('connexion_reussie'),
                'echecs' => $compte('connexion_echouee'),
                'blocages' => $compte('connexion_bloquee'),
                'refus' => $compte('acces_refuse'),
                'critiques' => $evenements->where('niveau', 'critique')->count(),
                'droits' => $evenements->whereIn('type', ['droits_modifies', 'compte_cree', 'compte_supprime'])->count(),
                'ip' => $evenements->whereIn('type', ['connexion_echouee', 'connexion_bloquee', 'acces_refuse', 'jeton_csrf_invalide', 'ip_non_autorisee', 'attaque_force_brute'])
                    ->groupBy('ip')->map(fn ($g) => $g->sum(fn ($e) => $e->occurrences()))->sortDesc()->take(5)->all(),
                'evenements_critiques' => SecurityEvent::with('user')->whereBetween('created_at', $periode)->where('niveau', 'critique')->latest('id')->take(50)->get(),
            ];
        }

        return $rapport;
    }

    public static function nomFichier(Carbon $du, Carbon $au): string
    {
        return 'rapport-audit-'.$du->format('Y-m-d').'-au-'.$au->format('Y-m-d').'.pdf';
    }

    /** Libellé lisible d'un compte (pour l'en-tête). */
    public static function auteur(?User $user): string
    {
        return $user ? $user->name.' ('.PlatformNavigation::roleLabel($user).')' : 'Plateforme';
    }
}
