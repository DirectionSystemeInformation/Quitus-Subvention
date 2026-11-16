<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Journal de sécurité, réservé à l'administration (/admin/securite). */
class JournalSecuriteController extends Controller
{
    public function index(Request $request)
    {
        $filtres = $request->validate([
            'niveau' => ['nullable', Rule::in(array_keys(SecurityEvent::NIVEAUX))],
            'type' => ['nullable', Rule::in(array_keys(SecurityEvent::TYPES))],
            'ip' => ['nullable', 'ip'],
        ]);

        // Base pas encore mise à jour : la plateforme reste utilisable, le journal attend la migration.
        if (! \Illuminate\Support\Facades\Schema::hasTable('security_events')) {
            return redirect()->route('admin.dashboard')->with('status', 'Le journal de sécurité sera disponible après la mise à jour de la base : lancez « php artisan migrate ».');
        }

        $depuis24h = SecurityEvent::where('created_at', '>=', now()->subDay());

        return view('admin.journal-securite', [
            'evenements' => SecurityEvent::with('user')
                ->when($filtres['niveau'] ?? null, fn ($q, $v) => $q->where('niveau', $v))
                ->when($filtres['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
                ->when($filtres['ip'] ?? null, fn ($q, $v) => $q->where('ip', $v))
                ->latest('id')->paginate(40)->withQueryString(),
            'filtres' => $filtres,
            'synthese' => [
                'critiques' => (clone $depuis24h)->where('niveau', 'critique')->count(),
                'echecs' => (clone $depuis24h)->where('type', 'connexion_echouee')->count(),
                'blocages' => (clone $depuis24h)->where('type', 'connexion_bloquee')->count(),
                'refus' => (clone $depuis24h)->where('type', 'acces_refuse')->count(),
            ],
            'ipSuspectes' => SecurityEvent::where('created_at', '>=', now()->subDay())
                ->whereIn('type', ['connexion_echouee', 'connexion_bloquee', 'acces_refuse', 'jeton_csrf_invalide', 'ip_non_autorisee'])
                ->selectRaw('ip, COUNT(*) as total')->groupBy('ip')->orderByDesc('total')->limit(5)->get(),
        ]);
    }
}
