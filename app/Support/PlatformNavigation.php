<?php

namespace App\Support;

use App\Models\User;

final class PlatformNavigation
{
    public static function roleLabel(User $user): string
    {
        return match ($user->role) {
            'federation' => 'Espace fédération',
            'admin' => 'Administration',
            'superadmin' => 'Super administrateur',
            'dshn' => 'Instruction DSHN',
            'dgf' => 'Contrôle DGF',
            'dg' => 'Direction générale',
            'comite_arbitrage' => 'Comité d’arbitrage',
            'ministre' => 'Cabinet du ministre',
            default => 'Mon espace',
        };
    }

    /**
     * Each item is [active key, route, label, icon, optional badge key] ; the route
     * is a name, or [name, parameters].
     */
    public static function groups(User $user): array
    {
        if ($user->isFederation()) {
            return ['Mon suivi' => [
                ['dashboard', 'dashboard', 'Mon dossier', 'grid'],
                ['reports', ['documents.index', ['type' => 'rapport_activite']], 'Rapports d’activité', 'file'],
                ['programmes', ['documents.index', ['type' => 'programme_budgetise']], 'Programmes budgétisés', 'clipboard'],
                ['activities', 'activities.index', 'Activités réalisées', 'check'],
                ['fiche', 'fiche.index', 'Fiche de renseignement', 'edit'],
                ['statistiques', 'statistiques.federation', 'Mes statistiques', 'chart'],
            ]];
        }

        if ($user->isDshn()) {
            // Mêmes écrans pour la DSHN et l'administration, sous deux préfixes d'URL (/dshn et /admin).
            $prefix = $user->isAdmin() ? 'admin.' : 'dshn.';
            $groups = ['Traitement' => [
                ['dshn-dashboard', $prefix.'dashboard', 'Tableau de bord', 'grid'],
                ['reports', $prefix.'reports.index', 'Rapports d’activité', 'file', 'reports'],
                ['programmes', $prefix.'programmes.index', 'Programmes budgétisés', 'clipboard', 'programmes'],
                ['federations', $prefix.'federations.index', 'Fédérations', 'users', 'federations'],
                ['fiches', $prefix.'fiches.index', 'Fiches de renseignement', 'edit'],
            ]];
            if ($user->isAdmin()) {
                $groups['Traitement'][] = ['dgf-activities', 'dgf.activities.index', 'Contrôle des activités', 'check', 'dgf'];
            }
            $groups['Pilotage'] = [
                ['campagnes', 'campagnes.index', 'Campagnes de subvention', 'calendar'],
                ['statistiques', $prefix.'statistiques', 'Statistiques', 'chart'],
            ];
            if (! $user->isAdmin()) {
                $groups['Pilotage'][] = ['activity-log', 'dshn.activity-log.index', 'Journal d’activité', 'clock'];
            }
            $groups['Référentiels'] = [
                ['canevas', $prefix.'canevas.index', 'Canevas des activités', 'list'],
                ['ponderation', $prefix.'ponderation.index', 'Grille de pondération', 'scales'],
                ['delais', $prefix.'delais.index', 'Délais et sessions', 'clock'],
            ];
            // Volet Administration : super administrateur uniquement.
            if ($user->isSuperAdmin()) {
                $groups['Administration'] = [
                    ['users', 'admin.users.index', 'Comptes agents', 'users'],
                    ['activity-log', 'admin.activity-log.index', 'Journal d’activité', 'clock'],
                    ['plateforme', 'admin.plateforme', 'Statistiques de la plateforme', 'chart'],
                ];
            }
            // Actions techniques : super administrateur uniquement.
            if ($user->isSuperAdmin()) {
                $groups['Technique'] = [
                    ['securite', 'admin.securite.index', 'Journal de sécurité', 'lock'],
                    ['sauvegardes', 'admin.sauvegardes.index', 'Sauvegardes', 'database'],
                ];
            }

            return $groups;
        }

        if ($user->isDgf()) {
            return ['Contrôle des justificatifs' => [
                ['dgf-activities', 'dgf.activities.index', 'Activités à vérifier', 'check', 'dgf'],
                ['dgf-federations', 'dgf.federations.index', 'Fédérations et programmes', 'users'],
                ['dgf-statistiques', 'dgf.statistiques', 'Statistiques', 'chart'],
            ]];
        }

        if ($user->isCampaignActor()) {
            return ['Répartition des subventions' => [
                ['campagnes', 'campagnes.index', 'Campagnes', 'calendar'],
                ['statistiques', 'statistiques.nationales', 'Statistiques nationales', 'chart'],
            ]];
        }

        return [];
    }
}
