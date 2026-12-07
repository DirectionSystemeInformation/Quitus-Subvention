<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\Sauvegarde;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

/**
 * Administration > Sauvegardes : état des sauvegardes de la nuit et sauvegarde à la demande.
 * Les copies ne se téléchargent pas depuis la plateforme : elles restent sur le serveur.
 */
class SauvegardeController extends Controller
{
    public function index(): View
    {
        return view('admin.sauvegardes', ['etat' => Sauvegarde::etat()]);
    }

    public function store(): RedirectResponse
    {
        try {
            $bilan = Sauvegarde::lancer();
        } catch (Throwable $e) {
            // La cause exacte va dans le journal du serveur ; l'écran affiche un message compréhensible.
            Log::error('Sauvegarde à la demande en échec', ['erreur' => $e->getMessage()]);

            return redirect()->route('admin.sauvegardes.index')->with('sauvegarde_erreur', Sauvegarde::ECHEC);
        }
        if ($bilan === null) {
            return redirect()->route('admin.sauvegardes.index')->with('status', 'Une sauvegarde est déjà en cours : réessayez dans quelques minutes.');
        }
        ActivityLog::record('created', 'a lancé une sauvegarde de la plateforme', null, 'Sauvegardes');

        return redirect()->route('admin.sauvegardes.index')->with('status', Sauvegarde::resumeSimple($bilan));
    }
}
