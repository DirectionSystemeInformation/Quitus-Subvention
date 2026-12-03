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
        <div class="notice notice-error" role="alert">La sauvegarde a échoué : {{ session('sauvegarde_erreur') }}</div>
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
        ['Copies de la base gardées', count($etat['copies']), 'bi-database', 'blue', null],
        ['Pièces copiées', $etat['fichiers'] ? number_format($etat['fichiers']['total'], 0, ',', ' ') : '-', 'bi-files', 'gold', null],
        ['Espace occupé', Sauvegarde::taille($etat['taille']), 'bi-hdd', 'violet', null],
    ]])

    <div class="dash-grid">
        <section class="dash-card span-7">
            <div class="dash-card-header"><h2>Copies de la base</h2></div>
            <div class="dash-card-body">
                @if ($etat['copies'])
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Copies de la base">
                        <table class="market-table sauvegardes-copies">
                            <thead><tr><th scope="col">Date</th><th scope="col">Fichier</th><th scope="col">Taille</th></tr></thead>
                            <tbody>
                                @foreach ($etat['copies'] as $copie)
                                    <tr>
                                        <td>{{ $copie['date']->format('d/m/Y à H:i') }}</td>
                                        <td><code>{{ $copie['fichier'] }}</code></td>
                                        <td>{{ Sauvegarde::taille($copie['taille']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>Aucune copie pour l’instant.</p>
                @endif
                @if ($etat['base'] && $etat['fichiers'] && ! $etat['alerte'])
                    <p class="sauvegarde-detail">Dernière sauvegarde : {{ $etat['base']['tables'] }} tables et {{ number_format($etat['base']['lignes'], 0, ',', ' ') }} lignes ;
                        {{ number_format($etat['fichiers']['total'], 0, ',', ' ') }} pièces ({{ Sauvegarde::taille($etat['fichiers']['taille']) }})@if ($etat['fichiers']['retirees']), plus {{ $etat['fichiers']['retirees'] }} pièce{{ $etat['fichiers']['retirees'] > 1 ? 's' : '' }} retirée{{ $etat['fichiers']['retirees'] > 1 ? 's' : '' }} de la plateforme, gardée{{ $etat['fichiers']['retirees'] > 1 ? 's' : '' }} {{ $etat['jours'] }} jours @endif.
                        Durée : {{ number_format((float) $etat['duree'], 1, ',', ' ') }} s.</p>
                @endif
            </div>
        </section>

        <section class="dash-card span-5">
            <div class="dash-card-header"><h2>Où sont les sauvegardes ?</h2></div>
            <div class="dash-card-body">
                <p>Dossier du serveur : <code>{{ $etat['dossier'] }}</code></p>
                <ul class="sauvegarde-liste">
                    <li><code>base/</code> : une copie de la base par sauvegarde ; les 7 plus récentes sont toujours gardées.</li>
                    <li><code>fichiers/</code> : la copie des pièces déposées ; une pièce retirée de la plateforme y reste {{ $etat['jours'] }} jours.</li>
                    <li><code>LISEZMOI.txt</code> : la marche à suivre pour restaurer.</li>
                </ul>
                @if ($etat['dans_la_plateforme'])
                    <div class="notice notice-warning">Ce dossier est sur le même serveur que la plateforme : faites-le copier régulièrement ailleurs (autre disque ou autre machine). Sinon, une panne du disque emporterait aussi les sauvegardes. Le dossier se règle avec <code>SAUVEGARDE_DOSSIER</code> dans le fichier <code>.env</code>.</div>
                @endif
                <p class="sauvegarde-detail">Par sécurité, les copies ne se téléchargent pas depuis la plateforme : elles contiennent toutes les données (comptes, dossiers des fédérations, athlètes).</p>
            </div>
        </section>
    </div>
@endsection
