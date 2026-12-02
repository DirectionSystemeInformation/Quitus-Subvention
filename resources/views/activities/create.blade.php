@extends('layouts.dashboard', ['active' => 'activities'])
@section('title', $activity->exists ? "Modifier l'activité" : 'Justifier une activité')
@push('styles')
    <link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">
@endpush
@php
    /** @var \App\Models\BudgetLine $ligne activité du programme réaménagé justifiée */
    $canSubmit = ! $activity->exists || in_array($activity->status, ['brouillon', 'rejete'], true);
    $primaryLabel = (! $activity->exists || $activity->status === 'brouillon') ? 'Enregistrer le brouillon' : 'Enregistrer les modifications';
    $fcfa = fn ($montant) => number_format((float) $montant, 0, ',', ' ').' FCFA';
    /** @var \App\Support\ProgrammeAJustifier $programme */
    $etat = $programme->etat($ligne);
    $axeParts = (new \App\Models\FederationActivity(['axe_label' => $ligne->axe_label]))->axeLabelParts();
@endphp
@section('content')
<div class="creation-ui">
    <nav class="breadcrumb" aria-label="Fil d’Ariane"><a href="{{ route('activities.index') }}">Activités réalisées</a><span aria-hidden="true"> / </span><span aria-current="page">{{ $activity->exists ? 'Modifier' : 'Justifier une activité' }}</span></nav>
    <x-creation-heading :title="$activity->exists ? 'Modifier la justification' : 'Justifier une activité du programme'" description="Indiquez comment l’activité prévue s’est réalisée et joignez les pièces : la DGF les vérifie avant de verser l’activité à votre rapport." eyebrow="Programme réaménagé {{ $year }}">
        <span class="creation-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>Exercice {{ $year }}</span>
    </x-creation-heading>
    <div class="creation-layout">
        <form method="POST" action="{{ $activity->exists ? route('activities.update', $activity) : route('activities.store') }}" enctype="multipart/form-data" class="creation-main js-validate" id="activityForm" novalidate>
            @csrf
            @if ($activity->exists) @method('PUT') @endif
            @unless ($activity->exists)<input type="hidden" name="programme_line_id" value="{{ $ligne->id }}">@endunless
            <p class="creation-required">Les champs marqués d’un <span>*</span> sont obligatoires pour transmettre l’activité.</p>
            @if ($etat['rouvert'])
                <div class="notice notice-warning creation-reouverture" role="status">
                    <strong>Dépôt rouvert par la DSHN{{ $programme->reouverture->expires_on ? ' jusqu’au '.$programme->reouverture->expires_on->format('d/m/Y') : '' }}.</strong>
                    Le délai de dépôt a expiré le {{ $etat['delai']?->format('d/m/Y') }} : la DGF verra que la justification a été transmise après le délai.
                </div>
            @endif

            <x-form-section step="01" title="L’activité prévue au programme" description="Reprise de votre programme réaménagé validé et du quitus : elle ne se modifie pas ici.">
                <dl class="programme-prevu">
                    <div class="programme-prevu-titre"><dt>Activité</dt><dd>{{ $ligne->designation ?: $ligne->sous_axe_label }}</dd></div>
                    <div><dt>Axe</dt><dd>{{ $axeParts['description'] ?? $axeParts['prefix'] ?? $ligne->axe }}</dd></div>
                    <div><dt>Sous-axe</dt><dd>{{ $ligne->sous_axe_code }} · {{ $ligne->sous_axe_label }}</dd></div>
                    <div><dt>Montant prévu</dt><dd class="is-amount">{{ $ligne->montant !== null ? $fcfa($ligne->montant) : 'Non renseigné' }}</dd></div>
                    <div><dt>Période prévue</dt><dd>{{ $ligne->periode() ?? 'Non renseignée' }}</dd></div>
                    <div>
                        <dt>Délai de dépôt des pièces</dt>
                        <dd @class(['is-late' => $etat['retard'], 'is-soon' => $etat['proche']])>
                            {{ \App\Support\Delais::libelle($programme->jours()) }}
                            @if ($etat['delai'])<br>soit au plus tard le {{ $etat['delai']->format('d/m/Y') }}@endif
                            @if ($etat['retard']) <span class="programme-prevu-flag">Dépassé</span>@elseif ($etat['proche']) <span class="programme-prevu-flag">Proche</span>@endif
                        </dd>
                    </div>
                </dl>
            </x-form-section>

            <x-form-section step="02" title="La réalisation" description="Le montant réellement dépensé peut différer du montant prévu : la DGF verra l’écart.">
                <div class="creation-grid">
                    <div class="form-group">
                        <label class="form-label" for="activityAmount">Montant réellement dépensé <span class="required-mark">*</span></label>
                        <div class="input-money"><input id="activityAmount" type="text" inputmode="numeric" name="montant" class="form-input js-money-input" placeholder="0" value="{{ old('montant', $activity->montant) }}" aria-describedby="amountHint"><span class="input-money-suffix" aria-hidden="true">FCFA</span></div>
                        <p class="creation-hint" id="amountHint">Prévu au programme : {{ $ligne->montant !== null ? $fcfa($ligne->montant) : 'non renseigné' }}.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="activityContribution">Contribution des partenaires <span class="optional">Facultatif</span></label>
                        <div class="input-money"><input id="activityContribution" type="text" inputmode="numeric" name="contribution_partenaires" class="form-input js-money-input" placeholder="0" value="{{ old('contribution_partenaires', $activity->contribution_partenaires) }}" aria-describedby="contributionHint"><span class="input-money-suffix" aria-hidden="true">FCFA</span></div>
                        <p class="creation-hint" id="contributionHint">Part incluse dans le montant dépensé, en FCFA.</p>
                    </div>
                    <div class="form-group"><label class="form-label" for="activityStart">Début de réalisation <span class="required-mark">*</span></label><input id="activityStart" type="date" name="date_debut" class="form-input" value="{{ old('date_debut', optional($activity->date_debut)->format('Y-m-d')) }}" @if ($ligne->date) data-prevu="{{ $ligne->date->format('Y-m-d') }}" @endif></div>
                    <div class="form-group">
                        <label class="form-label" for="activityEnd">Fin de réalisation <span class="required-mark">*</span></label>
                        <input id="activityEnd" type="date" name="date_fin" class="form-input" max="{{ today()->format('Y-m-d') }}" value="{{ old('date_fin', optional($activity->date_fin)->format('Y-m-d')) }}" aria-describedby="endHint" data-jours="{{ $programme->jours() }}">
                        <p class="creation-hint" id="endHint" data-limite-hint>Les pièces sont à déposer {{ \App\Support\Delais::libelle($programme->jours()) }}.</p>
                    </div>
                    <div class="form-group full-width"><label class="form-label" for="observationsInput">Observations <span class="optional">Facultatif</span></label><textarea id="observationsInput" name="observations" class="form-textarea" rows="3" maxlength="255" placeholder="Un résultat marquant, un écart avec le prévu à expliquer, une difficulté rencontrée…">{{ old('observations', $activity->observations) }}</textarea></div>
                </div>
            </x-form-section>

            <x-form-section step="03" title="Pièces justificatives" description="Au moins une pièce est nécessaire pour la validation par la DGF.">
                <label for="piecesInput" class="dropzone">
                    <svg class="dropzone-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 3v12M7 8l5-5 5 5"/></svg>
                    <span class="dropzone-text"><strong>Ajouter des justificatifs</strong></span>
                    <span class="dropzone-hint" id="piecesHint">Parcourir ou glisser vos fichiers · PDF, JPG, PNG · 5 Mo par fichier · photos allégées automatiquement</span>
                    <input type="file" name="pieces[]" id="piecesInput" class="js-file-input" data-preview-target="piecesPreview" multiple accept=".pdf,.jpg,.jpeg,.png" aria-label="Ajouter des justificatifs" aria-describedby="piecesHint">
                </label>
                <div class="file-preview-list" id="piecesPreview" aria-live="polite"></div>
                @if ($activity->exists && $activity->documents->isNotEmpty())
                    <div class="creation-inset"><h3>Pièces déjà jointes</h3><div class="documents-grid">
                        @foreach ($activity->documents as $document)<x-document-card :document="$document" :view-url="route('activities.documents.view', [$activity, $document])" :download-url="route('activities.documents.download', [$activity, $document])" />@endforeach
                    </div></div>
                @endif
            </x-form-section>
            <div class="creation-actions is-sticky">
                <p>{{ $canSubmit ? 'Enregistrez pour reprendre plus tard, ou transmettez la justification à la DGF.' : 'Votre justification reste modifiable jusqu’à sa validation par la DGF.' }}</p>
                <div class="btn-group"><button type="submit" name="intent" value="draft" class="btn">{{ $primaryLabel }}</button>@if ($canSubmit)<button type="submit" name="intent" value="submit" class="btn primary">Transmettre à la DGF</button>@endif</div>
            </div>
        </form>
        <aside class="creation-guide" aria-label="Aide à la justification">
            <h2>Justifier en 3 temps</h2>
            <p>Chaque activité de votre programme réaménagé se justifie une seule fois, une fois terminée : les pièces sont à déposer {{ \App\Support\Delais::libelle($programme->jours()) }}.</p>
            <ol><li>Vérifier l’activité prévue</li><li>Décrire sa réalisation</li><li>Joindre les justificatifs</li></ol>
            <hr><p>Une fois validée par la DGF, l’activité alimente automatiquement votre rapport d’activité {{ $year }}.</p>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    <script @nonce>
        // Date limite de dépôt : fin de réalisation + délai du quitus, affichée pendant la saisie.
        (function () {
            const fin = document.getElementById('activityEnd');
            const aide = document.querySelector('[data-limite-hint]');
            if (!fin || !aide) return;
            const jours = parseInt(fin.dataset.jours, 10);
            const initial = aide.textContent;
            const maj = () => {
                if (!fin.value) { aide.textContent = initial; aide.classList.remove('is-late'); return; }
                const limite = new Date(fin.value + 'T00:00:00');
                limite.setDate(limite.getDate() + jours);
                const aujourdHui = new Date(); aujourdHui.setHours(0, 0, 0, 0);
                aide.textContent = 'Pièces à déposer au plus tard le ' + limite.toLocaleDateString('fr-FR')
                    + (limite < aujourdHui ? ' : délai dépassé, seule la DSHN peut rouvrir le dépôt.' : '.');
                aide.classList.toggle('is-late', limite < aujourdHui);
            };
            fin.addEventListener('input', maj);
            fin.addEventListener('change', maj);
            maj();
        })();
    </script>
@endpush
