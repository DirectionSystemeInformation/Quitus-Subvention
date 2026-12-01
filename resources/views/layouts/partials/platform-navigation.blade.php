@php
    $navigationUser = auth()->user();
    $navigationBadges = ['reports' => $sidebarSoumisReports ?? 0, 'programmes' => $sidebarSoumisProgrammes ?? 0, 'federations' => $sidebarPendingFederations ?? 0, 'dgf' => $sidebarDgfAExaminer ?? 0];
@endphp
<aside class="platform-sidebar" id="sidebar" aria-label="Navigation principale">
    <a class="platform-brand" href="{{ route(home_route_name($navigationUser)) }}" aria-label="Quitus : Accueil">
        <img src="{{ asset('img/armoiries.png') }}" alt="" width="38" height="46">
        <span><strong>QUITUS<span class="brand-point">.</span></strong><small>Subventions sportives</small></span>
    </a>
    <div class="platform-workspace"><span class="workspace-indicator" aria-hidden="true"></span>{{ \App\Support\PlatformNavigation::roleLabel($navigationUser) }}</div>
    <nav class="platform-navigation">
        @foreach (\App\Support\PlatformNavigation::groups($navigationUser) as $groupLabel => $items)
            <div class="platform-nav-group">
                <p class="platform-nav-label">{{ $groupLabel }}</p>
                @foreach ($items as $item)
                    <a class="platform-nav-link {{ ($active ?? '') === $item[0] ? 'active' : '' }}" href="{{ route(...(array) $item[1]) }}" @if (($active ?? '') === $item[0]) aria-current="page" @endif>
                        <x-ui-icon :name="$item[3]" /><span>{{ $item[2] }}</span>
                        @if (($navigationBadges[$item[4] ?? ''] ?? 0) > 0)<span class="platform-nav-count">{{ $navigationBadges[$item[4]] }}<span class="sr-only"> en attente</span></span>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
        @if ($navigationUser->aAccesTalents())
            <div class="platform-nav-group">
                <p class="platform-nav-label">Autre portail</p>
                <a class="platform-nav-link" href="{{ route('suivi.dashboard') }}">
                    <x-ui-icon name="users" /><span>Suivi des talents</span>
                </a>
            </div>
        @endif
    </nav>
</aside>
