@extends('layouts.dashboard', ['active' => 'dgf-federations'])

@section('title', 'Fédérations et programmes '.$annee)

@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/statistiques.css') }}">
@endpush

@php $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA'; @endphp

@section('content')
    <x-page-heading title="Fédérations et programmes" eyebrow="Exercice {{ $annee }}"
        description="Programmes validés par la DSHN, quitus délivrés et avancement des justifications, fédération par fédération.">
        @include('statistiques._annee', ['route' => route('dgf.federations.index')])
    </x-page-heading>

    <section class="card" aria-label="Fédérations {{ $annee }}">
        @if ($lignes->isEmpty())
            <x-empty-state icon="users" title="Aucun programme validé pour {{ $annee }}." description="Les fédérations apparaîtront ici dès la validation de leur programme par la DSHN." />
        @else
            <div class="table-responsive">
                <table class="market-table stats-table" data-pagination="10">
                    <thead>
                        <tr>
                            <th scope="col">Fédération</th>
                            <th scope="col">Programme budgétisé</th>
                            <th scope="col">Programme réaménagé</th>
                            <th scope="col">Quitus</th>
                            <th scope="col">Justifications</th>
                            <th scope="col"><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lignes as $l)
                            @php
                                $lien = route('dgf.federations.show', [$l['federation'], 'annee' => $annee]);
                                $part = $l['activites'] ? round($l['validees'] / $l['activites'] * 100) : 0;
                            @endphp
                            <tr data-href="{{ $lien }}">
                                <td><a href="{{ $lien }}" class="table-link">{{ $l['federation']->federation_name }}</a></td>
                                <td>
                                    @if ($l['budgetise'])<span class="status-badge status-gain">Validé</span><small class="stats-sous">{{ $fcfa($l['budgetise']->budget_lines_sum_montant) }}</small>@else<span class="stats-muted">-</span>@endif
                                </td>
                                <td>
                                    @if ($l['reamenage'])<span class="status-badge status-gain">Validé</span><small class="stats-sous">{{ $fcfa($l['montant_prevu']) }} · {{ $l['activites'] }} activité{{ $l['activites'] > 1 ? 's' : '' }}</small>@else<span class="stats-muted">Non encore validé</span>@endif
                                </td>
                                <td>
                                    @if ($l['allocation']?->quitus_delivered_at)
                                        <span class="status-badge status-gain">Délivré</span><small class="stats-sous">le {{ $l['allocation']->quitus_delivered_at->format('d/m/Y') }} · {{ $fcfa($l['allocation']->montant_final) }}</small>
                                    @elseif ($l['allocation'])
                                        <span class="status-badge status-muted">En attente</span>
                                    @else
                                        <span class="stats-muted">-</span>
                                    @endif
                                </td>
                                <td class="stats-progression">
                                    @if ($l['activites'])
                                        <span><strong>{{ $l['validees'] }}</strong> validée{{ $l['validees'] > 1 ? 's' : '' }} · {{ $l['transmises'] }} transmise{{ $l['transmises'] > 1 ? 's' : '' }} / {{ $l['activites'] }}</span>
                                        <span class="stats-barre" role="img" aria-label="{{ $part }} % des activités validées"><span style="width: {{ $part }}%"></span></span>
                                    @else
                                        <span class="stats-muted">-</span>
                                    @endif
                                </td>
                                <td class="stats-action"><a href="{{ $lien }}" class="btn btn-sm">Consulter</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection

@push('scripts')
    @include('statistiques._lignes-cliquables')
@endpush
