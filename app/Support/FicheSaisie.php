<?php

namespace App\Support;

use App\Models\CampaignAllocation;
use App\Models\FicheRenseignement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Saisie de la fiche de renseignement, commune à la fédération et à la DSHN :
 * règles, nettoyage des montants, cohérence et repères tirés de la plateforme.
 */
final class FicheSaisie
{
    /**
     * Valide la saisie et renvoie les données à enregistrer (champs vides retirés).
     * À la soumission, les activités réalisées ne dépassent pas les activités programmées.
     */
    public static function valider(Request $request, bool $soumission): array
    {
        $saisie = (array) $request->input('donnees', []);
        // Les montants s'affichent avec des séparateurs : on ne garde que les chiffres.
        foreach (FicheRenseignement::champsChiffres() as $chemin) {
            $valeur = Arr::get($saisie, $chemin);
            if (is_string($valeur)) {
                $chiffres = preg_replace('/\D/', '', $valeur);
                Arr::set($saisie, $chemin, $chiffres === '' ? null : $chiffres);
            }
        }

        $regles = [];
        $noms = [];
        foreach (FicheRenseignement::champsChiffres() as $chemin) {
            $regles["donnees.$chemin"] = ['nullable', 'integer', 'min:0', 'max:999999999999'];
            $noms["donnees.$chemin"] = 'ce champ';
        }
        $regles['donnees.financements.partenaires'] = ['nullable', 'string', 'max:500'];
        $regles['donnees.contraintes'] = ['nullable', 'string', 'max:3000'];
        $regles['donnees.observations'] = ['nullable', 'string', 'max:3000'];

        $validator = Validator::make(['donnees' => $saisie], $regles, [
            'integer' => 'Saisissez un nombre entier.',
            'min' => 'La valeur ne peut pas être négative.',
        ], $noms);

        $validator->after(function ($validator) use ($saisie, $soumission) {
            if (! $soumission) {
                return;
            }
            foreach (['nat' => 'nationales', 'inter' => 'internationales'] as $portee => $libelle) {
                $programmees = (int) Arr::get($saisie, "execution.programmees.$portee", 0);
                $realisees = (int) Arr::get($saisie, "execution.realisees.$portee", 0);
                $nonRealisees = (int) Arr::get($saisie, "execution.non_realisees.$portee", 0);
                if ($realisees > $programmees) {
                    $validator->errors()->add("donnees.execution.realisees.$portee", "Activités $libelle : les activités programmées et réalisées ne peuvent pas dépasser les activités programmées.");
                }
                if ($realisees + $nonRealisees > $programmees) {
                    $validator->errors()->add("donnees.execution.non_realisees.$portee", "Activités $libelle : réalisées et non réalisées ensemble dépassent les activités programmées.");
                }
            }
        });

        $donnees = $validator->validate()['donnees'] ?? [];

        // On ne garde que les champs connus, sans les vides.
        $propres = [];
        foreach (array_merge(FicheRenseignement::champsChiffres(), FicheRenseignement::CHAMPS_TEXTE) as $chemin) {
            $valeur = Arr::get($donnees, $chemin);
            if ($valeur !== null && $valeur !== '') {
                Arr::set($propres, $chemin, in_array($chemin, FicheRenseignement::CHAMPS_TEXTE, true) ? trim((string) $valeur) : (int) $valeur);
            }
        }

        return $propres;
    }

    /** Repères tirés de la plateforme pour l'année : subvention accordée, activités du programme réaménagé. */
    public static function reperes(User $federation, int $annee): array
    {
        $subvention = CampaignAllocation::where('user_id', $federation->id)
            ->whereHas('campaign', fn ($query) => $query->where('annee_n1', $annee))
            ->value('montant_final');
        $programme = ProgrammeAJustifier::pour($federation, $annee);

        return [
            'subvention' => $subvention !== null ? (float) $subvention : null,
            'activites_programme' => $programme?->lignes->count(),
            'activites_validees' => $programme?->nombreJustifiees(),
        ];
    }

    /** PDF de la fiche, sur le modèle DSHN (« PROVISOIRE » tant qu'elle n'est pas validée). */
    public static function pdf(FicheRenseignement $fiche): \Symfony\Component\HttpFoundation\Response
    {
        $fiche->loadMissing('federation');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.fiche-renseignement', ['fiche' => $fiche])
            ->setPaper('a4')
            ->download('fiche-renseignement-'.\Illuminate\Support\Str::slug($fiche->federation->federation_name).'-'.$fiche->annee.'.pdf');
    }

    /** Années proposées : les trois dernières, plus celles déjà renseignées. */
    public static function annees(?User $federation = null): array
    {
        $annees = collect(range((int) now()->year, (int) now()->year - 2));
        if ($federation) {
            $annees = $annees->merge(FicheRenseignement::where('user_id', $federation->id)->pluck('annee'));
        } else {
            $annees = $annees->merge(FicheRenseignement::distinct()->pluck('annee'));
        }

        return $annees->map(fn ($annee) => (int) $annee)->unique()->sortDesc()->values()->all();
    }
}
