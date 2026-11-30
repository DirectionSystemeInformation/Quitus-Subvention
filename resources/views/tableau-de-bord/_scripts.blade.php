{{-- Chart.js et fabrique de graphiques, aux couleurs de la plateforme (même rendu que le suivi des talents) --}}
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script @nonce>
        (() => {
            const PALETTE = ['#007a3d', '#c8191c', '#d4a900', '#1d5aa6', '#00a85a', '#e5672d', '#6b4fa3', '#88968f', '#0f8a8a', '#b8457a'];
            const fcfa = v => new Intl.NumberFormat('fr-FR').format(v) + ' FCFA';
            Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
            Chart.defaults.color = '#5a6a62';
            window.graphique = (id, type, labels, valeurs, serie, monnaie, couleurs) => {
                const el = document.getElementById(id); if (!el) return;
                const barres = type === 'bar';
                new Chart(el, {
                    type,
                    data: { labels, datasets: [{ label: serie, data: valeurs, backgroundColor: couleurs || (barres ? PALETTE[0] : PALETTE), borderRadius: barres ? 6 : 0, borderWidth: barres ? 0 : 2, borderColor: '#fff', maxBarThickness: 46 }] },
                    options: {
                        maintainAspectRatio: false,
                        cutout: type === 'doughnut' ? '62%' : undefined,
                        plugins: {
                            legend: { display: !barres, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 14 } },
                            tooltip: { callbacks: { label: c => ' ' + (monnaie ? fcfa(c.parsed.y ?? c.parsed) : (c.parsed.y ?? c.parsed)) } },
                        },
                        scales: barres ? {
                            x: { grid: { display: false } },
                            y: { beginAtZero: true, grid: { color: '#ecf1ee' }, ticks: { precision: 0, callback: v => monnaie ? new Intl.NumberFormat('fr-FR', { notation: 'compact' }).format(v) : v } },
                        } : {},
                    },
                });
            };
            // Barres groupées : séries = [{ label, valeurs, couleur }].
            window.graphiqueMulti = (id, labels, series, monnaie) => {
                const el = document.getElementById(id); if (!el) return;
                new Chart(el, {
                    type: 'bar',
                    data: { labels, datasets: series.map((s, i) => ({ label: s.label, data: s.valeurs, backgroundColor: s.couleur || PALETTE[i], borderRadius: 6, maxBarThickness: 34 })) },
                    options: {
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 14 } },
                            tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ' : ' + (monnaie ? fcfa(c.parsed.y) : c.parsed.y) } },
                        },
                        scales: {
                            x: { grid: { display: false } },
                            y: { beginAtZero: true, grid: { color: '#ecf1ee' }, ticks: { precision: 0, callback: v => monnaie ? new Intl.NumberFormat('fr-FR', { notation: 'compact' }).format(v) : v } },
                        },
                    },
                });
            };
        })();
    </script>
    @stack('graphiques')
@endpush
