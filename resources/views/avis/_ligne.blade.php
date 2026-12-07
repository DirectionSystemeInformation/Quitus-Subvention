{{-- Un avis (cloche ou page « Avis »). Variables : $avis (DatabaseNotification), $compact. --}}
@php
    $donnees = $avis->data;
    $ton = in_array($donnees['ton'] ?? 'info', ['info', 'succes', 'alerte'], true) ? $donnees['ton'] : 'info';
    $icone = match ($donnees['categorie'] ?? '') {
        'document' => 'file',
        'fiche' => 'edit',
        'justification' => 'check',
        'session', 'rappel' => 'clock',
        'ouverture' => 'lock',
        'quitus' => 'download',
        'sauvegarde' => 'database',
        'campagne' => 'calendar',
        'compte' => 'users',
        default => 'bell',
    };
@endphp
<a href="{{ route('avis.ouvrir', $avis->id) }}" @class(['avis-ligne', 'is-unread' => ! $avis->read_at, 'ton-'.$ton, 'is-compact' => $compact ?? false])>
    <span class="avis-ligne-icone"><x-ui-icon :name="$icone" /></span>
    <span class="avis-ligne-texte">
        <strong>{{ $donnees['titre'] ?? 'Avis' }}</strong>
        <span>{{ ($compact ?? false) ? \Illuminate\Support\Str::limit($donnees['message'] ?? '', 140) : ($donnees['message'] ?? '') }}</span>
        @if (! ($compact ?? false) && ! empty($donnees['details']))
            <span class="avis-ligne-details">@foreach ($donnees['details'] as $detail)<span>{{ $detail }}</span>@endforeach</span>
        @endif
        <small><time datetime="{{ $avis->created_at->toIso8601String() }}" title="{{ $avis->created_at->format('d/m/Y H:i') }}">{{ $avis->created_at->diffInSeconds(now()) < 60 ? 'à l’instant' : $avis->created_at->locale('fr')->diffForHumans() }}</time></small>
    </span>
    @unless ($avis->read_at)<span class="avis-ligne-point"><span class="sr-only">Non lu</span></span>@endunless
</a>
