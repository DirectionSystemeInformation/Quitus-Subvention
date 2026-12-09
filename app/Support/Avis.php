<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FederationActivity;
use App\Models\FicheRenseignement;
use App\Models\OuvertureSaisie;
use App\Models\RappelEnvoye;
use App\Models\Report;
use App\Models\SessionDepot;
use App\Models\User;
use App\Notifications\AvisPlateforme;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Avis envoyés aux acteurs au fil du circuit (cloche de la plateforme, et
 * courriel si l'envoi est activé) :
 * - à la fédération : décisions sur ses documents, sa fiche et ses
 *   justifications, sessions de dépôt, réouvertures, quitus ;
 * - à la DSHN : documents et fiches transmis ;
 * - à la DGF : justifications transmises.
 * Un envoi en échec (courriel injoignable…) ne bloque jamais l'action.
 */
final class Avis
{
    /** @param User|iterable<User> $destinataires */
    public static function envoyer(User|iterable $destinataires, AvisPlateforme $avis): void
    {
        foreach ($destinataires instanceof User ? [$destinataires] : $destinataires as $destinataire) {
            try {
                $destinataire->notify($avis);
            } catch (\Throwable $e) {
                Log::warning('Avis non envoyé', ['user_id' => $destinataire->id, 'titre' => $avis->titre, 'erreur' => $e->getMessage()]);
            }
        }
    }

    /** Agents actifs d'un rôle (dshn, dgf). */
    public static function agents(string $role): Collection
    {
        return User::where('role', $role)->where('status', 'active')->get();
    }

    /** « rapport d'activité », « programme budgétisé », « programme réaménagé ». */
    public static function libelle(string $type): string
    {
        return $type === 'rapport_activite' ? 'rapport d’activité' : mb_strtolower(PeriodeSaisie::LIBELLES[$type] ?? $type);
    }

    /** « aujourd'hui », « demain », « dans 5 jours ». */
    public static function quand(int $jours): string
    {
        return match (true) {
            $jours <= 0 => 'aujourd’hui',
            $jours === 1 => 'demain',
            default => 'dans '.$jours.' jours',
        };
    }

    private static function nom(?User $federation): string
    {
        return $federation?->federation_name ?: ($federation?->name ?? 'Une fédération');
    }

    // ---------------------------------------------------------------- Documents

    /** Décision de la DSHN sur un rapport ou un programme : avis à la fédération. */
    public static function documentDecide(Report $report): void
    {
        $libelle = self::libelle($report->type);
        $valide = $report->status === 'valide';
        self::envoyer($report->user, new AvisPlateforme(
            'document',
            ucfirst($libelle).' '.$report->year.($valide ? ' validé' : ' rejeté'),
            $valide
                ? "La DSHN a validé votre {$libelle} {$report->year}."
                : "La DSHN a renvoyé votre {$libelle} {$report->year} pour correction. Motif : {$report->rejection_reason}"
                    .(($n = $report->lignesACorriger()->count()) ? " {$n} ligne".($n > 1 ? 's' : '').' signalée'.($n > 1 ? 's' : '').'.' : ''),
            route('activity-form.show', $report),
            $valide ? 'succes' : 'alerte',
        ));
    }

    /** Document transmis (ou rapport remis à vérifier) : avis aux agents de la DSHN. */
    public static function documentTransmis(Report $report): void
    {
        $nom = self::nom($report->user);
        $libelle = self::libelle($report->type);
        self::envoyer(self::agents('dshn'), new AvisPlateforme(
            'document',
            ucfirst($libelle).' '.$report->year.' à examiner',
            $report->type === 'rapport_activite'
                ? "Le {$libelle} {$report->year} de {$nom} s’est enrichi d’une activité validée par la DGF : il attend votre vérification."
                : "{$nom} a transmis son {$libelle} {$report->year} : il attend votre examen.",
            route('activity-form.show', $report),
        ));
    }

    // ---------------------------------------------------------------- Fiches

    public static function ficheTransmise(FicheRenseignement $fiche): void
    {
        self::envoyer(self::agents('dshn'), new AvisPlateforme(
            'fiche',
            'Fiche de renseignement '.$fiche->annee.' à vérifier',
            self::nom($fiche->federation).' a soumis sa fiche de renseignement '.$fiche->annee.'.',
            route('dshn.fiches.show', $fiche),
        ));
    }

    public static function ficheDecidee(FicheRenseignement $fiche): void
    {
        $validee = $fiche->statut === 'validee';
        self::envoyer($fiche->federation, new AvisPlateforme(
            'fiche',
            'Fiche de renseignement '.$fiche->annee.($validee ? ' validée' : ' à corriger'),
            $validee
                ? 'La DSHN a validé votre fiche de renseignement '.$fiche->annee.'.'
                : 'La DSHN vous demande de corriger votre fiche de renseignement '.$fiche->annee.'. Motif : '.$fiche->motif_correction,
            route('fiche.index', ['annee' => $fiche->annee]),
            $validee ? 'succes' : 'alerte',
        ));
    }

    // ---------------------------------------------------------------- Justifications

    /** Justification transmise par la fédération : avis aux agents de la DGF. */
    public static function justificationTransmise(FederationActivity $activite): void
    {
        self::envoyer(self::agents('dgf'), new AvisPlateforme(
            'justification',
            'Justification à vérifier',
            self::nom($activite->user)." a transmis la justification de l’activité « {$activite->designation} » ({$activite->year}).",
            route('dgf.activities.show', $activite),
        ));
    }

    public static function justificationDecidee(FederationActivity $activite): void
    {
        $validee = $activite->status === 'valide';
        self::envoyer($activite->user, new AvisPlateforme(
            'justification',
            $validee ? 'Activité validée par la DGF' : 'Activité à corriger',
            $validee
                ? "La DGF a validé l’activité « {$activite->designation} » : elle est versée à votre rapport d’activité {$activite->year}."
                : "La DGF a rejeté la justification de l’activité « {$activite->designation} ». Motif : {$activite->rejection_reason}",
            route('activities.show', $activite),
            $validee ? 'succes' : 'alerte',
        ));
    }

    // ---------------------------------------------------------------- Sessions, réouvertures, quitus

    /**
     * Fédérations attendues pour une session : toutes les fédérations actives pour le
     * programme budgétisé, celles dont la subvention est arrêtée pour le réaménagé ;
     * sans celles qui ont déjà transmis le programme.
     */
    public static function federationsAttendues(string $type, int $annee): Collection
    {
        return User::where('role', 'federation')->where('status', 'active')
            ->when($type === PeriodeSaisie::PROGRAMME_REAMENAGE, fn ($query) => $query->whereHas('campaignAllocations', fn ($allocations) => $allocations
                ->whereNotNull('montant_final')
                ->whereHas('campaign', fn ($campagne) => $campagne->where('annee_n1', $annee)->where('etape', '>=', 11))))
            ->whereDoesntHave('reports', fn ($reports) => $reports->where('type', $type)->where('year', $annee)->whereIn('status', ['soumis', 'valide']))
            ->get();
    }

    /** Clé du rappel d'ouverture d'une session pour une fédération (les dates en font partie). */
    public static function cleOuverture(SessionDepot $session, User $federation): string
    {
        return 'session:'.$session->id.':'.$session->ouvre_le->format('Ymd').'-'.$session->ferme_le->format('Ymd').':ouverture:'.$federation->id;
    }

    /** Session fixée (ou modifiée) par la DSHN : avis aux fédérations attendues. */
    public static function sessionFixee(SessionDepot $session): void
    {
        if ($session->ferme_le->lt(today())) {
            return;
        }
        $libelle = self::libelle($session->type);
        $ouverte = $session->estOuverte();
        foreach (self::federationsAttendues($session->type, $session->annee) as $federation) {
            self::envoyer($federation, new AvisPlateforme(
                'session',
                ($ouverte ? 'Session de dépôt ouverte : ' : 'Session de dépôt fixée : ').$libelle.' '.$session->annee,
                $ouverte
                    ? "Vous pouvez saisir et transmettre votre {$libelle} {$session->annee} jusqu’au {$session->ferme_le->format('d/m/Y')}."
                    : "La saisie de votre {$libelle} {$session->annee} ouvrira le {$session->ouvre_le->format('d/m/Y')} et fermera le {$session->ferme_le->format('d/m/Y')}.",
                route('documents.index', ['type' => $session->type, 'annee' => $session->annee]),
            ));
            if ($ouverte) {
                RappelEnvoye::marquer(self::cleOuverture($session, $federation), $federation->id);
            }
        }
    }

    /** Saisie ouverte exceptionnellement par la DSHN ou l'administration. */
    public static function ouvertureAccordee(OuvertureSaisie $ouverture): void
    {
        $activites = $ouverture->type === PeriodeSaisie::ACTIVITES;
        $quoi = $activites ? 'le dépôt des justifications '.$ouverture->year : 'la saisie du '.self::libelle($ouverture->type).' '.$ouverture->year;
        self::envoyer($ouverture->federation, new AvisPlateforme(
            'ouverture',
            $activites ? 'Dépôt des justifications rouvert' : 'Saisie ouverte : '.self::libelle($ouverture->type).' '.$ouverture->year,
            'La DSHN a ouvert exceptionnellement '.$quoi
                .($ouverture->expires_on ? ' jusqu’au '.$ouverture->expires_on->format('d/m/Y') : '').'. Motif : '.$ouverture->motif,
            $activites ? route('activities.index') : route('documents.index', ['type' => $ouverture->type, 'annee' => $ouverture->year]),
            'succes',
        ));
    }

    // ---------------------------------------------------------------- Campagne et comptes

    /**
     * Passage de main dans le circuit de la campagne : avis aux acteurs du rôle qui doit agir
     * (DG, Comité d'arbitrage, Ministre ou DSHN).
     */
    public static function campagneTransmise(Campaign $campagne, string $role, string $titre, string $message, string $ton = 'info'): void
    {
        self::envoyer(self::agents($role), new AvisPlateforme('campagne', $titre, $message, route('campagnes.show', $campagne), $ton));
    }

    /** Compte d'une fédération validé par la DSHN : avis (et courriel si activé) à la fédération. */
    public static function compteValide(User $federation): void
    {
        self::envoyer($federation, new AvisPlateforme(
            'compte',
            'Compte validé',
            'La DSHN a validé votre compte : vous pouvez déposer vos rapports et programmes sur la plateforme.',
            route('dashboard'),
            'succes',
        ));
    }

    /** Demande de compte rejetée : la fédération apprend le motif et peut la corriger (courriel si activé). */
    public static function compteRejete(User $federation): void
    {
        self::envoyer($federation, new AvisPlateforme(
            'compte',
            'Demande de compte à corriger',
            'La DSHN a rejeté votre demande de compte'.($federation->rejection_reason ? ' (motif : '.$federation->rejection_reason.')' : '')
                .'. Connectez-vous avec votre adresse et votre mot de passe pour la corriger et la renvoyer.',
            route('demande-compte.edit'),
            'alerte',
        ));
    }

    /** Demande de compte corrigée et renvoyée par la fédération : avis aux agents de la DSHN. */
    public static function demandeCorrigee(User $federation, ?string $motif): void
    {
        self::envoyer(self::agents('dshn'), new AvisPlateforme(
            'compte',
            'Demande de compte corrigée',
            self::nom($federation).' a corrigé sa demande de compte et l’a renvoyée'.($motif ? ' (motif du rejet : '.$motif.')' : '').'.',
            route('dshn.federations.show', $federation),
        ));
    }

    public static function quitusDelivre(CampaignAllocation $allocation, int $annee): void
    {
        $jours = Delais::joursPour($allocation);
        self::envoyer($allocation->federation, new AvisPlateforme(
            'quitus',
            'Quitus '.$annee.' délivré',
            "Votre quitus de déblocage de subvention {$annee} est délivré. Justifiez maintenant les activités de votre programme réaménagé : "
                ."les pièces de chaque activité se déposent au plus tard {$jours} jours après sa fin réelle.",
            route('activities.index'),
            'succes',
        ));
    }
}
