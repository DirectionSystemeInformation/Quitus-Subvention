{{-- Barres groupées : $id, $labels, $series = [['label' => ..., 'valeurs' => [...], 'couleur' => ...]], $hauteur, $monnaie --}}
@if (empty($labels) || collect($series)->sum(fn ($s) => array_sum($s['valeurs'])) == 0)
    <div class="dash-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>Pas encore de données à afficher.</div>
@else
    <div class="dash-chart" style="height: {{ $hauteur ?? 260 }}px"><canvas id="{{ $id }}" role="img" aria-label="{{ collect($series)->pluck('label')->join(', ') }}"></canvas></div>
    @push('graphiques')
        <script @nonce>graphiqueMulti(@json($id), @json($labels), @json($series), @json($monnaie ?? false));</script>
    @endpush
@endif
