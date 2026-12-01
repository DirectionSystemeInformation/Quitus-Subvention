{{-- Sélecteur d'exercice : $route (URL de la page), $annees, $annee. --}}
<form method="GET" action="{{ $route }}" class="stats-annee">
    <label for="statsAnnee">Exercice</label>
    <select id="statsAnnee" name="annee" class="form-select" data-envoi-auto>
        @foreach ($annees as $choix)<option value="{{ $choix }}" @selected((int) $choix === (int) $annee)>{{ $choix }}</option>@endforeach
    </select>
    <noscript><button type="submit" class="btn">Afficher</button></noscript>
</form>
