<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\FicheRenseignement;
use App\Models\User;
use App\Support\FicheSaisie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Fiches de renseignement côté DSHN / administration : suivi par année,
 * vérification, modification, validation ou demande de correction.
 */
class FicheRenseignementController extends Controller
{
    public function index(Request $request)
    {
        $annees = FicheSaisie::annees();
        $annee = (int) $request->query('annee', $annees[0]);

        $fiches = FicheRenseignement::where('annee', $annee)->get()->keyBy('user_id');
        $federations = User::where('role', 'federation')->where('status', 'active')->orderBy('federation_name')->get()
            ->map(fn (User $federation) => ['federation' => $federation, 'fiche' => $fiches->get($federation->id)]);

        $compte = fn (string $statut) => $fiches->where('statut', $statut)->count();

        return view('dshn.fiches.index', [
            'annee' => $annee,
            'annees' => collect($annees)->push($annee)->unique()->sortDesc()->values(),
            'lignes' => $federations,
            'compteurs' => [
                'a_verifier' => $compte('soumise'),
                'validees' => $compte('validee'),
                'a_corriger' => $compte('a_corriger'),
                'non_soumises' => $federations->count() - $compte('soumise') - $compte('validee') - $compte('a_corriger'),
            ],
        ]);
    }

    public function show(FicheRenseignement $fiche)
    {
        $fiche->load('federation', 'validatedBy', 'updatedBy');

        return view('dshn.fiches.show', [
            'fiche' => $fiche,
            'reperes' => FicheSaisie::reperes($fiche->federation, $fiche->annee),
        ]);
    }

    public function pdf(FicheRenseignement $fiche)
    {
        ActivityLog::tracer('downloaded', "a téléchargé la fiche de renseignement {$fiche->annee} de {$fiche->federation?->federation_name}", $fiche, $fiche->federation?->federation_name);

        return FicheSaisie::pdf($fiche);
    }

    public function update(Request $request, FicheRenseignement $fiche)
    {
        $fiche->update(['donnees' => FicheSaisie::valider($request, false), 'updated_by' => Auth::id()]);

        ActivityLog::record('updated', "a modifié la fiche de renseignement {$fiche->annee} de {$fiche->federation->federation_name}", $fiche->user_id, $fiche->federation->federation_name, sujet: $fiche);

        return redirect()->to(role_route('fiches.show', $fiche))->with('status', 'Fiche modifiée.');
    }

    public function valider(FicheRenseignement $fiche)
    {
        abort_if($fiche->statut === 'brouillon', 422, 'La fédération n’a pas encore soumis cette fiche.');

        $fiche->update(['statut' => 'validee', 'validated_by' => Auth::id(), 'validated_at' => now(), 'motif_correction' => null]);
        ActivityLog::record('validated', "a validé la fiche de renseignement {$fiche->annee} de {$fiche->federation->federation_name}", $fiche->user_id, $fiche->federation->federation_name, sujet: $fiche);
        \App\Support\Avis::ficheDecidee($fiche);

        return redirect()->to(role_route('fiches.index', ['annee' => $fiche->annee]))
            ->with('status', 'Fiche de '.$fiche->federation->federation_name.' validée.');
    }

    public function corriger(Request $request, FicheRenseignement $fiche)
    {
        abort_if($fiche->statut === 'brouillon', 422, 'La fédération n’a pas encore soumis cette fiche.');
        $data = $request->validate(['motif' => ['required', 'string', 'max:500']], [], ['motif' => 'motif']);

        $fiche->update(['statut' => 'a_corriger', 'motif_correction' => $data['motif'], 'validated_by' => null, 'validated_at' => null]);
        ActivityLog::record('rejected', "a demandé une correction de la fiche de renseignement {$fiche->annee} de {$fiche->federation->federation_name} (motif : {$data['motif']})", $fiche->user_id, $fiche->federation->federation_name, sujet: $fiche);
        \App\Support\Avis::ficheDecidee($fiche);

        return redirect()->to(role_route('fiches.index', ['annee' => $fiche->annee]))
            ->with('status', 'Correction demandée à '.$fiche->federation->federation_name.'.');
    }
}
