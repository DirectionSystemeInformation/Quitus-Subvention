{{-- Graphique : $id, $type (bar|doughnut|pie), $d = ['labels' => [], 'valeurs' => []], $serie, $hauteur, $monnaie (bool), $couleurs (optionnel) --}}
@if (empty($d['labels']) || array_sum($d['valeurs']) == 0)
    <div class="dash-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>Pas encore de données à afficher.</div>
@else
    <div class="dash-chart" style="height: {{ $hauteur ?? 240 }}px"><canvas id="{{ $id }}" role="img" aria-label="{{ $serie ?? 'Graphique' }}"></canvas></div>
    @push('graphiques')
        <script @nonce>graphique(@json($id), @json($type), @json($d['labels']), @json($d['valeurs']), @json($serie ?? ''), @json($monnaie ?? false), @json($couleurs ?? null));</script>
    @endpush
@endif
