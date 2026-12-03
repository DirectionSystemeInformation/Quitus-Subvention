<?php

namespace App\Http\Controllers;

use App\Support\AnalyseBudgetaire;
use App\Support\ExportStatistiques;
use App\Support\Statistiques;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pages de statistiques et leur export (Excel ou PDF, avec les filtres appliqués) :
 * DGF (exécution des programmes), DSHN (campagne et répartition), synthèse nationale
 * (DG, comité d'arbitrage, cabinet du ministre), fédération (ses seules données) et
 * administration (plateforme). Chaque profil n'exporte que ce qu'il voit à l'écran.
 *
 * Trois présentations (?vue=) : vue d'ensemble (par défaut : chiffres clés et leur évolution
 * sur un an, répartitions, tendances, classements), graphiques, tableaux.
 */
class StatistiquesController extends Controller
{
    public function dgf(Request $request)
    {
        [$annee, $filtres] = $this->parametres($request);

        return $this->exporterOuAfficher($request, 'dgf', 'statistiques.dgf', $annee, $filtres,
            fn (int $a) => Statistiques::dgf($a, $filtres), 'Statistiques DGF', 'Exercice '.$annee);
    }

    public function dshn(Request $request)
    {
        [$annee, $filtres] = $this->parametres($request);

        return $this->exporterOuAfficher($request, 'dshn', 'statistiques.dshn', $annee, $filtres,
            fn (int $a) => Statistiques::dshn($a, $filtres), 'Statistiques DSHN', 'Campagne '.$annee);
    }

    /** Synthèse nationale en lecture seule (DG, comité d'arbitrage, cabinet du ministre). */
    public function nationales(Request $request)
    {
        [$annee, $filtres] = $this->parametres($request);

        return $this->exporterOuAfficher($request, 'nationales', 'statistiques.nationales', $annee, $filtres,
            fn (int $a) => Statistiques::nationales($a, $filtres), 'Statistiques nationales', 'Campagne '.$annee);
    }

    /** Statistiques de la fédération connectée : uniquement ses propres données. */
    public function federation(Request $request)
    {
        $annee = $this->annee($request, (int) now()->year);
        $federation = Auth::user();
        $stats = Statistiques::federation($federation, $annee);
        $donnees = Statistiques::pourExport('federation', $stats, $annee);

        if ($format = $this->format($request)) {
            return ExportStatistiques::telecharger($format, 'Statistiques de la '.$federation->federation_name, 'Exercice '.$annee,
                $donnees, 'statistiques-'.Str::slug(Statistiques::nomCourt($federation->federation_name)).'-'.$annee);
        }

        $vue = $this->vue($request);
        $annees = collect(range((int) now()->year, (int) now()->year - 4))
            ->merge($federation->activities()->distinct()->pluck('year'))->map(fn ($a) => (int) $a)->unique()->sortDesc()->values()->all();

        return view('statistiques.federation', ['annee' => $annee, 'annees' => $annees, 'stats' => $stats, 'vue' => $vue, 'donnees' => $donnees,
            // Ses campagnes successives, sans score ni rang (ils dépendent de la notation des autres fédérations).
            'evolution' => \App\Support\EvolutionFederation::pour($federation, (int) (\App\Models\Campaign::max('annee_n1') ?? $annee), avecScore: false),
            'evolutions' => $vue === 'ensemble' ? Statistiques::evolutions($stats['kpis'], Statistiques::federation($federation, $annee - 1)['kpis']) : [],
            'comparaison' => $annee - 1]);
    }

    public function plateforme(Request $request)
    {
        $stats = Statistiques::plateforme();
        $donnees = Statistiques::pourExport('plateforme', $stats);
        if ($format = $this->format($request)) {
            return ExportStatistiques::telecharger($format, 'Statistiques de la plateforme', 'Situation au '.now()->format('d/m/Y'),
                $donnees, 'statistiques-plateforme-'.now()->format('Y-m-d'));
        }

        return view('statistiques.plateforme', ['stats' => $stats, 'vue' => $this->vue($request), 'donnees' => $donnees, 'evolutions' => [], 'comparaison' => null]);
    }

    /** @param  callable(int): array  $calcul  statistiques d'une année */
    private function exporterOuAfficher(Request $request, string $page, string $vueBlade, int $annee, array $filtres, callable $calcul, string $titre, string $periode)
    {
        // Pages d'une campagne : onglet « Budget et efficience », aussi repris dans « Tableaux » et les exports.
        $campagne = in_array($page, ['dshn', 'nationales'], true);
        $vues = $campagne ? Statistiques::VUES_CAMPAGNE : Statistiques::VUES;
        $vue = $this->vue($request, $vues);
        $stats = $calcul($annee);
        if ($campagne && ($this->format($request) || in_array($vue, ['budget', 'tableaux'], true))) {
            $stats['budget'] = AnalyseBudgetaire::pour($annee, Statistiques::federationsFiltrees($annee, $filtres));
        }
        $donnees = Statistiques::pourExport($page, $stats, $annee);

        if ($format = $this->format($request)) {
            $suffixe = collect([$filtres['categorie'] ? 'categorie-'.strtolower($filtres['categorie']) : null,
                $filtres['federation'] ? 'federation-'.$filtres['federation'] : null])->filter()->implode('-');

            return ExportStatistiques::telecharger($format, $titre, $periode.' - '.Statistiques::libelleFiltres($filtres),
                $donnees, Str::slug($titre).'-'.$annee.($suffixe ? '-'.$suffixe : ''));
        }

        return view($vueBlade, [
            'annee' => $annee, 'annees' => Statistiques::annees(), 'stats' => $stats, 'filtres' => $filtres, 'vue' => $vue, 'vues' => $vues, 'donnees' => $donnees,
            // Vue d'ensemble : évolution de chaque indicateur par rapport à l'année précédente.
            'evolutions' => $vue === 'ensemble' ? Statistiques::evolutions($stats['kpis'], $calcul($annee - 1)['kpis']) : [],
            'comparaison' => $annee - 1,
            'federationsListe' => \App\Models\User::where('role', 'federation')->where('status', 'active')->orderBy('federation_name')->pluck('federation_name', 'id'),
            // Une fédération choisie dans le filtre : son évolution sur les dernières campagnes.
            'evolution' => $filtres['federation'] ? \App\Support\EvolutionFederation::pour(\App\Models\User::findOrFail($filtres['federation']), $annee) : null,
        ]);
    }

    /** Année et filtres validés (fédération, catégorie). */
    private function parametres(Request $request): array
    {
        $data = $request->validate([
            'federation' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'federation')],
            'categorie' => ['nullable', Rule::in(array_keys(Statistiques::CATEGORIES))],
        ]);

        return [$this->annee($request, Statistiques::anneeParDefaut()), [
            'federation' => isset($data['federation']) ? (int) $data['federation'] : null,
            'categorie' => $data['categorie'] ?? null,
        ]];
    }

    private function annee(Request $request, int $defaut): int
    {
        $annee = (int) $request->query('annee', $defaut);
        abort_unless($annee >= 2000 && $annee <= 2100, 404);

        return $annee;
    }

    /** Présentation choisie parmi celles de la page : vue d'ensemble par défaut. */
    private function vue(Request $request, array $vues = Statistiques::VUES): string
    {
        $vue = (string) $request->query('vue', 'ensemble');

        return array_key_exists($vue, $vues) ? $vue : 'ensemble';
    }

    /** « xlsx » ou « pdf » quand un export est demandé. */
    private function format(Request $request): ?string
    {
        $format = $request->query('format');

        return in_array($format, ['xlsx', 'pdf'], true) ? $format : null;
    }
}
