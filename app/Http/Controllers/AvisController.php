<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Avis de l'utilisateur connecté : liste, ouverture (marque comme lu) et « tout marquer comme lu ». */
class AvisController extends Controller
{
    public function index(Request $request)
    {
        $nonLus = $request->query('filtre') === 'non-lus';
        $avis = $request->user()->notifications()
            ->when($nonLus, fn ($query) => $query->whereNull('read_at'))
            ->paginate(10)->withQueryString();

        return view('avis.index', [
            'avis' => $avis,
            'nonLus' => $nonLus,
            'compteNonLus' => $request->user()->unreadNotifications()->count(),
            'compteTous' => $request->user()->notifications()->count(),
        ]);
    }

    public function ouvrir(Request $request, string $id)
    {
        $avis = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $avis->markAsRead();

        // Seules les adresses de la plateforme sont suivies.
        $url = $avis->data['url'] ?? null;

        return redirect()->to(is_string($url) && Str::startsWith($url, url('/')) ? $url : route('avis.index'));
    }

    public function toutLire(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Tous les avis sont marqués comme lus.');
    }
}
