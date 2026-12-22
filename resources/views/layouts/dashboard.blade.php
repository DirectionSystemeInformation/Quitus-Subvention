<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') · Quitus</title>
    <link href="{{ asset_versionne('vendor/inter/inter.css') }}" rel="stylesheet">
    <link href="{{ asset_versionne('css/utilitaires.css') }}" rel="stylesheet">
    <script src="{{ asset_versionne('js/styles-dynamiques.js') }}" defer></script>
    <link href="{{ asset_versionne('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-style.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/app-enhancements.css') }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/platform.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/creation-forms.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/interactions.css') }}">
</head>
<body class="platform-app">
    <a class="skip-link" href="#mainContent">Aller au contenu</a>
    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Ouvrir le menu" aria-controls="sidebar" aria-expanded="false">
        <div class="hamburger">
            <span></span>
            <span></span>
            <span></span>
        </div>
    </button>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="platform-layout">
        @include('layouts.partials.platform-navigation')

        <!-- Main Content -->
        <main class="platform-main" id="mainContent" tabindex="-1">
            <header class="platform-topbar">
                <div class="platform-institution-wrap"><x-flag :width="33" /><div class="platform-institution">Ministère des Sports, de la Jeunesse et de l’Emploi<span>Plateforme nationale de gestion des subventions sportives</span></div></div>
                <div class="platform-topbar-tools">
                    @if (auth()->user()->isDshn())
                        <form method="GET" action="{{ role_route('search.index') }}" class="platform-search" role="search">
                            <x-ui-icon name="search" />
                            <input type="search" name="q" aria-label="Rechercher dans la plateforme" placeholder="Rechercher une fédération, un document…" value="{{ request()->routeIs('*.search.index') ? request('q') : '' }}">
                            <button type="submit" aria-label="Lancer la recherche"><x-ui-icon name="arrow" /></button>
                        </form>
                    @endif
                    @include('layouts.partials.avis-cloche')
                    @include('layouts.partials.platform-usermenu', ['portail' => 'quitus'])
                </div>
            </header>

            <div class="platform-content">
                @if (auth()->user()?->isSuperAdmin())
                    <div class="notice notice-info notice-consultation" role="note"><strong>Mode consultation.</strong> Compte super administrateur : les écrans métier s’ouvrent en lecture seule, pour le dépannage.</div>
                @endif
                @if (session('status'))
                    <div id="flashStatus" class="notice notice-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->hasAny(['consultation', 'trop_de_tentatives']))
                    <div class="notice notice-warning" role="alert">{{ $errors->first('consultation') ?: $errors->first('trop_de_tentatives') }}</div>
                @elseif ($errors->any())
                    @php($nbChampsACorriger = count($errors->getMessages()))
                    <section id="flashErrors" class="notice notice-error" role="alert" tabindex="-1" aria-labelledby="errorSummaryTitle">
                        <h2 id="errorSummaryTitle">{{ $nbChampsACorriger === 1 ? 'Un point est à corriger' : $nbChampsACorriger.' points sont à corriger' }} : l’indication se trouve aussi sous le champ concerné.</h2>
                        <ul>
                            @foreach ($errors->getMessages() as $field => $messages)
                                @foreach ($messages as $error)
                                    <li data-error-field="{{ $field }}">{{ $error }}</li>
                                @endforeach
                            @endforeach
                        </ul>
                    </section>
                @endif

                @yield('content')

                <footer class="copyright">
                    <x-flag :width="21" label="" /> &copy; {{ date('Y') }} Ministère des Sports, de la Jeunesse et de l'Emploi · Direction du Sport de Haut Niveau
                </footer>
            </div>
        </main>
    </div>

    <!-- Confirmation Modal -->
    <div class="modal-overlay" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" aria-describedby="confirmModalMessage">
        <div class="modal-box">
            <h3 id="confirmModalTitle">Confirmer l'action</h3>
            <p id="confirmModalMessage"></p>
            <div class="modal-actions">
                <button type="button" class="btn" id="confirmModalCancel">Annuler</button>
                <button type="button" class="btn danger" id="confirmModalConfirm">Confirmer</button>
            </div>
        </div>
    </div>

    <!-- Reject Reason Modal -->
    <div class="modal-overlay" id="rejectReasonModal" role="dialog" aria-modal="true" aria-labelledby="rejectReasonTitle">
        <div class="modal-box">
            <h3 id="rejectReasonTitle">Motiver le rejet</h3>
            <form method="POST" id="rejectReasonForm">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="rejectReasonInput">Motif du rejet</label>
                    <textarea name="rejection_reason" id="rejectReasonInput" class="form-input" rows="3" required placeholder="Expliquez le motif du rejet…" aria-describedby="rejectReasonAide"></textarea>
                    <p class="form-hint" id="rejectReasonAide" hidden></p>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" id="rejectReasonCancel">Annuler</button>
                    <button type="submit" class="btn danger">Rejeter</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset_versionne('js/templatemo-crypto-script.js') }}"></script>
    <script src="{{ asset_versionne('js/usermenu.js') }}"></script>
    <script src="{{ asset_versionne('js/verification-formulaires.js') }}"></script>
    <script src="{{ asset_versionne('js/avis.js') }}"></script>
    <script src="{{ asset_versionne('js/comportements.js') }}"></script>
    @stack('scripts')
    <script src="{{ asset_versionne('js/interactions.js') }}"></script>
    <script src="{{ asset_versionne('js/pagination-tableaux.js') }}"></script>
</body>
</html>
