<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mot de passe oublié · Quitus</title>
    <link href="{{ asset_versionne('vendor/inter/inter.css') }}" rel="stylesheet">
    <link href="{{ asset_versionne('css/utilitaires.css') }}" rel="stylesheet">
    <script src="{{ asset_versionne('js/styles-dynamiques.js') }}" defer></script>
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-style.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-login.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/app-enhancements.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/auth.css') }}">
</head>
<body class="auth-page">
    <div class="auth-branding">
        @include('auth.partials.fonds')
        <div class="branding-content">
            <img src="{{ asset('img/armoiries.png') }}" alt="Armoiries du Burkina Faso" class="branding-logo branding-crest">
            <p class="branding-country"><x-flag :width="27" label="" />Burkina Faso</p>
            <h2 class="branding-title branding-title-ministry">Ministère des Sports, de la Jeunesse et de l'Emploi</h2>
            <p class="branding-subtitle">Un seul compte pour les deux plateformes du Ministère : Quitus de subvention et Suivi des talents sportifs.</p>
        </div>
    </div>

    <div class="auth-form-container">
        <div class="auth-form-wrapper">
            <a href="{{ url('/') }}" class="auth-home-link">← Retour à l'accueil</a>
            <div class="form-header">
                <h1>Mot de passe oublié</h1>
                <p>Indiquez votre adresse e-mail, nous vous enverrons un lien de réinitialisation</p>
            </div>

            @if (session('status'))
                <div class="auth-feedback auth-feedback-success" role="status">{{ session('status') }}</div>
            @endif
            @error('trop_de_tentatives')
                <div class="auth-feedback auth-feedback-error" role="alert">{{ $message }}</div>
            @enderror

            <form class="auth-form active" method="POST" action="{{ route('password.email') }}">
                @csrf
                <p class="auth-required-hint">L'adresse e-mail est obligatoire.</p>
                <div class="form-group">
                    <label for="forgotEmail" class="form-label">Adresse e-mail</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                            <polyline points="22,6 12,13 2,6"/>
                        </svg>
                        <input type="email" id="forgotEmail" name="email" class="form-input" placeholder="votre@email.com" value="{{ old('email') }}" autocomplete="email" autocapitalize="none" spellcheck="false" @if ($errors->has('email')) aria-invalid="true" aria-describedby="forgotEmailError" @endif required>
                    </div>
                    {{-- Zone toujours présente, vide et masquée sans erreur, comme le résumé de la page de connexion --}}
                    <p id="forgotEmailError" class="field-error" role="alert" @unless ($errors->has('email')) hidden @endunless>{{ $errors->first('email') }}</p>
                </div>

                <button type="submit" class="submit-btn">Envoyer le lien de réinitialisation</button>

                <p class="form-footer">
                    <a href="{{ route('login') }}">Retour à la connexion</a>
                </p>
            </form>
        </div>

        <p class="copyright">
            &copy; {{ date('Y') }} Ministère des Sports, de la Jeunesse et de l'Emploi
        </p>
    </div>

    <script src="{{ asset_versionne('js/templatemo-crypto-script.js') }}"></script>
    <script src="{{ asset_versionne('js/auth-fonds.js') }}"></script>
    <script src="{{ asset_versionne('js/verification-formulaires.js') }}"></script>
</body>
</html>
