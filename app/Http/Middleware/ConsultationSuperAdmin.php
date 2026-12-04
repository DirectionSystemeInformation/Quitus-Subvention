<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super administrateur : écrans métier en consultation seule (dépannage), sur les deux portails.
 *
 * Il ne peut ni valider, ni modifier, ni supprimer, ni exporter ou télécharger. Restent permises
 * ses actions techniques (journaux complets et leurs exports, rapport d'audit, conservation,
 * sauvegardes, accès de secours aux comptes des administrateurs métier) et la gestion de son
 * propre compte (profil, mot de passe, avis, déconnexion).
 */
class ConsultationSuperAdmin
{
    /** Actions permises au super administrateur, y compris les exports techniques. */
    public const AUTORISEES = [
        // Son propre compte
        'logout', 'profile.update', 'profile.password', 'mot-de-passe.confirmer', 'avis.tout-lire', 'suivi.dashboard.preferences',
        // Actions techniques
        'admin.securite.export', 'admin.plateforme.export',
        'admin.activity-log.export', 'admin.activity-log.rapport', 'admin.activity-log.conservation',
        // Gestion des comptes : volet Administration, confié au super administrateur.
        'admin.users.store', 'admin.users.update', 'admin.users.destroy',
        'admin.sauvegardes.store', 'admin.users.secours',
    ];

    /** Pages qui produisent un fichier (export, téléchargement, PDF, impression) : bloquées. */
    private const MOTIF_EXPORT = '/(\.export|download|telecharger|\.pdf|imprimer)$/';

    public const MESSAGE = 'Mode consultation : le compte super administrateur peut consulter les écrans métier, mais pas valider, modifier, supprimer ni exporter.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isSuperAdmin() || $this->autorisee($request)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, self::MESSAGE);
        }

        // Retour à la page d'origine ; pour un export (GET), éviter de reboucler sur la même adresse.
        $retour = url()->previous();
        $boucle = $request->isMethodSafe() && $retour === $request->fullUrl();

        return redirect($boucle ? route(portail_accueil($user)) : $retour)
            ->withErrors(['consultation' => self::MESSAGE]);
    }

    private function autorisee(Request $request): bool
    {
        $route = $request->route();
        $nom = $route?->getName();

        if ($nom !== null && in_array($nom, self::AUTORISEES, true)) {
            return true;
        }

        // Confirmation du mot de passe (formulaire sans nom de route) : nécessaire pour ouvrir les comptes.
        if ($request->is('confirmer-mot-de-passe')) {
            return true;
        }

        if (! $request->isMethodSafe()) {
            return false;
        }

        $export = collect($route?->gatherMiddleware() ?? [])->contains(fn ($m) => is_string($m) && str_starts_with($m, 'journal.export'));

        return ! $export && ! ($nom !== null && preg_match(self::MOTIF_EXPORT, $nom));
    }
}
