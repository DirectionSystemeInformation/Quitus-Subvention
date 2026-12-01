<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OuvertureSaisie;
use App\Models\User;
use App\Support\PeriodeSaisie;
use App\Support\ProgrammeAJustifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Ouvertures exceptionnelles de saisie (voir PeriodeSaisie).
 *
 * - « Justification des activités » : rouvre, après le délai fixé sur le quitus,
 *   le dépôt des justifications du programme réaménagé de l'année. DSHN ou administration.
 * - Programmes budgétisé et réaménagé hors exercice : administration seulement.
 */
class OuvertureSaisieController extends Controller
{
    public function store(Request $request, User $federation)
    {
        abort_unless($federation->role === 'federation', 404);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(PeriodeSaisie::LIBELLES))],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
            'motif' => ['required', 'string', 'max:255'],
        ], [
            'expires_on.after_or_equal' => 'La date limite ne peut pas être passée.',
        ], [
            'type' => 'type de saisie',
            'year' => 'année',
            'expires_on' => 'date limite',
            'motif' => 'motif',
        ]);

        $this->autoriser($data['type']);

        if ($data['type'] === PeriodeSaisie::ACTIVITES) {
            if (! ProgrammeAJustifier::pour($federation, (int) $data['year'])) {
                return back()->withInput()->withErrors(['year' => 'Cette fédération n’a pas de programme réaménagé '.$data['year'].' avec quitus délivré : il n’y a rien à rouvrir.']);
            }
        } elseif (PeriodeSaisie::ouverteDeDroit($data['type'], (int) $data['year'])) {
            return back()->withInput()->withErrors(['year' => 'L’année '.$data['year'].' est déjà ouverte de droit pour cette saisie.']);
        }

        $ouverture = OuvertureSaisie::updateOrCreate(
            ['user_id' => $federation->id, 'type' => $data['type'], 'year' => $data['year']],
            ['motif' => $data['motif'], 'expires_on' => $data['expires_on'] ?? null, 'granted_by' => Auth::id()]
        );

        $libelle = PeriodeSaisie::LIBELLES[$data['type']];
        ActivityLog::record(
            'updated',
            "a ouvert exceptionnellement la saisie « {$libelle} » {$data['year']} pour {$federation->federation_name} (motif : {$data['motif']})",
            $federation->id,
            $federation->federation_name,
            sujet: $federation
        );
        \App\Support\Avis::ouvertureAccordee($ouverture->setRelation('federation', $federation));

        $message = $data['type'] === PeriodeSaisie::ACTIVITES
            ? "Dépôt des justifications {$data['year']} rouvert pour {$federation->federation_name}."
            : "Saisie « {$libelle} » {$data['year']} ouverte pour {$federation->federation_name}.";

        return redirect()->to(role_route('federations.show', $federation))
            ->withFragment($data['type'] === PeriodeSaisie::ACTIVITES ? 'justification' : 'ouvertures')
            ->with('status', $message);
    }

    public function destroy(OuvertureSaisie $ouverture)
    {
        $this->autoriser($ouverture->type);

        $federation = $ouverture->federation;
        $libelle = PeriodeSaisie::LIBELLES[$ouverture->type] ?? $ouverture->type;
        $ouverture->delete();

        ActivityLog::record(
            'updated',
            "a refermé la saisie « {$libelle} » {$ouverture->year} pour {$federation->federation_name}",
            $federation->id,
            $federation->federation_name,
            sujet: $federation
        );

        $message = $ouverture->type === PeriodeSaisie::ACTIVITES
            ? "Dépôt des justifications {$ouverture->year} refermé."
            : "Saisie « {$libelle} » {$ouverture->year} refermée.";

        return redirect()->to(role_route('federations.show', $federation))
            ->withFragment($ouverture->type === PeriodeSaisie::ACTIVITES ? 'justification' : 'ouvertures')
            ->with('status', $message);
    }

    /** La DSHN ne rouvre que le dépôt des justifications ; le reste relève de l'administration. */
    private function autoriser(string $type): void
    {
        abort_unless(Auth::user()->isAdmin() || $type === PeriodeSaisie::ACTIVITES, 403);
    }
}
