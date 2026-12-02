@php
    $actions = \App\Http\Controllers\Dshn\ActivityLogController::ACTIONS;
    $nombre = fn ($n) => number_format((int) $n, 0, ',', ' ');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport d’audit du {{ $r['du']->format('d/m/Y') }} au {{ $r['au']->format('d/m/Y') }}</title>
    <style>
        @page { margin: 1.5cm 1.6cm 1.8cm; }
        body { font-family: Helvetica, Arial, sans-serif; color: #111; font-size: 9.5pt; line-height: 1.35; }
        table.entete { width: 100%; border-collapse: collapse; font-family: 'Times New Roman', Times, serif; }
        table.entete td { vertical-align: top; padding: 0; font-weight: bold; font-size: 10pt; }
        .ministere { width: 58%; text-align: center; }
        .sep { font-weight: normal; letter-spacing: 1px; line-height: 1; margin: 1px 0 2px; }
        .etat { text-align: center; }
        .devise { display: block; margin-top: 2px; font-size: 9pt; font-style: italic; font-weight: normal; }
        h1 { margin: 22px 0 4px; text-align: center; font-size: 15pt; text-transform: uppercase; letter-spacing: .5px; }
        .sous-titre { text-align: center; margin: 0 0 16px; font-size: 10.5pt; }
        h2 { margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1.5px solid #006233; color: #006233; font-size: 11pt; }
        table.donnees { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.donnees th, table.donnees td { border: 1px solid #b7c4bc; padding: 4px 6px; vertical-align: top; }
        table.donnees th { background: #eef4f0; text-align: left; font-size: 8.8pt; }
        table.donnees td.n { text-align: right; white-space: nowrap; width: 18%; }
        table.chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 4px; }
        table.chiffres td { width: 25%; border: 1px solid #b7c4bc; padding: 7px 8px; text-align: center; }
        table.chiffres strong { display: block; font-size: 15pt; color: #006233; }
        table.cote { width: 100%; border-collapse: collapse; }
        table.cote > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 6px 0 0; }
        table.cote > tbody > tr > td + td { padding: 0 0 0 6px; }
        .note { color: #555; font-size: 8.5pt; }
        .alerte { color: #b42318; font-weight: bold; }
        .pied { position: fixed; bottom: -1.2cm; left: 0; right: 0; font-size: 7.5pt; color: #666; }
        .pied .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="pied">Rapport d’audit - plateforme Quitus - généré le {{ $r['genere_le']->format('d/m/Y à H:i') }} par {{ \App\Support\RapportAudit::auteur($r['genere_par']) }} <span style="float: right;">Page <span class="page"></span></span></div>

    <table class="entete">
        <tr>
            <td class="ministere">
                MINISTERE DES SPORTS,<br>DE LA JEUNESSE ET DE L’EMPLOI
                <div class="sep">------------------</div>
                SECRETARIAT GENERAL
                <div class="sep">------------------</div>
                DIRECTION GENERALE DES SPORTS<br>ET DES LOISIRS
            </td>
            <td class="etat">BURKINA FASO<span class="devise">La Patrie ou la Mort, nous Vaincrons</span></td>
        </tr>
    </table>

    <h1>Rapport d’audit de la plateforme</h1>
    <p class="sous-titre">Période du {{ $r['du']->format('d/m/Y') }} au {{ $r['au']->format('d/m/Y') }}</p>

    <h2>1. Synthèse</h2>
    <table class="chiffres"><tr>
        <td><strong>{{ $nombre($r['total']) }}</strong>actions enregistrées</td>
        <td><strong>{{ $nombre($r['acteurs']) }}</strong>utilisateurs actifs</td>
        <td><strong>{{ $nombre($r['federations']) }}</strong>fédérations concernées</td>
        <td><strong>{{ $nombre($r['sensibles_total']) }}</strong>actions sensibles</td>
    </tr></table>

    <table class="cote"><tr>
        <td>
            <h2>2. Actions par type</h2>
            <table class="donnees"><thead><tr><th>Action</th><th>Nombre</th></tr></thead><tbody>
                @forelse ($r['par_action'] as $libelle => $n)<tr><td>{{ $libelle }}</td><td class="n">{{ $nombre($n) }}</td></tr>@empty<tr><td colspan="2" class="note">Aucune action sur la période.</td></tr>@endforelse
            </tbody></table>
        </td>
        <td>
            <h2>3. Actions par profil</h2>
            <table class="donnees"><thead><tr><th>Profil</th><th>Nombre</th></tr></thead><tbody>
                @forelse ($r['par_profil'] as $libelle => $n)<tr><td>{{ $libelle }}</td><td class="n">{{ $nombre($n) }}</td></tr>@empty<tr><td colspan="2" class="note">-</td></tr>@endforelse
            </tbody></table>
        </td>
    </tr></table>

    <table class="cote"><tr>
        <td>
            <h2>4. Éléments concernés</h2>
            <table class="donnees"><thead><tr><th>Élément</th><th>Nombre</th></tr></thead><tbody>
                @forelse ($r['par_type'] as $libelle => $n)<tr><td>{{ $libelle }}</td><td class="n">{{ $nombre($n) }}</td></tr>@empty<tr><td colspan="2" class="note">-</td></tr>@endforelse
            </tbody></table>
        </td>
        <td>
            <h2>5. Décisions (validations et rejets)</h2>
            <table class="donnees"><thead><tr><th>Élément</th><th>Validés</th><th>Rejetés</th></tr></thead><tbody>
                @forelse ($r['decisions'] as $libelle => $d)<tr><td>{{ $libelle }}</td><td class="n">{{ $nombre($d['validees']) }}</td><td class="n">{{ $nombre($d['rejetees']) }}</td></tr>@empty<tr><td colspan="3" class="note">Aucune décision sur la période.</td></tr>@endforelse
            </tbody></table>
        </td>
    </tr></table>

    @if (count($r['par_mois']) > 1)
        <h2>6. Évolution mensuelle</h2>
        <table class="donnees"><thead><tr><th>Mois</th><th>Actions</th></tr></thead><tbody>
            @foreach ($r['par_mois'] as $mois => $n)<tr><td>{{ $mois }}</td><td class="n">{{ $nombre($n) }}</td></tr>@endforeach
        </tbody></table>
    @endif

    <h2>7. Utilisateurs les plus actifs</h2>
    <table class="donnees"><thead><tr><th>Utilisateur</th><th>Profil</th><th>Actions</th><th>Validations</th><th>Rejets</th></tr></thead><tbody>
        @forelse ($r['acteurs_principaux'] as $a)
            <tr><td>{{ $a['nom'] }}</td><td>{{ $a['profil'] }}</td><td class="n">{{ $nombre($a['actions']) }}</td><td class="n">{{ $nombre($a['validations']) }}</td><td class="n">{{ $nombre($a['rejets']) }}</td></tr>
        @empty<tr><td colspan="5" class="note">Aucun utilisateur actif sur la période.</td></tr>@endforelse
    </tbody></table>

    <h2>8. Actions sensibles</h2>
    <p class="note">Suppressions, modifications de comptes et de droits, changements de paramètres et ouvertures exceptionnelles.
        @if ($r['sensibles_total'] > count($r['sensibles'])) Les {{ count($r['sensibles']) }} premières sur {{ $r['sensibles_total'] }} ; la liste complète est dans l’export du journal.@endif</p>
    <table class="donnees"><thead><tr><th style="width: 16%;">Date</th><th style="width: 20%;">Auteur</th><th>Action</th></tr></thead><tbody>
        @forelse ($r['sensibles'] as $l)
            <tr>
                <td>{{ $l->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $l->causer_name ?? 'Système' }}</td>
                <td>{{ $l->description }}
                    @if (! empty($l->details['modifications']))<br><span class="note">@foreach ($l->details['modifications'] as $champ => $v){{ $champ }} : {{ \App\Models\ActivityLog::valeurLisible($champ, $v['avant'] ?? null) }} → {{ \App\Models\ActivityLog::valeurLisible($champ, $v['apres'] ?? null) }}@if (! $loop->last) ; @endif @endforeach</span>@endif
                </td>
            </tr>
        @empty<tr><td colspan="3" class="note">Aucune action sensible sur la période.</td></tr>@endforelse
    </tbody></table>

    @if ($r['securite'])
        @php $s = $r['securite']; @endphp
        <h2>9. Sécurité</h2>
        <table class="chiffres"><tr>
            <td><strong>{{ $nombre($s['connexions']) }}</strong>connexions réussies</td>
            <td><strong>{{ $nombre($s['echecs']) }}</strong>échecs de connexion</td>
            <td><strong>{{ $nombre($s['blocages']) }}</strong>blocages anti-intrusion</td>
            <td><strong @class(['alerte' => $s['critiques'] > 0])>{{ $nombre($s['critiques']) }}</strong>alertes critiques</td>
        </tr></table>
        <p class="note">Accès refusés : {{ $nombre($s['refus']) }}. Créations, suppressions et changements de droits de comptes : {{ $nombre($s['droits']) }}.</p>
        @if ($s['ip'])
            <table class="donnees"><thead><tr><th>Adresses les plus actives en échecs et refus</th><th>Occurrences</th></tr></thead><tbody>
                @foreach ($s['ip'] as $ip => $n)<tr><td>{{ $ip }}</td><td class="n">{{ $nombre($n) }}</td></tr>@endforeach
            </tbody></table>
        @endif
        @if ($s['evenements_critiques']->isNotEmpty())
            <table class="donnees"><thead><tr><th style="width: 16%;">Date</th><th>Alerte critique</th><th style="width: 18%;">Adresse IP</th></tr></thead><tbody>
                @foreach ($s['evenements_critiques'] as $e)<tr><td>{{ $e->created_at->format('d/m/Y H:i') }}</td><td>{{ $e->libelleType() }} : {{ $e->description }}</td><td>{{ $e->ip }}</td></tr>@endforeach
            </tbody></table>
        @endif
    @endif
</body>
</html>
