@extends('layouts.dashboard', ['active' => 'fiches'])

@section('title', 'Fiches de renseignement '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/fiche-renseignement.css') }}">
@endpush

@php
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    $pct = fn ($taux) => $taux !== null ? str_replace('.', ',', $taux).' %' : '-';
@endphp

@section('content')
    <div class="fiches-page">
        <x-page-heading title="Fiches de renseignement" eyebrow="Évaluation annuelle d’exécution"
            description="Vérifiez la fiche de chaque fédération : vous pouvez la compléter, la valider ou demander une correction.">
            <form method="GET" action="{{ role_route('fiches.index') }}" class="fiche-annee">
                <label for="fichesAnnee">Année</label>
                <select id="fichesAnnee" name="annee" class="form-select" data-envoi-auto>
                    @foreach ($annees as $choix)<option value="{{ $choix }}" @selected($choix === $annee)>{{ $choix }}</option>@endforeach
                </select>
                <noscript><button type="submit" class="btn">Afficher</button></noscript>
            </form>
        </x-page-heading>

        <div class="fiches-compteurs">
            <div class="is-attention"><strong>{{ $compteurs['a_verifier'] }}</strong><span>À vérifier</span></div>
            <div class="is-success"><strong>{{ $compteurs['validees'] }}</strong><span>Validées</span></div>
            <div class="is-danger"><strong>{{ $compteurs['a_corriger'] }}</strong><span>À corriger</span></div>
            <div><strong>{{ $compteurs['non_soumises'] }}</strong><span>Non soumises</span></div>
        </div>

        <section class="card" aria-label="Fiches {{ $annee }}">
            @if ($lignes->isEmpty())
                <x-empty-state icon="users" title="Aucune fédération active." />
            @else
                <div class="table-responsive">
                    <table class="market-table fiches-table" data-pagination="10">
                        <thead>
                            <tr>
                                <th scope="col">Fédération</th>
                                <th scope="col">État</th>
                                <th scope="col" class="is-amount">Taux de réalisation</th>
                                <th scope="col" class="is-amount">Ressources</th>
                                <th scope="col" class="is-amount">Autofinancement</th>
                                <th scope="col" class="is-amount">Médailles</th>
                                <th scope="col"><span class="sr-only">Action</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lignes as ['federation' => $federation, 'fiche' => $fiche])
                                @php
                                    $statut = $fiche?->statut;
                                    [$libelle, $ton] = match ($statut) {
                                        'soumise' => ['À vérifier', 'status-neutral'],
                                        'validee' => ['Validée', 'status-gain'],
                                        'a_corriger' => ['À corriger', 'status-loss'],
                                        'brouillon' => ['Brouillon', 'status-muted'],
                                        default => ['Non commencée', 'status-muted'],
                                    };
                                    $ouvrable = $fiche && $statut !== 'brouillon';
                                @endphp
                                <tr @if ($ouvrable) data-href="{{ role_route('fiches.show', $fiche) }}" @endif>
                                    <td><strong>{{ $federation->federation_name }}</strong></td>
                                    <td><span class="status-badge {{ $ton }}">{{ $libelle }}</span>@if ($fiche?->submitted_at)<small class="fiches-date">soumise le {{ $fiche->submitted_at->format('d/m/Y') }}</small>@endif</td>
                                    <td class="is-amount">{{ $ouvrable ? $pct($fiche->tauxRealisation()) : '-' }}</td>
                                    <td class="is-amount">{{ $ouvrable ? $fcfa($fiche->montantTotal()) : '-' }}</td>
                                    <td class="is-amount">{{ $ouvrable ? $pct($fiche->tauxAutofinancement()) : '-' }}</td>
                                    <td class="is-amount">{{ $ouvrable ? $fiche->totalMedailles() : '-' }}</td>
                                    <td class="fiches-action">
                                        @if ($ouvrable)
                                            <a href="{{ role_route('fiches.show', $fiche) }}" class="btn btn-sm {{ $statut === 'soumise' ? 'primary' : '' }}">{{ $statut === 'soumise' ? 'Vérifier' : 'Ouvrir' }}</a>
                                        @else
                                            <span class="fiches-attente">{{ $statut === 'brouillon' ? 'En cours de saisie' : 'Pas encore commencée' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script @nonce>
        document.querySelectorAll('.fiches-table tr[data-href]').forEach(ligne => {
            ligne.addEventListener('click', event => {
                if (event.target.closest('a, button') || window.getSelection().toString()) return;
                window.location.href = ligne.dataset.href;
            });
        });
    </script>
@endpush
