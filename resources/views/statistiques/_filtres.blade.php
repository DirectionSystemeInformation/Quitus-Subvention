{{-- Filtres d'une page de statistiques et boutons d'export (les filtres choisis s'appliquent aussi à l'export).
     Paramètres : $route (URL de la page), $export (URL d'export), $annees, $annee ; facultatifs : $filtres, $federationsListe. --}}
@php
    $filtres = $filtres ?? null;
    $requete = array_filter(['annee' => $annee, 'federation' => $filtres['federation'] ?? null, 'categorie' => $filtres['categorie'] ?? null]);
@endphp
<div class="stats-outils">
    <form method="GET" action="{{ $route }}" class="stats-annee stats-filtres">
        <label for="statsAnnee">Exercice</label>
        <select id="statsAnnee" name="annee" class="form-select" data-envoi-auto>
            @foreach ($annees as $choix)<option value="{{ $choix }}" @selected((int) $choix === (int) $annee)>{{ $choix }}</option>@endforeach
        </select>
        @if ($filtres !== null)
            <label for="statsCategorie" class="sr-only">Catégorie</label>
            <select id="statsCategorie" name="categorie" class="form-select" data-envoi-auto>
                <option value="">Toutes catégories</option>
                @foreach (\App\Support\Statistiques::CATEGORIES as $cle => $libelle)<option value="{{ $cle }}" @selected($filtres['categorie'] === $cle)>{{ $libelle }}</option>@endforeach
            </select>
            @isset($federationsListe)
                <label for="statsFederation" class="sr-only">Fédération</label>
                <select id="statsFederation" name="federation" class="form-select stats-federation" data-envoi-auto>
                    <option value="">Toutes les fédérations</option>
                    @foreach ($federationsListe as $id => $nom)<option value="{{ $id }}" @selected($filtres['federation'] === $id)>{{ $nom }}</option>@endforeach
                </select>
            @endisset
            @if ($filtres['federation'] || $filtres['categorie'])<a href="{{ $route }}?{{ http_build_query(array_filter(['annee' => $annee, 'vue' => $vue ?? null])) }}" class="btn">Retirer les filtres</a>@endif
        @endif
        @isset($vue)<input type="hidden" name="vue" value="{{ $vue }}">@endisset
        <noscript><button type="submit" class="btn">Afficher</button></noscript>
    </form>
    @isset($vue)
        @include('statistiques._vues', ['base' => $route, 'requete' => $requete])
    @endisset
    {{-- Export : l'onglet affiché, ou tous les onglets sur les pages qui ont des onglets d'analyse. --}}
    @php $choixPortee = isset($vues) && array_intersect(array_keys($vues), \App\Support\Statistiques::ONGLETS_ANALYSE) !== []; @endphp
    <form method="GET" action="{{ $export }}" class="stats-export" aria-label="Exporter ces statistiques">
        @foreach ($requete + (isset($vue) ? ['vue' => $vue] : []) as $cle => $valeur)<input type="hidden" name="{{ $cle }}" value="{{ $valeur }}">@endforeach
        @if ($choixPortee)
            <label class="sr-only" for="statsPortee">Contenu de l’export</label>
            <select id="statsPortee" name="portee" class="form-select stats-portee">
                <option value="onglet">Cet onglet</option>
                <option value="tout">Tous les onglets</option>
            </select>
        @endif
        <button type="submit" name="format" value="xlsx" class="btn"><x-ui-icon name="download" /> Excel</button>
        <button type="submit" name="format" value="pdf" class="btn"><x-ui-icon name="file" /> PDF</button>
    </form>
</div>
