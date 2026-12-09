<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titre', 'Tableau de bord') · {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    {{-- Même identité visuelle que Quitus : variables, cadre (barre latérale, en-tête), puis habillage de Bootstrap --}}
    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/platform.css') }}">
    <link rel="stylesheet" href="{{ asset('css/suivi-theme.css') }}">
    @stack('styles')
</head>
<body class="suivi-app">
<a class="skip-link" href="#mainContent">Aller au contenu</a>
<button class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Ouvrir le menu" aria-controls="sidebar" aria-expanded="false">
    <span class="hamburger"><span></span><span></span><span></span></span>
</button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="platform-layout">
    <aside class="platform-sidebar" id="sidebar" aria-label="Navigation principale">
        <a class="platform-brand" href="{{ route('suivi.dashboard') }}" aria-label="Suivi des talents : accueil">
            <img src="{{ asset('img/armoiries.png') }}" alt="" width="38" height="46">
            <span><strong>TALENTS<span class="brand-point">.</span></strong><small>Suivi des talents sportifs</small></span>
        </a>
        <div class="platform-workspace"><span class="workspace-indicator" aria-hidden="true"></span>{{ auth()->user()->getRoleNames()->first() ?? 'Mon espace' }}{{ auth()->user()->federationTalents() ? ' · '.auth()->user()->federationTalents()->sigle : '' }}</div>
        <nav class="platform-navigation">
            @foreach (config('talents.menu') as $groupe)
                @php($liens = collect($groupe['liens'])->filter(fn ($l) => ! $l[3] || auth()->user()->can($l[3])))
                @if ($liens->isNotEmpty())
                    <div class="platform-nav-group">
                        @if ($groupe['titre'])<p class="platform-nav-label">{{ $groupe['titre'] }}</p>@endif
                        @foreach ($liens as [$libelle, $route, $icone])
                            @php($prefixe = \Illuminate\Support\Str::beforeLast($route, '.'))
                            @php($actif = request()->routeIs($route) || ($route !== 'suivi.talents.validations' && str_ends_with($route, '.index') && request()->routeIs($prefixe.'.*') && ! request()->routeIs('suivi.talents.validations')))
                            <a href="{{ route($route) }}" class="platform-nav-link {{ $actif ? 'active' : '' }}" @if ($actif) aria-current="page" @endif>
                                <i class="bi {{ $icone }}" aria-hidden="true"></i><span>{{ $libelle }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endforeach
            @if (auth()->user()->aAccesQuitus())
                <div class="platform-nav-group">
                    <p class="platform-nav-label">Autre portail</p>
                    <a class="platform-nav-link" href="{{ route(home_route_name(auth()->user())) }}"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quitus de subvention</span></a>
                    @if (auth()->user()->isSuperAdmin())
                        <a class="platform-nav-link" href="{{ route('admin.users.index') }}"><i class="bi bi-life-preserver" aria-hidden="true"></i><span>Comptes agents</span></a>
                    @endif
                </div>
            @endif
        </nav>
    </aside>

    <main class="platform-main" id="mainContent" tabindex="-1">
        <header class="platform-topbar">
            <div class="platform-institution-wrap"><x-flag :width="33" /><div class="platform-institution">Ministère des Sports, de la Jeunesse et de l’Emploi<span>Plateforme nationale de suivi des talents sportifs</span></div></div>
            <div class="platform-topbar-tools">
                @can('talents.voir')
                    <form method="GET" action="{{ route('suivi.talents.index') }}" class="platform-search" role="search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input type="search" name="q" aria-label="Rechercher un talent" placeholder="Rechercher un talent (nom, ID TLT-FBF-…)" value="{{ request()->routeIs('suivi.talents.index') ? request('q') : '' }}">
                        <button type="submit" aria-label="Lancer la recherche"><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                    </form>
                @endcan
                @include('layouts.partials.platform-usermenu', ['portail' => 'talents',
                    'role' => auth()->user()->getRoleNames()->implode(', ').(auth()->user()->federationTalents() ? ' · '.auth()->user()->federationTalents()->sigle : '')])
            </div>
        </header>

        <div class="platform-content">
            @if (auth()->user()->isSuperAdmin())
                <div class="alert alert-info py-2"><i class="bi bi-eye" aria-hidden="true"></i> Mode consultation : en tant que super administrateur, vous consultez les écrans sans pouvoir valider, modifier, supprimer ni exporter.</div>
            @endif
            @foreach (['succes' => 'success', 'erreur' => 'danger'] as $cle => $type)
                @if (session($cle))
                    <div class="alert alert-{{ $type }} alert-dismissible fade show">{{ session($cle) }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
                @endif
            @endforeach
            @if ($errors->has('consultation'))
                <div class="alert alert-warning">{{ $errors->first('consultation') }}</div>
            @elseif ($errors->any())
                @php($nbChampsACorriger = count($errors->getMessages()))
                <div class="alert alert-danger" role="alert"><strong>{{ $nbChampsACorriger === 1 ? 'Un point est à corriger' : $nbChampsACorriger.' points sont à corriger' }} :</strong>
                    <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            @yield('contenu')

            <footer class="suivi-copyright">
                <x-flag :width="21" label="" /> &copy; {{ date('Y') }} Ministère des Sports, de la Jeunesse et de l'Emploi
            </footer>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/usermenu.js') }}"></script>
<script src="{{ asset('js/comportements.js') }}"></script>
<script src="{{ asset('js/pagination-tableaux.js') }}"></script>
<script src="{{ asset_versionne('js/verification-formulaires.js') }}"></script>
<script @nonce>
    document.querySelectorAll('select.recherche').forEach(el => new TomSelect(el, {allowEmptyOption: true, maxOptions: 500}));
    document.querySelectorAll('form[data-confirmer]').forEach(f => f.addEventListener('submit', e => {
        if (!confirm(f.dataset.confirmer)) e.preventDefault();
    }));
    // Menu mobile (même comportement que Quitus)
    (() => {
        const bouton = document.getElementById('mobileMenuToggle'), menu = document.getElementById('sidebar'), voile = document.getElementById('sidebarOverlay');
        const basculer = () => {
            const ouvert = menu.classList.toggle('active');
            bouton.classList.toggle('active', ouvert); voile.classList.toggle('active', ouvert);
            bouton.setAttribute('aria-expanded', String(ouvert));
            document.body.style.overflow = ouvert ? 'hidden' : '';
        };
        bouton.addEventListener('click', basculer); voile.addEventListener('click', basculer);
    })();
    // Palette aux couleurs de la plateforme (vert, rouge et or du drapeau, puis nuances)
    window.PALETTE = ['#007a3d', '#c8191c', '#d4a900', '#1d5aa6', '#00a85a', '#e5672d', '#6b4fa3', '#88968f', '#0f8a8a', '#b8457a', '#004322', '#a9dfc1'];
    if (window.Chart) { Chart.defaults.font.family = "'Inter', system-ui, sans-serif"; Chart.defaults.color = '#5a6a62'; }
</script>
@stack('scripts')
</body>
</html>
