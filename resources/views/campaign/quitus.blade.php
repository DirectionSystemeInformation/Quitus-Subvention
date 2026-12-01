@extends('layouts.dashboard', ['active' => 'campagnes'])

@php
    /** @var \App\Support\Quitus $quitus */
    $campaign = $quitus->campaign;
    $federation = $quitus->federation;
    $allocation = $quitus->allocation;
    $delivre = (bool) $allocation->quitus_delivered_at;
    $fcfa = fn ($montant) => \App\Support\Quitus::fcfa((float) $montant);
    $ecart = $quitus->ecart();
@endphp

@section('title', 'Quitus : '.$federation->federation_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
@endpush

@section('content')
    <nav class="breadcrumb" aria-label="Fil d’Ariane">
        <a href="{{ route('campagnes.index') }}">← Campagnes</a><span class="breadcrumb-separator">/</span>
        <a href="{{ route('campagnes.show', $campaign) }}">{{ $campaign->annee_n1 }}</a><span class="breadcrumb-separator">/</span>
        <span>Quitus</span>
    </nav>

    <x-page-heading :title="$federation->federation_name" :eyebrow="'Quitus de la saison '.$campaign->annee_n1" description="Quitus pour le retrait de la subvention accordée, établi sur le modèle officiel à partir du programme réaménagé validé.">
        @if ($delivre)
            <span class="status-badge status-gain">Délivré le {{ $allocation->quitus_delivered_at->format('d/m/Y') }}</span>
            <a href="{{ route('campagnes.quitus.download', [$campaign, $federation]) }}" class="btn info"><x-ui-icon name="download" /> Télécharger le quitus</a>
        @else
            <span class="status-badge status-neutral">À délivrer</span>
        @endif
    </x-page-heading>

    @if (! $quitus->programmeValide())
        <div class="card">
            <x-empty-state icon="file" title="Le programme réaménagé de cette fédération n’est pas encore validé." />
            <p style="text-align: center; margin-top: 12px;"><a href="{{ route('campagnes.show', $campaign) }}" class="btn">Retour à la campagne</a></p>
        </div>
    @else
        <section class="quitus-summary" aria-label="Montants">
            <div>
                <span>Subvention accordée</span>
                <strong>{{ $fcfa($quitus->montantSubvention()) }} <small>FCFA</small></strong>
            </div>
            <div>
                <span>Total des activités</span>
                <strong>{{ $fcfa($quitus->totalActivites()) }} <small>FCFA</small></strong>
            </div>
            <div>
                <span>Activités</span>
                <strong>{{ $quitus->lignes->count() }}</strong>
            </div>
        </section>

        @if (abs($ecart) >= 1)
            <div class="notice notice-warning quitus-ecart" role="status">
                Le total des activités {{ $ecart > 0 ? 'dépasse' : 'est inférieur à' }} la subvention accordée de <strong>{{ $fcfa(abs($ecart)) }} FCFA</strong>.
                Le quitus arrête la subvention au montant accordé ; vérifiez le programme réaménagé avant de le délivrer.
            </div>
        @endif

        @unless ($delivre)
            <form method="POST" action="{{ route('campagnes.quitus.deliver', [$campaign, $federation]) }}" id="quitusForm"
                data-confirm="Délivrer le quitus à {{ $federation->federation_name }} ? Il deviendra téléchargeable par la fédération et ne pourra plus être modifié.">
                @csrf
        @endunless

        <section class="quitus-card" aria-labelledby="quitusActivitesTitre">
            <header class="quitus-card-head">
                <div>
                    <h2 id="quitusActivitesTitre">Activités et délai de justification</h2>
                    @php $joursQuitus = \App\Support\Delais::joursPour($quitus->allocation); @endphp
                    <p>
                        @if ($delivre)
                            Délai figé à la délivrance : les pièces de chaque activité sont à déposer <strong>{{ \App\Support\Delais::libelle($joursQuitus) }}</strong>.
                        @else
                            Les pièces de chaque activité seront à déposer <strong>{{ \App\Support\Delais::libelle($joursQuitus) }}</strong> (délai en vigueur, réglé dans <a href="{{ role_route('delais.index') }}">Délais et sessions</a>). Il sera figé sur le quitus à sa délivrance.
                        @endif
                    </p>
                </div>
            </header>

            @if ($quitus->lignes->isEmpty())
                <x-empty-state icon="list" title="Le programme réaménagé ne contient aucune activité." :compact="true" />
            @else
                <div class="table-responsive" tabindex="0" role="region" aria-label="Activités du quitus : défilement horizontal">
                    <table class="quitus-table">
                        <thead>
                            <tr>
                                <th scope="col" class="is-num">N°</th>
                                <th scope="col">Activité</th>
                                <th scope="col" class="is-amount">Montant (FCFA)</th>
                                <th scope="col">Période prévue</th>
                                <th scope="col">Délai de justification</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($quitus->lignes as $index => $ligne)
                                <tr>
                                    <td class="is-num">{{ $index + 1 }}</td>
                                    <td>
                                        <span class="quitus-activite">{{ $ligne->designation ?: $ligne->sous_axe_label }}</span>
                                        <span class="quitus-sous-axe">{{ $ligne->sous_axe_code }} · {{ $ligne->sous_axe_label }}</span>
                                    </td>
                                    <td class="is-amount">{{ $fcfa($ligne->montant) }}</td>
                                    <td>{{ $ligne->periode() ?? '-' }}</td>
                                    <td>{{ $joursQuitus }} j après la fin</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td></td>
                                <th scope="row">Total</th>
                                <td class="is-amount">{{ $fcfa($quitus->totalActivites()) }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </section>

        @unless ($delivre)
                <div class="creation-actions campaign-save-bar">
                    <p>Le PDF reprend le modèle officiel : visas du DSHN et de la DG des sports, observations de la DGF et dates sont apposés à la main sur le document imprimé.</p>
                    <div class="btn-group">
                        <button type="submit" class="btn info" formaction="{{ route('campagnes.quitus.preview', [$campaign, $federation]) }}" formtarget="_blank" formnovalidate data-skip-confirm><x-ui-icon name="eye" /> Aperçu du PDF</button>
                        <button type="submit" class="btn primary" @disabled($quitus->lignes->isEmpty())>Délivrer le quitus</button>
                    </div>
                </div>
            </form>
        @endunless
    @endif
@endsection

