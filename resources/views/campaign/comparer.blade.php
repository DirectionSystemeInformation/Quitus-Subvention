{{-- Comparateur de 2 à 4 fédérations d'une campagne. Variables : $campaign, $allocations (toutes, triées par nom),
     $choix (identifiants retenus), $erreur, $comparaison (ComparateurFederations::pour() ou null). --}}
@extends('layouts.dashboard', ['active' => 'campagnes'])

@section('title', 'Comparer des fédérations · campagne '.$campaign->annee_n1)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@section('content')
    <nav class="breadcrumb" aria-label="Fil d’Ariane">
        <a href="{{ route('campagnes.index') }}">Campagnes</a><span class="breadcrumb-separator">/</span>
        <a href="{{ route('campagnes.show', $campaign) }}">{{ $campaign->annee_n1 }}</a><span class="breadcrumb-separator">/</span>
        <span aria-current="page">Comparer</span>
    </nav>
    <x-page-heading title="Comparer des fédérations" :eyebrow="'Campagne '.$campaign->annee_n1"
        :description="'Classement et score par rubrique, subvention, exécution et médailles '.($campaign->annee_n1 - 1).' : de 2 à 4 fédérations côte à côte.'" />

    <form method="GET" action="{{ route('campagnes.comparer', $campaign) }}" class="budget-section comparer-choix" data-comparer>
        <fieldset>
            <legend>Fédérations à comparer <span data-comparer-compte>({{ count($choix) }} sur {{ \App\Support\ComparateurFederations::MAXIMUM }})</span></legend>
            @if ($erreur)<p class="form-error" role="alert">{{ $erreur }}</p>@endif
            <div class="comparer-liste">
                @foreach ($allocations as $a)
                    <label class="comparer-option">
                        <input type="checkbox" name="federations[]" value="{{ $a->id }}" @checked(in_array($a->id, $choix, true))>
                        <span>{{ $a->federation->federation_name }}</span>
                        @if ((float) $a->score_total > 0 && $a->categorie_ajustee && $a->categorie_ajustee !== 'NON_CLASSEE')<small>{{ $a->categorie_ajustee }}</small>@endif
                    </label>
                @endforeach
            </div>
        </fieldset>
        <button type="submit" class="btn primary">Comparer</button>
    </form>

    @if ($comparaison)
        @php $colonnes = $comparaison['colonnes']; @endphp
        <section class="budget-section" aria-labelledby="comparaisonTitre">
            <header class="budget-tete">
                <div><h2 id="comparaisonTitre">Comparaison</h2></div>
                <div class="budget-tete-actions">
                    <a href="{{ route('campagnes.comparer.pdf', [$campaign, 'federations' => $choix]) }}" class="btn btn-sm"><x-ui-icon name="download" /> Télécharger en PDF</a>
                </div>
            </header>
            <div class="table-responsive">
                <table class="market-table comparer-table" data-pagination="non" data-no-cartes>
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Indicateur</span></th>
                            @foreach ($colonnes as $f)
                                <th scope="col">{{ $f['federation']->federation_name }}@if ($f['categorie'])<small>Catégorie {{ $f['categorie'] }}</small>@endif</th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach ($comparaison['sections'] as $section)
                        <tbody>
                            <tr class="comparer-section"><th scope="rowgroup" colspan="{{ $colonnes->count() + 1 }}">{{ $section['titre'] }}</th></tr>
                            @foreach ($section['lignes'] as $ligne)
                                @php $meilleure = \App\Support\ComparateurFederations::meilleure($ligne); @endphp
                                <tr>
                                    <th scope="row">{{ $ligne['libelle'] }}</th>
                                    @foreach ($ligne['valeurs'] as $i => $valeur)
                                        <td @class(['is-meilleure' => $meilleure === $i])>
                                            {{ $valeur }}
                                            @isset($ligne['barres'])<span class="budget-mini comparer-barre" aria-hidden="true"><span style="width: {{ round($ligne['barres'][$i]) }}%"></span></span>@endisset
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
            <p class="budget-note">En vert, la meilleure valeur de la ligne quand une seule fédération l’atteint. Exécution et médailles : fiches de renseignement, bilans prévu / réalisé et justifications {{ $comparaison['annee'] - 1 }}. Athlètes : profils validés dans le portail Suivi des talents.</p>
        </section>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset_versionne('js/comparateur.js') }}"></script>
@endpush
