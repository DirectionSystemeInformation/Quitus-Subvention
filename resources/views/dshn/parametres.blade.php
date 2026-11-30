@extends('layouts.dashboard', ['active' => 'parametres'])
@section('title', 'Délais et paramètres')
@section('content')
    <x-page-heading title="Délais et paramètres" eyebrow="Référentiel"
        description="Règles appliquées à toutes les fédérations. Toute modification est enregistrée dans l’historique." />

    <section class="card" style="max-width: 760px;">
        <h2 class="card-title">Délai de soumission des pièces justificatives</h2>
        <p class="platform-page-description" style="margin: 6px 0 18px;">
            Après avoir déclaré une activité réalisée, la fédération dispose de ce délai pour y joindre ses pièces justificatives
            et la soumettre à la DGF. Passé ce délai, l’activité ne peut plus être complétée ni soumise. Un rejet par la DGF ouvre
            un nouveau délai pour corriger. Le changement s’applique immédiatement à toutes les activités non encore justifiées.
        </p>
        <form method="POST" action="{{ role_route('parametres.update') }}" class="btn-group" style="align-items: flex-end;">
            @csrf
            @method('PUT')
            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="delaiMois">Délai (en mois, à partir de la déclaration)</label>
                <input type="number" id="delaiMois" name="delai_justification_mois" class="form-input" style="max-width: 160px;"
                    min="1" max="{{ $max }}" step="1" required value="{{ old('delai_justification_mois', $mois) }}"
                    @error('delai_justification_mois') aria-invalid="true" aria-describedby="delaiMoisErreur" @enderror>
                @error('delai_justification_mois')<p id="delaiMoisErreur" class="field-error">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn primary">Enregistrer</button>
        </form>
        <p class="form-hint" style="margin-top: 16px;">
            Avec le réglage actuel : <strong>{{ $depasses }}</strong> activité(s) au délai dépassé,
            <strong>{{ $proches }}</strong> arrivant à échéance dans les {{ \App\Support\DelaiJustification::ALERTE_JOURS }} jours.
        </p>
    </section>
@endsection
