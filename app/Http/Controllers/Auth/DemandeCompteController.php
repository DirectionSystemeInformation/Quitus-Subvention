<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Avis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Demande de compte rejetée par la DSHN : la fédération se connecte, lit le motif, corrige sa demande
 * (dénomination, arrêté, PDF) et la renvoie. Elle garde son compte, son adresse et son mot de passe ;
 * la demande repasse « en attente » et la DSHN est avertie. C'est le seul écran accessible tant que
 * la demande est rejetée (voir EnsureCompteActif).
 */
class DemandeCompteController extends Controller
{
    /** Routes ouvertes à une fédération dont la demande est rejetée. */
    public const ROUTES = ['demande-compte.edit', 'demande-compte.update', 'demande-compte.arrete', 'logout'];

    public function edit(Request $request)
    {
        $federation = $request->user();
        if (! $federation->demandeACorriger()) {
            return redirect()->route(portail_accueil($federation));
        }

        return view('auth.corriger-demande', ['federation' => $federation]);
    }

    public function update(Request $request)
    {
        $federation = $request->user();
        if (! $federation->demandeACorriger()) {
            return redirect()->route(portail_accueil($federation));
        }

        $data = $request->validate([
            'federation_name' => ['required', 'string', 'max:255', ...User::REGLE_FEDERATION_NAME],
            'arrete_numero' => ['required', 'string', 'max:255', ...User::REGLE_ARRETE_NUMERO, Rule::unique('users', 'arrete_numero')->ignore($federation->id)],
            'arrete_date' => ['required', 'date', 'before_or_equal:today'],
            // Obligatoire seulement si la demande n'avait pas encore de PDF (demandes antérieures au PDF).
            'arrete_fichier' => [$federation->arrete_fichier ? 'nullable' : 'required', ...User::REGLE_ARRETE_FICHIER],
        ], [
            ...User::MESSAGES_DEMANDE_COMPTE,
            'arrete_numero.unique' => 'Ce numéro d’arrêté est celui d’un autre compte : vérifiez-le, ou contactez la DSHN.',
        ]);

        $changements = [];
        if ($federation->federation_name !== $data['federation_name']) $changements[] = 'dénomination';
        if ($federation->arrete_numero !== $data['arrete_numero']) $changements[] = "numéro de l'arrêté";
        if (optional($federation->arrete_date)->format('Y-m-d') !== $data['arrete_date']) $changements[] = "date de l'arrêté";

        $ancienArrete = null;
        if ($request->hasFile('arrete_fichier')) {
            $ancienArrete = $federation->arrete_fichier;
            $federation->arrete_fichier = $request->file('arrete_fichier')->store(User::DOSSIER_ARRETES, 'local');
            $changements[] = $ancienArrete ? "PDF de l'arrêté remplacé" : "PDF de l'arrêté joint";
        }

        $federation->name = $data['federation_name'];
        $federation->federation_name = $data['federation_name'];
        $federation->arrete_numero = $data['arrete_numero'];
        $federation->arrete_date = $data['arrete_date'];
        $modifications = ActivityLog::modifications($federation, ['federation_name' => 'Dénomination', 'arrete_numero' => "Numéro de l'arrêté", 'arrete_date' => "Date de l'arrêté"]);

        // Le motif du rejet est gardé : la DSHN voit ce qui avait été demandé en réexaminant la demande.
        $motif = $federation->rejection_reason;
        $federation->status = 'pending';
        $federation->demande_corrigee_at = now();
        $federation->save();
        if ($ancienArrete) {
            Storage::disk('local')->delete($ancienArrete);
        }

        ActivityLog::record(
            'updated',
            'a corrigé sa demande de compte et l’a renvoyée à la DSHN ('.($changements ? implode(', ', $changements) : 'sans modification').')',
            $federation->id,
            $federation->federation_name,
            sujet: $federation,
            details: ['modifications' => $modifications, 'motif_du_rejet' => $motif]
        );
        Avis::demandeCorrigee($federation, $motif);
        $federation->unreadNotifications->markAsRead();

        // En attente : plus d'accès jusqu'à la validation, comme une première demande.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status',
            'Votre demande corrigée a été renvoyée à la DSHN. Vous pourrez vous connecter dès qu’elle sera validée.');
    }

    /** La fédération revoit le PDF qu'elle a joint à sa demande. */
    public function arrete(Request $request)
    {
        $federation = $request->user();
        abort_unless($federation->demandeACorriger() && $federation->arrete_fichier, 404);
        abort_unless(Storage::disk('local')->exists($federation->arrete_fichier), 404, 'Le fichier demandé est introuvable.');

        return Storage::disk('local')->response($federation->arrete_fichier, 'Arrete-'.Str::slug($federation->federation_name).'.pdf',
            ['Content-Type' => 'application/pdf']);
    }
}
