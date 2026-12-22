<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Corriger votre demande de compte · Quitus</title>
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
            <div class="form-header">
                <h1>Corriger votre demande de compte</h1>
                <p>{{ $federation->federation_name }} · {{ $federation->email }}</p>
            </div>

            <div class="auth-feedback auth-feedback-error demande-motif" role="status">
                <strong>La DSHN a rejeté votre demande.</strong>
                @if ($federation->rejection_reason)
                    <p>Motif : « {{ $federation->rejection_reason }} »</p>
                @endif
                <p>Corrigez les informations concernées, puis renvoyez votre demande : la DSHN la réexaminera.</p>
            </div>

            <form class="auth-form active" method="POST" action="{{ route('demande-compte.update') }}" enctype="multipart/form-data">
                {{-- Rappel repris et recompté par verification-formulaires.js ; le détail est sous chaque champ. --}}
                @error('trop_de_tentatives')
                    <div class="auth-feedback auth-feedback-error" role="alert">{{ $message }}</div>
                @enderror
                @if ($errors->hasAny(['federation_name', 'arrete_numero', 'arrete_date', 'arrete_fichier']))
                    @php($nbChampsACorriger = count(\Illuminate\Support\Arr::except($errors->getMessages(), ['trop_de_tentatives'])))
                    <div class="auth-feedback auth-feedback-error" role="alert" data-verif-resume>{{ $nbChampsACorriger === 1 ? 'Un champ est à corriger' : $nbChampsACorriger.' champs sont à corriger' }} : l’indication se trouve sous le champ concerné.</div>
                @endif
                @csrf
                @method('PUT')

                <div class="form-group">
                    <label for="demandeFederation" class="form-label">Dénomination de la fédération</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                        <input type="text" id="demandeFederation" name="federation_name" class="form-input" value="{{ old('federation_name', $federation->federation_name) }}" maxlength="255" data-signes-acceptes="{{ \App\Models\User::SIGNES_ACCEPTES }}" @if ($errors->has('federation_name')) aria-invalid="true" aria-describedby="demandeFederationError" @endif required>
                    </div>
                    @error('federation_name')
                        <p id="demandeFederationError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="demandeArrete" class="form-label">Numéro de l'arrêté de validation du MSJE</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <input type="text" id="demandeArrete" name="arrete_numero" class="form-input" value="{{ old('arrete_numero', $federation->arrete_numero) }}" maxlength="255" spellcheck="false" data-signes-acceptes="{{ \App\Models\User::SIGNES_ACCEPTES }}" @if ($errors->has('arrete_numero')) aria-invalid="true" aria-describedby="demandeArreteError" @endif required>
                    </div>
                    @error('arrete_numero')
                        <p id="demandeArreteError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="demandeArreteDate" class="form-label">Date de l'arrêté de validation</label>
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <input type="date" id="demandeArreteDate" name="arrete_date" class="form-input" value="{{ old('arrete_date', optional($federation->arrete_date)->format('Y-m-d')) }}" max="{{ now()->toDateString() }}" @if ($errors->has('arrete_date')) aria-invalid="true" aria-describedby="demandeArreteDateError" @endif required>
                    </div>
                    @error('arrete_date')
                        <p id="demandeArreteDateError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="demandeArreteFichier" class="form-label">{{ $federation->arrete_fichier ? 'Remplacer le PDF de l’arrêté (facultatif)' : 'Arrêté de validation du MSJE (PDF)' }}</label>
                    @if ($federation->arrete_fichier)
                        <p class="demande-pdf-actuel">PDF joint à votre demande : <a href="{{ route('demande-compte.arrete') }}" target="_blank" rel="noopener">le revoir</a></p>
                    @endif
                    <div class="form-input-wrapper">
                        <svg aria-hidden="true" class="input-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21.44 11.05l-9.19 9.19a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 015.66 5.66l-9.2 9.19a2 2 0 01-2.83-2.83l8.49-8.48"/>
                        </svg>
                        <input type="file" id="demandeArreteFichier" name="arrete_fichier" class="form-input form-input-fichier" accept=".pdf,application/pdf" data-max-mo="5" aria-describedby="demandeArreteFichierHint{{ $errors->has('arrete_fichier') ? ' demandeArreteFichierError' : '' }}" @if ($errors->has('arrete_fichier')) aria-invalid="true" @endif @unless ($federation->arrete_fichier) required @endunless>
                    </div>
                    <p id="demandeArreteFichierHint" class="form-field-hint">L’arrêté signé, scanné en PDF (5 Mo maximum).</p>
                    @error('arrete_fichier')
                        <p id="demandeArreteFichierError" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="submit-btn">Renvoyer ma demande à la DSHN</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="demande-deconnexion">
                @csrf
                <button type="submit" class="auth-lien-bouton">Se déconnecter</button>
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
