<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Journal de sécurité, réservé à l'administration (/admin/securite) : consultation filtrée et export. */
class JournalSecuriteController extends Controller
{
    public function index(Request $request)
    {
        // Base pas encore mise à jour : la plateforme reste utilisable, le journal attend la migration.
        if (! \Illuminate\Support\Facades\Schema::hasTable('security_events')) {
            return redirect()->route('admin.dashboard')->with('status', 'Le journal de sécurité sera disponible après la mise à jour de la base : lancez « php artisan migrate ».');
        }

        $filtres = $this->filtres($request);
        $depuis24h = SecurityEvent::where('created_at', '>=', now()->subDay());

        return view('admin.journal-securite', [
            'evenements' => $this->requete($filtres)->with('user')->paginate(10)->withQueryString(),
            'vue' => $request->query('vue') === 'chronologie' ? 'chronologie' : 'tableau',
            'filtres' => $filtres,
            'synthese' => [
                'critiques' => (clone $depuis24h)->where('niveau', 'critique')->count(),
                'echecs' => (clone $depuis24h)->where('type', 'connexion_echouee')->count(),
                'blocages' => (clone $depuis24h)->where('type', 'connexion_bloquee')->count(),
                'refus' => SecurityEvent::totalOccurrences((clone $depuis24h)->where('type', 'acces_refuse')),
            ],
            // Occurrences réelles par adresse (un refus regroupé compte pour son nombre de répétitions).
            'ipSuspectes' => SecurityEvent::where('created_at', '>=', now()->subDay())
                ->whereIn('type', ['connexion_echouee', 'connexion_bloquee', 'acces_refuse', 'jeton_csrf_invalide', 'ip_non_autorisee'])
                ->get(['ip', 'details'])->groupBy('ip')
                ->map(fn ($lignes, $ip) => (object) ['ip' => $ip, 'total' => $lignes->sum(fn ($e) => $e->occurrences())])
                ->sortByDesc('total')->take(5)->values(),
        ]);
    }

    /** Export CSV (lisible dans Excel) des événements filtrés. */
    public function export(Request $request): StreamedResponse
    {
        $filtres = $this->filtres($request);
        $requete = $this->requete($filtres)->with('user');
        $nom = 'journal-securite-'.$filtres['du']->format('Y-m-d').'-au-'.$filtres['au']->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($requete) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\u{FEFF}"); // BOM : accents corrects dans Excel
            fputcsv($sortie, ['Date', 'Heure', 'Niveau', 'Événement', 'Description', 'Compte', 'Identifiant saisi', 'Adresse IP', 'Navigateur', 'Adresse demandée', 'Occurrences'], ';', escape: '');
            $requete->chunk(500, function ($evenements) use ($sortie) {
                foreach ($evenements as $e) {
                    fputcsv($sortie, [
                        $e->created_at->format('d/m/Y'),
                        $e->created_at->format('H:i:s'),
                        SecurityEvent::NIVEAUX[$e->niveau] ?? $e->niveau,
                        $e->libelleType(),
                        $e->description,
                        $e->user?->email ?? '',
                        $e->identifiant ?? '',
                        $e->ip,
                        $e->user_agent,
                        $e->url,
                        $e->occurrences(),
                    ], ';', escape: '');
                }
            });
            fclose($sortie);
        }, $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Filtres validés ; période par défaut : les 30 derniers jours. */
    private function filtres(Request $request): array
    {
        $data = $request->validate([
            'niveau' => ['nullable', Rule::in(array_keys(SecurityEvent::NIVEAUX))],
            'type' => ['nullable', Rule::in(array_keys(SecurityEvent::TYPES))],
            'ip' => ['nullable', 'ip'],
            'q' => ['nullable', 'string', 'max:150'],
            'periode' => ['nullable', 'in:jour,7,30,90,tout'],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
        ]);

        $periode = $data['periode'] ?? (isset($data['du']) || isset($data['au']) ? null : '30');
        [$du, $au] = match ($periode) {
            'jour' => [today(), today()],
            '7' => [today()->subDays(6), today()],
            '30' => [today()->subDays(29), today()],
            '90' => [today()->subDays(89), today()],
            'tout' => [Carbon::parse(SecurityEvent::min('created_at') ?? today())->startOfDay(), today()],
            default => [isset($data['du']) ? Carbon::parse($data['du'])->startOfDay() : today()->subDays(29), isset($data['au']) ? Carbon::parse($data['au'])->startOfDay() : today()],
        };
        if ($du->gt($au)) {
            [$du, $au] = [$au, $du];
        }

        return ['niveau' => $data['niveau'] ?? null, 'type' => $data['type'] ?? null, 'ip' => $data['ip'] ?? null,
            'q' => trim((string) ($data['q'] ?? '')), 'periode' => $periode, 'du' => $du, 'au' => $au];
    }

    private function requete(array $filtres): Builder
    {
        return SecurityEvent::query()
            ->whereBetween('created_at', [$filtres['du']->copy()->startOfDay(), $filtres['au']->copy()->endOfDay()])
            ->when($filtres['niveau'], fn ($q, $v) => $q->where('niveau', $v))
            ->when($filtres['type'], fn ($q, $v) => $q->where('type', $v))
            ->when($filtres['ip'], fn ($q, $v) => $q->where('ip', $v))
            ->when($filtres['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('identifiant', 'like', '%'.$filtres['q'].'%')
                ->orWhere('description', 'like', '%'.$filtres['q'].'%')
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', '%'.$filtres['q'].'%')->orWhere('name', 'like', '%'.$filtres['q'].'%'))))
            ->latest('id');
    }
}
