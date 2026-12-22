<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion · Quitus</title>
    <link href="{{ asset_versionne('vendor/inter/inter.css') }}" rel="stylesheet">
    <link href="{{ asset_versionne('css/utilitaires.css') }}" rel="stylesheet">
    <script src="{{ asset_versionne('js/styles-dynamiques.js') }}" defer></script>
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-style.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-login.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/app-enhancements.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/creation-forms.css') }}">
    <link rel="stylesheet" href="{{ asset_versionne('css/auth.css') }}">
</head>
<body class="auth-page">
    @php
        $registerHasErrors = $errors->has('federation_name') || $errors->has('arrete_numero') || $errors->has('arrete_date') || $errors->has('arrete_fichier') || $errors->has('email') || $errors->has('password_confirmation') || old('federation_name') || old('email') || ($onglet ?? 'login') === 'register';
    @endphp

    <!-- Left Side - Branding -->
    <div class="auth-branding">
        @include('auth.partials.fonds')
        <div class="branding-content">
            <img src="{{ asset('img/armoiries.png') }}" alt="Armoiries du Burkina Faso" class="branding-logo branding-crest">
            <p class="branding-country"><x-flag :width="27" label="" />Burkina Faso</p>
            <h2 class="branding-title branding-title-ministry">Ministère des Sports, de la Jeunesse et de l'Emploi</h2>
            <p class="branding-subtitle">Un seul compte pour les deux plateformes du Ministère : vous choisissez votre portail juste après la connexion.</p>

            <ul class="branding-portails" aria-label="Plateformes accessibles avec votre compte">
                <li class="branding-portail">
                    <span class="branding-portail-icone" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/></svg>
                    </span>
                    <span><strong>Quitus de subvention</strong>Rapports et programmes d’activités, campagnes de répartition, délivrance du quitus.</span>
                </li>
                <li class="branding-portail">
                    <span class="branding-portail-icone is-talents" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24"><polygon fill="#fcd116" points="12,2 15,9 22,9.3 16.6,14 18.5,21 12,17 5.5,21 7.4,14 2,9.3 9,9"/></svg>
                    </span>
                    <span><strong>Suivi des talents sportifs</strong>Athlètes, licences, performances, suivi médical, bourses et reconversion.</span>
                </li>
            </ul>
            <p class="branding-confiance">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                Comptes des fédérations validés par la DSHN · accès sécurisés et tracés
            </p>
        </div>
    </div>

    <!-- Right Side - Form -->
    <div class="auth-form-container">
        <a href="{{ url('/') }}" class="auth-home-link">← Retour à l'accueil</a>
        <div class="auth-form-wrapper">
            <div class="form-header">
                <h1>Connexion</h1>
                <p>Fédérations et agents du Ministère : accédez à votre espace.</p>
            </div>

            @if (session('status'))
                <div class="auth-feedback auth-feedback-success" role="status">{{ session('status') }}</div>
            @endif

            @php
                // Chaque erreur s'affiche sous son champ : en haut, seulement un rappel discret
                // (et les rares messages qui ne concernent aucun champ du formulaire).
                $champsDuFormulaire = ['identifiant', 'password', 'federation_name', 'arrete_numero', 'arrete_date', 'arrete_fichier', 'email', 'password_confirmation'];
                $autresErreurs = collect($errors->getMessages())->except($champsDuFormulaire)->flatten();
                $nbChampsACorriger = count(array_intersect(array_keys($errors->getMessages()), $champsDuFormulaire));
            @endphp
            @if ($registerHasErrors && $nbChampsACorriger > 0)
                <div class="auth-feedback auth-feedback-error" role="alert" data-rappel-serveur>
                    {{ $nbChampsACorriger === 1 ? 'Un champ est à corriger' : $nbChampsACorriger.' champs sont à corriger' }} : l’indication se trouve sous le champ concerné.
                </div>
            @endif
            @if ($autresErreurs->isNotEmpty())
                <div class="auth-feedback auth-feedback-error" role="alert">
                    @foreach ($autresErreurs as $erreur)
                        <p>{{ $erreur }}</p>
                    @endforeach
                </div>
            @endif

            <!-- Tab Switcher -->
            <div class="auth-tabs" role="group" aria-label="Accès au compte">
                <button type="button" class="auth-tab {{ $registerHasErrors ? '' : 'active' }}" data-form="login" aria-controls="loginForm" aria-pressed="{{ $registerHasErrors ? 'false' : 'true' }}">Connexion</button>
                <button type="button" class="auth-tab {{ $registerHasErrors ? 'active' : '' }}" data-form="register" aria-controls="registerForm" aria-pressed="{{ $registerHasErrors ? 'true' : 'false' }}">Créer un compte</button>
            </div>

            <!-- Login Form -->
            <form class="auth-form {{ $registerHasErrors ? '' : 'active' }}" id="loginForm" method="POST" action="{{ route('login') }}">
                @csrf
                <div class="form-group">
                    <label for="loginIdentifier" class="form-label">E-mail ou numéro d'arrêté</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                            <polyline points="22,6 12,13 2,6"/>
                        </svg>
                        <input type="text" id="loginIdentifier" name="identifiant" class="form-input" placeholder="E-mail ou n° d'arrêté" value="{{ old('identifiant') }}" autocomplete="username" autocapitalize="none" spellcheck="false" @if ($errors->has('identifiant')) aria-invalid="true" aria-describedby="loginIdentifierError" @endif required>
                    </div>
                    @error('identifiant')
                        <p id="loginIdentifierError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="loginPassword" class="form-label">Mot de passe</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                            <path d="M7 11V7a5 5 0 0110 0v4"/>
                        </svg>
                        <input type="password" name="password" class="form-input" id="loginPassword" placeholder="Votre mot de passe" autocomplete="current-password" @if (!$registerHasErrors && $errors->has('password')) aria-invalid="true" aria-describedby="loginPasswordError" @endif required>
                        <button type="button" class="password-toggle" data-target="loginPassword" aria-controls="loginPassword" aria-label="Afficher le mot de passe" aria-pressed="false">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                    @if (!$registerHasErrors && $errors->has('password'))
                        <p id="loginPasswordError" class="field-error">{{ $errors->first('password') }}</p>
                    @endif
                </div>

                <div class="form-row">
                    <label class="checkbox-wrapper">
                        <input type="checkbox" name="remember">
                        <span class="checkbox-label">Se souvenir de moi</span>
                    </label>
                    <a class="u-font-size-13px" href="{{ route('password.request') }}">Mot de passe oublié ?</a>
                </div>

                <button type="submit" class="submit-btn">Se connecter</button>
                <p class="auth-securite">
                    <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                    Connexion sécurisée · ne partagez jamais votre mot de passe
                </p>
            </form>

            <!-- Register Form -->
            <form class="auth-form creation-ui {{ $registerHasErrors ? 'active' : '' }}" id="registerForm" method="POST" action="{{ route('register') }}" enctype="multipart/form-data">
                @csrf
                <p class="auth-required-hint">Tous les champs sont obligatoires. Votre demande sera examinée par la DSHN avant l'activation du compte.</p>
                <div id="registerResume" class="auth-feedback auth-feedback-error" role="alert" tabindex="-1" hidden></div>
                <fieldset class="creation-auth-section"><legend><span aria-hidden="true">01</span> Votre fédération</legend>
                <div class="form-group">
                    <label for="registerFederation" class="form-label">Dénomination de la fédération</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                        <input type="text" id="registerFederation" name="federation_name" class="form-input" placeholder="Ex. Fédération Burkinabè de Football" value="{{ old('federation_name') }}" autocomplete="organization" maxlength="255" data-signes-acceptes="{{ \App\Models\User::SIGNES_ACCEPTES }}" @if ($errors->has('federation_name')) aria-invalid="true" aria-describedby="registerFederationError" @endif required>
                    </div>
                    @error('federation_name')
                        <p id="registerFederationError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="registerArrete" class="form-label">Numéro de l'arrêté de validation du MSJE</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <input type="text" id="registerArrete" name="arrete_numero" class="form-input" placeholder="Ex. 2024-0123/MSJE/SG" value="{{ old('arrete_numero') }}" maxlength="255" spellcheck="false" data-signes-acceptes="{{ \App\Models\User::SIGNES_ACCEPTES }}" @if ($errors->has('arrete_numero')) aria-invalid="true" aria-describedby="registerArreteError" @endif required>
                    </div>
                    @error('arrete_numero')
                        <p id="registerArreteError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="registerArreteDate" class="form-label">Date de l'arrêté de validation</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <input type="date" id="registerArreteDate" name="arrete_date" class="form-input" value="{{ old('arrete_date') }}" max="{{ now()->toDateString() }}" @if ($errors->has('arrete_date')) aria-invalid="true" aria-describedby="registerArreteDateError" @endif required>
                    </div>
                    @error('arrete_date')
                        <p id="registerArreteDateError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="registerArreteFichier" class="form-label">Arrêté de validation du MSJE (PDF)</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48"/>
                        </svg>
                        <input type="file" id="registerArreteFichier" name="arrete_fichier" class="form-input form-input-fichier" accept=".pdf,application/pdf" data-max-mo="5" aria-describedby="registerArreteFichierHint{{ $errors->has('arrete_fichier') ? ' registerArreteFichierError' : '' }}" @if ($errors->has('arrete_fichier')) aria-invalid="true" @endif required>
                    </div>
                    <p id="registerArreteFichierHint" class="form-field-hint">L’arrêté signé, scanné en PDF (5 Mo maximum). La DSHN le vérifie avant d’activer votre compte.@if ($registerHasErrors && $errors->any() && ! $errors->has('arrete_fichier')) Sélectionnez-le de nouveau : il n’est pas conservé après une erreur.@endif</p>
                    @error('arrete_fichier')
                        <p id="registerArreteFichierError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                </fieldset>
                <fieldset class="creation-auth-section"><legend><span aria-hidden="true">02</span> Vos accès au compte</legend>
                <div class="form-group">
                    <label for="registerEmail" class="form-label">Adresse e-mail</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                            <polyline points="22,6 12,13 2,6"/>
                        </svg>
                        <input type="email" id="registerEmail" name="email" class="form-input" placeholder="votre@email.com" value="{{ old('email') }}" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" @if ($errors->has('email')) aria-invalid="true" aria-describedby="registerEmailError" @endif required>
                    </div>
                    @error('email')
                        <p id="registerEmailError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="registerPassword" class="form-label">Mot de passe</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                            <path d="M7 11V7a5 5 0 0110 0v4"/>
                        </svg>
                        <input type="password" name="password" class="form-input" id="registerPassword" placeholder="8 caractères minimum : lettres, chiffres et caractère spécial" autocomplete="new-password" @if ($errors->has('password')) aria-invalid="true" aria-describedby="registerPasswordError" @endif required>
                        <button type="button" class="password-toggle" data-target="registerPassword" aria-controls="registerPassword" aria-label="Afficher le mot de passe" aria-pressed="false">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                    <ul class="mdp-regles" id="registerPasswordRegles" aria-label="Le mot de passe doit contenir">
                        <li data-regle="longueur">8 caractères minimum</li>
                        <li data-regle="lettre">une lettre</li>
                        <li data-regle="chiffre">un chiffre</li>
                        <li data-regle="special">un caractère spécial (! @ # - …)</li>
                    </ul>
                    @error('password')
                        <p id="registerPasswordError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="registerPasswordConfirmation" class="form-label">Confirmer le mot de passe</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                            <path d="M7 11V7a5 5 0 0110 0v4"/>
                        </svg>
                        <input type="password" id="registerPasswordConfirmation" name="password_confirmation" class="form-input" placeholder="Confirmer le mot de passe" autocomplete="new-password" @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="registerPasswordConfirmationError" @endif required>
                    </div>
                    @error('password_confirmation')
                        <p id="registerPasswordConfirmationError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                </fieldset>
                <button type="submit" class="submit-btn">Créer le compte fédération</button>
            </form>
        </div>

        <p class="copyright">
            &copy; {{ date('Y') }} Ministère des Sports, de la Jeunesse et de l'Emploi · Direction du Sport de Haut Niveau
        </p>
    </div>

    <script src="{{ asset_versionne('js/templatemo-crypto-script.js') }}"></script>
    <script src="{{ asset_versionne('js/auth-fonds.js') }}"></script>
    <script src="{{ asset_versionne('js/verification-formulaires.js') }}"></script>
    <script src="{{ asset_versionne('js/creation-compte.js') }}"></script>
</body>
</html>
