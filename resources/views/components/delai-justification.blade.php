{{-- État du délai de soumission des pièces justificatives d'une activité (rien si elle est justifiée). --}}
@props(['activite', 'complet' => false])
@php $d = $activite->delaiJustification(); @endphp
@if ($d['etat'] === 'depasse')
    <span {{ $attributes->class(['delai-pill', 'is-depasse']) }} title="Pièces justificatives attendues au plus tard le {{ $d['echeance']->format('d/m/Y') }}">Délai dépassé{{ $complet ? ' depuis le '.$d['echeance']->format('d/m/Y') : '' }}</span>
@elseif ($d['etat'] === 'proche')
    <span {{ $attributes->class(['delai-pill', 'is-proche']) }} title="Pièces justificatives à fournir au plus tard le {{ $d['echeance']->format('d/m/Y') }}">{{ $d['jours'] === 0 ? 'Dernier jour' : 'J-'.$d['jours'] }}{{ $complet ? ' : pièces avant le '.$d['echeance']->format('d/m/Y') : '' }}</span>
@elseif ($d['etat'] === 'en_cours' && $complet)
    <span {{ $attributes->class(['delai-pill']) }}>Pièces à fournir avant le {{ $d['echeance']->format('d/m/Y') }}</span>
@endif
