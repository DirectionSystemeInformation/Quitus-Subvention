@extends('layouts.dashboard', ['active' => 'avis'])
@section('title', 'Avis')
@section('content')
    <x-page-heading title="Avis" eyebrow="Mon espace" description="Décisions sur vos dossiers, documents à traiter, sessions de dépôt et rappels de délais. Ouvrir un avis le marque comme lu." />

    <div class="avis-barre">
        <nav class="platform-tabs" aria-label="Filtrer les avis">
            <a href="{{ route('avis.index') }}" @if (! $nonLus) aria-current="page" @endif>Tous<span>{{ $compteTous }}</span></a>
            <a href="{{ route('avis.index', ['filtre' => 'non-lus']) }}" @if ($nonLus) aria-current="page" @endif>Non lus<span>{{ $compteNonLus }}</span></a>
        </nav>
        @if ($compteNonLus)
            <form method="POST" action="{{ route('avis.tout-lire') }}">@csrf<button type="submit" class="btn">Tout marquer comme lu</button></form>
        @endif
    </div>

    <section class="platform-panel avis-liste" aria-label="Liste des avis">
        @forelse ($avis as $un)
            @include('avis._ligne', ['avis' => $un, 'compact' => false])
        @empty
            <x-empty-state icon="check" :title="$nonLus ? 'Aucun avis non lu.' : 'Aucun avis pour le moment.'" description="Les décisions, documents à traiter et rappels de délais apparaîtront ici." />
        @endforelse
    </section>
    <div class="platform-pagination">{{ $avis->links() }}</div>
@endsection
