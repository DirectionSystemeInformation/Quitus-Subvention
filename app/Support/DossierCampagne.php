<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use App\Models\FicheRenseignement;
use App\Models\Report;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Dossier complet d'une fédération pour une campagne (PDF « Dossier de subvention ») :
 * fiche de renseignement N-1, rapport d'activité N-1, bilan prévu / réalisé N-1,
 * programmes budgétisé et réaménagé N, pondération (notes, propositions, commentaires),
 * répartition et quitus.
 */
final class DossierCampagne
{
    /** Données de la vue pdf.dossier-federation. */
    public static function donnees(Campaign $campaign, CampaignAllocation $allocation): array
    {
        $allocation->loadMissing('federation');
        $federation = $allocation->federation;
        $annee = (int) $campaign->annee_n1;
        $document = fn (string $type, int $an) => Report::where('user_id', $federation->id)->where('type', $type)->where('year', $an)
            ->where('status', '!=', 'brouillon')
            ->with(['budgetLines' => fn ($q) => $q->where(fn ($l) => $l->whereNotNull('designation')->orWhere('montant', '>', 0))
                ->orderBy('axe')->orderBy('sous_axe_code')->orderBy('numero_ligne')])
            ->first();
        $grille = $campaign->grille();

        return [
            'campaign' => $campaign,
            'allocation' => $allocation,
            'federation' => $federation,
            'fiche' => FicheRenseignement::where('user_id', $federation->id)->where('annee', $annee - 1)->where('statut', '!=', 'brouillon')->first(),
            'rapport' => $document('rapport_activite', $annee - 1),
            'programme' => $document('programme_budgetise', $annee),
            'reamenage' => $document('programme_reamenage', $annee),
            'bilan' => BilanPrevuRealise::pour($federation, $annee - 1),
            'rubriques' => $grille->rubriques(),
            'pointsMax' => $grille->pointsMax(),
            'evolution' => EvolutionFederation::pour($federation, $annee),
            'auteur' => Auth::user(),
        ];
    }

    public static function nomFichier(Campaign $campaign, CampaignAllocation $allocation): string
    {
        return 'dossier-'.Str::slug($allocation->federation->federation_name).'-campagne-'.$campaign->annee_n1.'.pdf';
    }
}
