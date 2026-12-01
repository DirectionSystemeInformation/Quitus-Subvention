{{-- Menu du compte, commun aux deux portails : changement de portail, profil, déconnexion. --}}
@php
    $menuUser = auth()->user();
    $menuRole = $role ?? \App\Support\PlatformNavigation::roleLabel($menuUser);
@endphp
<div class="platform-usermenu" data-usermenu>
    <button type="button" class="platform-usermenu-toggle" aria-expanded="false" aria-haspopup="true" aria-controls="platformUserMenu">
        <span class="platform-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($menuUser->name, 0, 1)) }}</span>
        <span class="platform-usermenu-id" title="{{ $menuUser->name }}"><strong>{{ $menuUser->name }}</strong><small>{{ $menuRole }}</small></span>
        <svg class="platform-usermenu-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </button>
    <div class="platform-usermenu-panel" id="platformUserMenu" hidden>
        <div class="platform-usermenu-head"><strong>{{ $menuUser->name }}</strong><small>{{ $menuUser->email }}</small></div>
        @if ($menuUser->aAccesQuitus() && $menuUser->aAccesTalents())
            <a class="platform-usermenu-item" href="{{ route('portails') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4 3 8l4 4M3 8h14M17 20l4-4-4-4m4 4H7"/></svg>
                <span>Changer de portail<small>{{ $portail === 'talents' ? 'Aller sur Quitus de subvention' : 'Aller sur Suivi des talents' }}</small></span>
            </a>
        @endif
        <a class="platform-usermenu-item" href="{{ route('profile.edit') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            <span>Mon profil<small>Identité, mot de passe et accès</small></span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="platform-usermenu-item is-danger">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                <span>Déconnexion</span>
            </button>
        </form>
    </div>
</div>
