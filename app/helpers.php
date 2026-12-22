<?php

if (! function_exists('home_route_name')) {
    /**
     * The dashboard route name for the given user's role. Used both for the
     * root "/" redirect and to send an already-authenticated user somewhere
     * sane if they land on a guest-only route (e.g. /login) instead of the
     * framework's generic "dashboard" route, which only federations can see.
     */
    function home_route_name(\App\Models\User $user): string
    {
        return match (true) {
            $user->isAdmin() => 'admin.dashboard',
            $user->isDshn() => 'dshn.dashboard',
            $user->isDg(), $user->isComiteArbitrage(), $user->isMinistre() => 'campagnes.index',
            $user->isDgf() => 'dgf.activities.index',
            $user->isComptesTalents() => 'suivi.dashboard',
            default => 'dashboard',
        };
    }
}

if (! function_exists('portail_accueil')) {
    /**
     * Where to land after login: the portal chooser when the account can use both
     * Quitus and the talent-tracking portal, otherwise straight into the only one it can use.
     */
    function portail_accueil(\App\Models\User $user): string
    {
        return match (true) {
            $user->aAccesQuitus() && $user->aAccesTalents() => 'portails',
            $user->aAccesTalents() => 'suivi.dashboard',
            default => home_route_name($user),
        };
    }
}

if (! function_exists('role_route')) {
    /**
     * Resolve a back-office route name for the current user's role: 'admin.*' for
     * admins, 'dshn.*' otherwise. Lets shared DSHN/admin views build the correct
     * URL without knowing which role is currently logged in.
     */
    function role_route(string $suffix, mixed $parameters = [], bool $absolute = true): string
    {
        $prefix = auth()->user()?->isAdmin() ? 'admin' : 'dshn';

        return route("{$prefix}.{$suffix}", $parameters, $absolute);
    }
}

if (! function_exists('asset_versionne')) {
    /**
     * URL d'un fichier de public/ suivie d'une empreinte de son contenu (?v=…) : le navigateur
     * recharge la feuille de style ou le script dès qu'il change, sans Ctrl+F5.
     * Empreinte plutôt que date de modification : aucune date du serveur n'est divulguée.
     */
    function asset_versionne(string $chemin): string
    {
        static $empreintes = [];
        $fichier = public_path($chemin);
        if (! is_file($fichier)) {
            return asset($chemin);
        }
        $cle = $fichier.'|'.filemtime($fichier).'|'.filesize($fichier);
        $empreintes[$cle] ??= substr(hash_file('sha256', $fichier), 0, 12);

        return asset($chemin).'?v='.$empreintes[$cle];
    }
}

if (! function_exists('images_de_fond')) {
    /**
     * Photos de fond de l'accueil et de la page de connexion : toutes les images
     * déposées dans public/img/fond (JPG, PNG ou WebP), dans l'ordre alphabétique
     * des noms de fichiers. Elles défilent ; pour en ajouter une, il suffit de
     * la déposer dans ce dossier.
     *
     * @return array<int, string> adresses des images
     */
    function images_de_fond(): array
    {
        $fichiers = glob(public_path('img/fond/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}'), GLOB_BRACE) ?: [];
        sort($fichiers, SORT_NATURAL | SORT_FLAG_CASE);
        $images = array_map(fn ($fichier) => asset_versionne('img/fond/'.basename($fichier)), $fichiers);

        return $images ?: [asset('img/burkina-faso-foot.jpg')];
    }
}
