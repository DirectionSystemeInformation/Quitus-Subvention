<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CampaignAllocation;
use Illuminate\Support\Collection;

/**
 * Mouvements de catégorie d'une campagne notée à la précédente (onglet « Parité et classement ») :
 * fédérations qui montent ou descendent de catégorie (A la meilleure, puis B, C, D), progressent ou
 * reculent dans leur catégorie (B3 → B1), entrent ou sortent du classement ; matrice des passages.
 * Une campagne compte une fois sa pondération validée (étape 5) ou terminée.
 */
final class MouvementsCategorie
{
    public const LETTRES = ['A', 'B', 'C', 'D'];

    /** @param  Collection<int, int>|null  $ids  fédérations retenues par les filtres */
    public static function pour(int $annee, ?Collection $ids = null): array
    {
        $courante = Campaign::where('annee_n1', $annee)->first();
        $precedente = Campaign::where('annee_n1', '<', $annee)->where(fn ($q) => $q->where('etape', '>=', 5)->orWhere('statut', 'termine'))
            ->orderByDesc('annee_n1')->first();
        $vide = ['courante' => $courante, 'precedente' => $precedente, 'lignes' => collect(), 'matrice' => [], 'comptes' => []];
        if (! $courante || ! ($courante->etape >= 5 || $courante->statut === 'termine')) {
            return $vide + ['etat' => 'non_notee'];
        }
        if (! $precedente) {
            return $vide + ['etat' => 'sans_precedente'];
        }

        $maintenant = $courante->allocations()->with('federation')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get()->keyBy('user_id');
        $avant = $precedente->allocations()->with('federation')->when($ids, fn ($q) => $q->whereIn('user_id', $ids))->get()->keyBy('user_id');
        $lignes = $maintenant->keys()->merge($avant->keys())->unique()
            ->map(function (int $id) use ($maintenant, $avant) {
                [$n, $p] = [$maintenant->get($id), $avant->get($id)];
                [$cn, $cp] = [self::categorie($n), self::categorie($p)];
                if ($cn === null && $cp === null) {
                    return null;
                }

                return [
                    'federation' => ($n ?? $p)->federation,
                    'nom' => Statistiques::nomCourt(($n ?? $p)->federation?->federation_name ?? ''),
                    'avant' => $cp,
                    'maintenant' => $cn,
                    'score_avant' => $cp ? (float) $p->score_total : null,
                    'score' => $cn ? (float) $n->score_total : null,
                    'sens' => self::sens($cp, $cn),
                ];
            })
            ->filter(fn ($l) => $l && $l['federation'])->sortBy('nom')->values();

        $matrice = [];
        foreach ([...self::LETTRES, null] as $de) {
            foreach ([...self::LETTRES, null] as $vers) {
                $matrice[$de ?? '-'][$vers ?? '-'] = $lignes->filter(fn (array $l) => ($l['avant'][0] ?? null) === $de && ($l['maintenant'][0] ?? null) === $vers)->count();
            }
        }

        return [
            'etat' => 'pret',
            'courante' => $courante,
            'precedente' => $precedente,
            'lignes' => $lignes,
            'matrice' => $matrice,
            'comptes' => collect(['montee', 'descente', 'progres', 'recul', 'stable', 'entree', 'sortie'])
                ->mapWithKeys(fn (string $sens) => [$sens => $lignes->where('sens', $sens)->count()])->all(),
        ];
    }

    /** Catégorie ajustée d'une fédération classée (« B1 »), sinon null. */
    private static function categorie(?CampaignAllocation $a): ?string
    {
        return $a && (float) $a->score_total > 0 && $a->categorie_ajustee && $a->categorie_ajustee !== 'NON_CLASSEE'
            && in_array(mb_substr($a->categorie_ajustee, 0, 1), self::LETTRES, true) ? $a->categorie_ajustee : null;
    }

    /** montee / descente (de lettre), progres / recul (dans la lettre, 1 étant le mieux), stable, entree, sortie. */
    private static function sens(?string $avant, ?string $maintenant): string
    {
        if ($avant === null) {
            return 'entree';
        }
        if ($maintenant === null) {
            return 'sortie';
        }
        $lettre = array_search($maintenant[0], self::LETTRES, true) <=> array_search($avant[0], self::LETTRES, true);
        if ($lettre !== 0) {
            return $lettre < 0 ? 'montee' : 'descente';
        }
        $rang = (int) mb_substr($maintenant, 1) <=> (int) mb_substr($avant, 1);

        return match ($rang) { -1 => 'progres', 1 => 'recul', default => 'stable' };
    }
}
