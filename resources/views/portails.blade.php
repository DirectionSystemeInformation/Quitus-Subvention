<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Choisir un portail - {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset_versionne('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/portails.css') }}">
</head>
@php
    $nom = $user->federation_name ?: $user->name;
    $initiales = collect(preg_split('/\s+/', trim($nom)))->filter()->take(2)->map(fn ($mot) => mb_strtoupper(mb_substr($mot, 0, 1)))->implode('');
    // Ce qui attend l'utilisateur côté Quitus.
    $avisNonLus = $user->unreadNotifications()->count();
    $aExaminer = $user->isDshn() ? \App\Models\Report::where('status', 'soumis')->count() : 0;
@endphp
<body class="portails-page">
    <div class="portails-fonds" aria-hidden="true">
        @foreach (images_de_fond() as $image)
            <div @class(['portails-fond', 'is-active' => $loop->first]) style="--fond: url('{{ $image }}');"></div>
        @endforeach
    </div>
    <div class="portails-ruban" aria-hidden="true"></div>

    <header class="portails-entete">
        <div class="portails-institution">
            <span class="portails-armoiries"><img src="{{ asset('img/armoiries.png') }}" alt="" width="34" height="41"></span>
            <span><strong>Ministère des Sports, de la Jeunesse et de l’Emploi</strong><small><x-flag :width="18" label="" /> Burkina Faso</small></span>
        </div>
        <div class="portails-compte">
            <span class="portails-utilisateur">
                <span class="portails-avatar" aria-hidden="true">{{ $initiales ?: 'U' }}</span>
                <span><strong>{{ $nom }}</strong><small>{{ \App\Support\PlatformNavigation::roleLabel($user) }}</small></span>
            </span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="portails-deconnexion" aria-label="Se déconnecter">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9"/></svg>
                    <span class="portails-deconnexion-texte">Se déconnecter</span>
                </button>
            </form>
        </div>
    </header>

    <main class="portails-principal">
        <section class="portails-accueil" aria-labelledby="portailsTitre">
            <p class="portails-sur-titre"><span class="portails-point" aria-hidden="true"></span>Espace de travail · {{ ucfirst(now()->locale('fr')->translatedFormat('l j F Y')) }}</p>
            <h1 id="portailsTitre">Bonjour, <span>{{ $nom }}</span></h1>
            <p class="portails-intro">Un seul compte pour les deux plateformes du Ministère. Choisissez celle sur laquelle vous travaillez : vous passerez de l’une à l’autre à tout moment depuis le menu de votre compte.</p>
        </section>

        <nav class="portails-cartes" aria-label="Portails disponibles">
            <a class="portail-carte is-quitus" href="{{ route(home_route_name($user)) }}">
                <span class="portail-filigrane" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                </span>
                <span class="portail-tete">
                    <span class="portail-icone" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                    </span>
                    <span class="portail-etiquette">Subventions des fédérations</span>
                </span>
                <h2>Quitus de subvention</h2>
                <p class="portail-description">Du programme d’activités au quitus de déblocage : instruction des dossiers, campagnes de subvention et justification des dépenses.</p>
                <ul class="portail-fonctions">
                    <li>Rapports et programmes d’activités</li>
                    <li>Campagnes, pondération et répartition</li>
                    <li>Quitus et justification des activités</li>
                </ul>
                @if ($avisNonLus || $aExaminer)
                    <span class="portail-attente">
                        @if ($aExaminer)<span>{{ $aExaminer }} document{{ $aExaminer > 1 ? 's' : '' }} à examiner</span>@endif
                        @if ($avisNonLus)<span>{{ $avisNonLus }} avis non lu{{ $avisNonLus > 1 ? 's' : '' }}</span>@endif
                    </span>
                @endif
                <span class="portail-espace" aria-hidden="true"></span>
                <span class="portail-action">Ouvrir le portail<span class="portail-fleche" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></span></span>
            </a>

            <a class="portail-carte is-talents" href="{{ route('suivi.dashboard') }}">
                <span class="portail-filigrane" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="currentColor"><polygon points="12,2 15,9 22,9.3 16.6,14 18.5,21 12,17 5.5,21 7.4,14 2,9.3 9,9"/></svg>
                </span>
                <span class="portail-tete">
                    <span class="portail-icone" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="26" height="26" fill="#fcd116"><polygon points="12,2 15,9 22,9.3 16.6,14 18.5,21 12,17 5.5,21 7.4,14 2,9.3 9,9"/></svg>
                    </span>
                    <span class="portail-etiquette">Sport de haut niveau</span>
                </span>
                <h2>Suivi des talents sportifs</h2>
                <p class="portail-description">Le suivi national des athlètes, de la détection à la reconversion : licences, performances, santé et accompagnement.</p>
                <ul class="portail-fonctions">
                    <li>Athlètes, licences et disciplines</li>
                    <li>Performances et suivi médical</li>
                    <li>Bourses et reconversion</li>
                </ul>
                <span class="portail-espace" aria-hidden="true"></span>
                <span class="portail-action">Ouvrir le portail<span class="portail-fleche" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></span></span>
            </a>
        </nav>
    </main>

    <footer class="portails-pied">
        <span>&copy; {{ date('Y') }} Ministère des Sports, de la Jeunesse et de l’Emploi · Direction du Sport de Haut Niveau</span>
    </footer>

    <script src="{{ asset_versionne('js/portails.js') }}"></script>
</body>
</html>
