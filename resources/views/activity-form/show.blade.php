@extends('layouts.dashboard', ['active' => $report->type === 'rapport_activite' ? 'reports' : 'programmes'])
@section('title', $title)
@push('styles')<link rel="stylesheet" href="{{ asset_versionne('css/templatemo-crypto-pages.css') }}">@endpush
@push('scripts')<script src="{{ asset_versionne('js/corrections-document.js') }}"></script>@endpush
@section('content')
    <nav class="breadcrumb" aria-label="Fil d’Ariane">
        @php $rubrique = \App\Http\Controllers\Dshn\ReportController::SECTIONS[\App\Http\Controllers\Dshn\ReportController::sectionDuType($report->type)]; @endphp
        @if (auth()->user()->isDgf())
            <a href="{{ route('dgf.federations.show', $report->user_id) }}">← {{ $report->user->federation_name }}</a>
        @else
            <a href="{{ auth()->user()->isDshn() ? role_route($rubrique['route']) : route('documents.index', ['type' => $type, 'annee' => $report->year]) }}">← {{ $rubrique['titre'] }}</a>
        @endif
        <span class="breadcrumb-separator">/</span><span>Document #{{ $report->id }}</span>
    </nav>
    <x-page-heading :title="$title.' '.$report->year" :eyebrow="'Dossier de subvention · Campagne '.$campaignYear" :description="$report->user->federation_name">
        <x-status-badge :status="$report->status" />
    </x-page-heading>
    <nav class="record-section-nav" aria-label="Dans ce document"><a href="#recordContent">Contenu du document</a>@if ($bilan)<a href="#recordBilan">Prévu / réalisé</a>@endif<a href="#recordRelated">Documents du dossier</a><a href="#recordDecision">{{ auth()->user()->isDshn() ? 'Décision et suivi' : 'Statut et suivi' }}</a></nav>
    @php
        // Corrections ciblées : lignes signalées au dernier renvoi (programmes) ; signalement par la DSHN à l'examen.
        $corrections = $report->corrigeableParLigne() ? $report->lignesACorriger() : collect();
        $montrerCorrections = in_array($report->status, ['rejete', 'soumis', 'brouillon'], true) && $corrections->isNotEmpty();
        $signalement = auth()->user()->isDshn() && $report->status === 'soumis' && $report->corrigeableParLigne();
        $fcfaLigne = fn ($montant) => $montant !== null ? number_format((float) $montant, 0, ',', ' ').' FCFA' : null;
    @endphp
    @if (($report->status === 'rejete' && $report->rejection_reason) || ($report->status === 'soumis' && $report->corrections))
        <section @class(['record-rejection', 'is-verification' => $report->status === 'soumis'])>
            <h2>{{ $report->status === 'soumis' ? 'Corrections demandées au précédent examen' : 'Motif du renvoi' }}@if (! empty($report->corrections['demandees_le'])) <small>· {{ \Illuminate\Support\Carbon::parse($report->corrections['demandees_le'])->format('d/m/Y') }}</small>@endif</h2>
            <p>{{ $report->status === 'soumis' ? $report->motifCorrections() : $report->rejection_reason }}</p>
            @if ($corrections->isNotEmpty())
                <h3>{{ $corrections->count() }} ligne{{ $corrections->count() > 1 ? 's' : '' }} {{ $report->status === 'soumis' ? 'signalée'.($corrections->count() > 1 ? 's' : '').' : vérifiez leur correction' : 'à corriger' }}</h3>
                <ol class="record-corrections">
                    @foreach ($corrections as $c)
                        <li><a href="#{{ \App\Models\Report::ancreLigne($c['cle']) }}">{{ $c['sous_axe'] }} n° {{ $c['numero'] }} · {{ $c['designation'] ?: 'Sans désignation' }}@if ($fcfaLigne($c['montant'])) · {{ $fcfaLigne($c['montant']) }}@endif</a><span class="record-corrections-texte">{{ $c['commentaire'] }}</span></li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif
    <div class="platform-record-grid">
        <div class="platform-record-content">
            <dl class="record-summary"><div><dt>{{ $type === 'rapport_activite' ? 'Activités validées' : 'Lignes budgétaires' }}</dt><dd>{{ $linesCount }}</dd></div><div><dt>Axes renseignés</dt><dd>{{ $axesCount }}</dd></div><div><dt>Montant total</dt><dd>{{ number_format((float) $totalMontant, 0, ',', ' ') }} <small>FCFA</small></dd></div></dl>
            <section id="recordContent" aria-label="Contenu du document">
                @if ($programmeLabel)<p class="platform-eyebrow">{{ $programmeLabel }}</p>@endif
                @if ($axeGroups->isEmpty())
                    <div class="platform-panel"><x-empty-state icon="list" title="Aucune ligne renseignée." description="Les activités et leurs montants apparaîtront ici après leur enregistrement." /></div>
                @else
                    @foreach ($axeGroups as $axeGroup)
                        <article class="platform-panel" style="margin-bottom: 22px;">
                            <h2 class="axe-heading">Axe {{ $axeGroup['number'] ?? $axeGroup['axe'] }}@if ($axeGroup['label_parts']['description']) : {{ $axeGroup['label_parts']['description'] }}@endif</h2>
                            @foreach ($axeGroup['sous_axes'] as $sousAxe)
                                <h3 class="sousaxe-heading">{{ $sousAxe['sous_axe_code'] }} : {{ $sousAxe['sous_axe_label'] }}</h3>
                                <div class="table-responsive" tabindex="0" role="region" aria-label="Tableau : défilement horizontal disponible"><table class="pb-table"><thead><tr><th scope="col">Activité</th><th scope="col">Montant (FCFA)</th><th scope="col">Partenaires (FCFA)</th><th scope="col">Période</th><th scope="col">Observations</th>@if ($signalement)<th scope="col" class="ligne-signaler">À corriger</th>@endif</tr></thead><tbody>
                                    @foreach ($sousAxe['lines'] as $line)
                                        @php
                                            $cle = \App\Models\Report::cleLigne($line);
                                            $correction = $montrerCorrections ? $corrections->get($cle) : null;
                                            $signalee = (bool) old('corrections.'.$line->id.'.signalee');
                                        @endphp
                                        <tr @class(['is-a-corriger' => $correction, 'is-signalee' => $signalee]) id="{{ \App\Models\Report::ancreLigne($cle) }}" @if ($signalement) data-correction-ligne @endif>
                                            <td>{{ $line->designation ?: 'Non renseignée' }}@if ($correction)<span class="ligne-correction"><strong>{{ $report->status === 'soumis' ? 'Correction demandée' : 'À corriger' }} :</strong> {{ $correction['commentaire'] }}</span>@endif</td>
                                            <td>{{ $line->montant !== null ? number_format((float) $line->montant, 0, ',', ' ') : '-' }}</td><td>{{ is_numeric($line->contribution_partenaires) ? number_format((float) $line->contribution_partenaires, 0, ',', ' ') : ($line->contribution_partenaires ?: '-') }}</td><td>{{ $line->periode() ?? '-' }}</td><td>{{ $line->observations ?: '-' }}</td>
                                            @if ($signalement)
                                                <td class="ligne-signaler"><label class="ligne-signaler-case"><input type="checkbox" form="rejetForm" name="corrections[{{ $line->id }}][signalee]" value="1" data-correction-case aria-controls="correction-{{ $line->id }}" @checked($signalee)> <span>Signaler</span></label></td>
                                            @endif
                                        </tr>
                                        @if ($signalement)
                                            <tr class="ligne-correction-saisie" id="correction-{{ $line->id }}" data-correction-saisie @unless ($signalee) hidden @endunless>
                                                <td colspan="6">
                                                    <label for="correction-texte-{{ $line->id }}">Correction attendue pour « {{ $line->designation ?: 'ligne '.$line->numero_ligne }} »</label>
                                                    <textarea id="correction-texte-{{ $line->id }}" form="rejetForm" name="corrections[{{ $line->id }}][commentaire]" rows="2" maxlength="300" placeholder="Ex. : montant à justifier, période à préciser, activité à rattacher à un autre sous-axe…">{{ old('corrections.'.$line->id.'.commentaire') }}</textarea>
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody></table></div>
                            @endforeach
                        </article>
                    @endforeach
                    <div class="report-totals"><div class="report-totals-row"><span>Montant total</span><strong>{{ number_format((float) $totalMontant, 0, ',', ' ') }} FCFA</strong></div><div class="report-totals-row"><span>Contribution des partenaires</span><strong>{{ number_format((float) $totalContribution, 0, ',', ' ') }} FCFA</strong></div></div>
                @endif
            </section>
            @if ($bilan)
                <section class="platform-panel" id="recordBilan" style="margin-top: 24px;" aria-labelledby="recordBilanTitre">
                    <h2 id="recordBilanTitre">Prévu / réalisé {{ $report->year }}</h2>
                    @include('bilan.prevu-realise', ['bilan' => $bilan, 'compact' => false])
                </section>
            @endif
            <section class="platform-panel" id="recordRelated" style="margin-top: 24px;">
                <h2>Les autres documents du dossier</h2>
                @forelse ($relatedReports as $related)
                    <a class="record-related" href="{{ route('activity-form.show', $related) }}"><span>{{ $related->typeLabel() }} · {{ $related->year }}</span><x-status-badge :status="$related->status" /></a>
                @empty
                    <x-empty-state icon="file" title="Aucun autre document accessible pour cette campagne." :compact="true" />
                @endforelse
            </section>
        </div>
        <aside class="platform-record-aside" aria-label="Décision et suivi du document">
            <section class="platform-panel record-decision" id="recordDecision">
                <p class="platform-eyebrow">Document #{{ $report->id }}</p><h2>{{ auth()->user()->isDshn() ? 'Décision sur le document' : 'Suivi du document' }}</h2><x-status-badge :status="$report->status" />
                @if ($report->status === 'valide')
                    <p>Le document a été validé par la DSHN. Sa version PDF est disponible.</p>
                    <a href="{{ route('activity-form.pdf', $report) }}" class="btn info"><x-ui-icon name="download" /> Télécharger le PDF</a>
                @elseif (auth()->user()->isDshn())
                    <p>Examinez les activités, les montants et les observations avant de prendre votre décision.</p>
                    <form method="POST" action="{{ role_route('reports.validate', $report) }}" data-confirm="Valider ce document pour la campagne {{ $campaignYear }} ? La fédération pourra télécharger sa version validée.">@csrf<button type="submit" class="btn primary">Valider le document</button></form>
                    @if ($report->status === 'soumis')
                        <form method="POST" action="{{ role_route('reports.reject', $report) }}" id="rejetForm" class="record-rejet" data-rejet data-confirm="Renvoyer ce document à la fédération pour correction ?">
                            @csrf
                            <h3>Renvoyer pour correction</h3>
                            @if ($signalement)
                                <p>Cochez « Signaler » sur les lignes à reprendre et précisez pour chacune la correction attendue.</p>
                                <p class="record-rejet-compte" data-rejet-compte role="status">Aucune ligne signalée</p>
                            @endif
                            <label for="rejetMotif">{{ $signalement ? 'Motif général (facultatif si des lignes sont signalées)' : 'Motif du renvoi' }}</label>
                            <textarea id="rejetMotif" name="rejection_reason" rows="3" maxlength="500" @unless ($signalement) required @endunless>{{ old('rejection_reason') }}</textarea>
                            <button type="submit" class="btn danger">Renvoyer à la fédération</button>
                        </form>
                    @endif
                @else
                    <p>{{ $report->status === 'brouillon' ? 'Ce brouillon reste dans votre espace tant que vous ne le transmettez pas.' : ($report->status === 'rejete' ? 'Consultez le motif, corrigez votre document puis transmettez-le à nouveau.' : 'Votre document est transmis. La DSHN doit maintenant l’examiner.') }}</p>
                    @if ($type === 'rapport_activite')
                        <a href="{{ route('activities.index', ['annee' => $report->year]) }}" class="btn primary">Gérer les activités du rapport</a>
                    @else
                        <a href="{{ route(str_replace('_', '-', $type).'.create', ['annee' => $report->year]) }}" class="btn primary">{{ $report->status === 'brouillon' ? 'Reprendre le brouillon' : 'Modifier le programme' }}</a>
                    @endif
                @endif
                @if (auth()->user()->isDshn() && $report->file_path)<a class="btn" href="{{ role_route('reports.download', $report) }}">Pièce originale jointe</a>@endif
            </section>
            <x-record-history :record="$report" />
            <x-historique-dossier :sujet="$report" />
        </aside>
    </div>
@endsection
