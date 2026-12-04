<?php

namespace App\Http\Controllers\Talents\Admin;

use App\Http\Controllers\Controller;
use App\Models\Talents\JournalActivite;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class JournalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:journal.voir')];
    }

    public function index(Request $request)
    {
        $filtres = $request->validate([
            'module' => ['nullable', 'string', 'max:50'], 'action' => ['nullable', 'string', 'max:50'],
            'user_id' => ['nullable', 'integer'], 'du' => ['nullable', 'date'], 'au' => ['nullable', 'date'],
        ]);

        // Administrateur métier : vue simplifiée (actions des agents, sans adresse IP ni événement du système).
        // Super administrateur : journal complet.
        $technique = $request->user()->isSuperAdmin();

        return view('suivi.admin.journal', [
            'technique' => $technique,
            'activites' => JournalActivite::with('user')
                ->when(! $technique, fn ($q) => $q->whereNotNull('user_id'))
                ->when($filtres['module'] ?? null, fn ($q, $v) => $q->where('module', $v))
                ->when($filtres['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
                ->when($filtres['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
                ->when($filtres['du'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
                ->when($filtres['au'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
                ->latest('created_at')->paginate(10)->withQueryString(),
            'modules' => JournalActivite::distinct()->orderBy('module')->pluck('module'),
            'actions' => JournalActivite::distinct()->orderBy('action')->pluck('action'),
            'utilisateurs' => User::when(! $technique, fn ($q) => $q->where('role', '!=', 'superadmin'))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
