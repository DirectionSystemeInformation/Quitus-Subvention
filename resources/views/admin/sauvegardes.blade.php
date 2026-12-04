@extends('layouts.dashboard', ['active' => 'sauvegardes'])
@section('title', 'Sauvegardes')
@use('App\Support\Sauvegarde')
@section('content')
    <x-page-heading title="Sauvegardes" eyebrow="Administration"
        :description="'Chaque nuit à '.$etat['heure'].', la plateforme copie la base de données et les pièces déposées. Les copies de la base sont gardées '.$etat['jours'].' jours.'">
        <form method="POST" action="{{ route('admin.sauvegardes.store') }}">
            @csrf
            <button type="submit" class="btn primary"><x-ui-icon name="database" /> Sauvegarder maintenant</button>
        </form>
    </x-page-heading>

    @if (session('sauvegarde_erreur'))
        <div class="notice notice-error" role="alert">La sauvegarde a échoué. {{ session('sauvegarde_erreur') }}</div>
    @elseif ($alerte = Sauvegarde::messageAlerte($etat))
        <div @class(['notice', 'notice-error' => $etat['alerte'] === 'echec', 'notice-warning' => $etat['alerte'] !== 'echec']) role="alert">{{ $alerte }}</div>
    @endif

    @php
        // Valeur courte dans la vignette (« Aujourd’hui », « Hier », date) ; l'heure va dans le libellé.
        $reussite = $etat['reussite'];
        $jour = match (true) {
            $reussite === null => 'Aucune',
            $reussite->isToday() => 'Aujourd’hui',
            $reussite->isYesterday() => 'Hier',
            default => $reussite->format('d/m/Y'),
        };
    @endphp
    @include('tableau-de-bord._kpis', ['kpis' => [
        [$reussite ? 'Dernière sauvegarde réussie, à '.$reussite->format('H:i') : 'Dernière sauvegarde réussie', $jour, 'bi-clock-history', $etat['alerte'] ? 'red' : 'green', null],
        ['Copies des données gardées', count($etat['copies']), 'bi-database', 'blue', null],
        ['Pièces jointes copiées', $etat['fichiers'] ? number_format($etat['fichiers']['total'], 0, ',', ' ') : '-', 'bi-files', 'gold', null],
        ['Espace occupé', Sauvegarde::taille($etat['taille']), 'bi-hdd', 'violet', null],
    ]])

    <div class="dash-grid">
        <section class="dash-card span-7">
            <div class="dash-card-header"><h2>Copies des données</h2></div>
            <div class="dash-card-body">
                @if ($etat['copies'])
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Copies des données">
                        <table class="market-table sauvegardes-copies">
                            <thead><tr><th scope="col">Date</th><th scope="col">Contenu</th><th scope="col">Taille</th></tr></thead>
                            <tbody>
                                @foreach ($etat['copies'] as $copie)
                                    <tr>
                                        <td>{{ $copie['date']->format('d/m/Y à H:i') }}</td>
                                        <td>Copie complète des données</td>
                                        <td>{{ Sauvegarde::taille($copie['taille']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>Aucune copie pour l’instant.</p>
                @endif
                @if ($etat['fichiers'] && ! $etat['alerte'])
                    <p class="sauvegarde-detail">Dernière sauvegarde : toutes les données de la plateforme et
                        {{ number_format($etat['fichiers']['total'], 0, ',', ' ') }} pièce{{ $etat['fichiers']['total'] > 1 ? 's' : '' }} jointe{{ $etat['fichiers']['total'] > 1 ? 's' : '' }}@if ($etat['fichiers']['retirees']), plus {{ $etat['fichiers']['retirees'] }} pièce{{ $etat['fichiers']['retirees'] > 1 ? 's' : '' }} retirée{{ $etat['fichiers']['retirees'] > 1 ? 's' : '' }} de la plateforme, gardée{{ $etat['fichiers']['retirees'] > 1 ? 's' : '' }} {{ $etat['jours'] }} jours @endif.</p>
                @endif
            </div>
        </section>

        <section class="dash-card span-5">
            <div class="dash-card-header"><h2>Comment vos données sont protégées</h2></div>
            <div class="dash-card-body">
                <ul class="sauvegarde-liste">
                    <li>Chaque nuit, la plateforme fait une copie complète de ses données et des pièces jointes déposées.</li>
                    <li>Les 7 copies les plus récentes sont toujours gardées ; une pièce retirée de la plateforme reste dans les copies {{ $etat['jours'] }} jours.</li>
                    <li>Les copies restent sur le serveur et ne se téléchargent pas depuis la plateforme : elles contiennent toutes les données (comptes, dossiers des fédérations, athlètes).</li>
                    <li>En cas de problème, l’équipe technique peut remettre la plateforme dans l’état d’une de ces copies.</li>
                </ul>
                @if ($etat['dans_la_plateforme'])
                    <div class="notice notice-warning">Les copies sont sur le même serveur que la plateforme. Demandez à l’équipe technique de les recopier régulièrement sur un autre support : en cas de panne du serveur, elles seraient perdues avec lui.</div>
                @endif
            </div>
        </section>
    </div>
@endsection
