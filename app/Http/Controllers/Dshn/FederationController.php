<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\OuvertureSaisie;
use App\Models\User;
use App\Support\PeriodeSaisie;
use App\Support\ProgrammeAJustifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FederationController extends Controller
{
    public function index(Request $request)
    {
        $search = mb_substr(trim((string) $request->query('q')), 0, 150);
        $status = in_array($request->query('statut'), ['pending', 'active', 'rejected'], true) ? $request->query('statut') : 'tous';
        $query = User::where('role', 'federation')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('federation_name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('arrete_numero', 'like', '%'.$search.'%')));
        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $counts = array_replace(['pending' => 0, 'active' => 0, 'rejected' => 0], $counts);
        $counts['total'] = array_sum($counts);
        $federations = $query
            ->withCount(['reports' => fn ($q) => $q->where('status', '!=', 'brouillon')])
            ->when($status !== 'tous', fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)->withQueryString();

        return view('dshn.federations', compact('federations', 'search', 'status', 'counts'));
    }

    public function show(User $federation)
    {
        abort_unless($federation->role === 'federation', 404);

        $reports = $federation->reports()->where('status', '!=', 'brouillon')->orderByDesc('year')->orderBy('type')->get();

        $stats = [
            'total' => $reports->count(),
            'valide' => $reports->where('status', 'valide')->count(),
            'soumis' => $reports->where('status', 'soumis')->count(),
            'rejete' => $reports->where('status', 'rejete')->count(),
        ];

        // Tout ce qui concerne la fédération : son compte, ses activités, documents, fiches et quitus.
        $logs = ActivityLog::where('federation_id', $federation->id)->latest()->orderByDesc('id')->take(20)->get();

        // Ouvertures exceptionnelles de saisie des programmes (administration).
        $ouvertures = OuvertureSaisie::where('user_id', $federation->id)->where('type', '!=', PeriodeSaisie::ACTIVITES)
            ->with('grantedBy')->orderByDesc('year')->orderBy('type')->get();

        // Programmes réaménagés à justifier : délais du quitus et réouvertures du dépôt (DSHN).
        $programmesQuitus = ProgrammeAJustifier::tous($federation);
        $programmesQuitus->each(fn ($programme) => $programme->reouverture?->load('grantedBy'));

        // Évolution sur les dernières campagnes (score, subvention, réalisation, exécution).
        $evolution = \App\Support\EvolutionFederation::pour($federation, (int) (\App\Models\Campaign::max('annee_n1') ?? now()->year));

        // Demande corrigée après un rejet : ce que la fédération a changé (dernier renvoi), pour la réexaminer.
        $correction = $federation->status === 'pending' && $federation->demande_corrigee_at
            ? ActivityLog::where('federation_id', $federation->id)->where('description', 'like', 'a corrigé sa demande de compte%')->latest()->orderByDesc('id')->first()
            : null;

        return view('dshn.federation-show', compact('federation', 'reports', 'stats', 'logs', 'ouvertures', 'programmesQuitus', 'evolution', 'correction'));
    }

    /** PDF de l'arrêté de validation du MSJE joint à la demande de compte, ouvert dans le navigateur. */
    public function arrete(User $federation)
    {
        abort_unless($federation->role === 'federation' && $federation->arrete_fichier, 404);
        abort_unless(Storage::disk('local')->exists($federation->arrete_fichier), 404, 'Le fichier demandé est introuvable.');

        return Storage::disk('local')->response($federation->arrete_fichier, 'Arrete-'.Str::slug($federation->federation_name).'.pdf',
            ['Content-Type' => 'application/pdf']);
    }

    public function validate_(User $federation)
    {
        abort_unless($federation->role === 'federation', 404);

        $federation->update(['status' => 'active', 'rejection_reason' => null]);

        ActivityLog::record(
            'validated',
            "a validé le compte de {$federation->federation_name}",
            $federation->id,
            $federation->federation_name,
            sujet: $federation
        );
        \App\Support\Avis::compteValide($federation);

        return back()->with('status', "Le compte de {$federation->federation_name} a été validé.");
    }

    public function bulkValidate(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $federations = User::where('role', 'federation')
            ->where('status', 'pending')
            ->whereIn('id', $data['ids'])
            ->get();

        foreach ($federations as $federation) {
            $federation->update(['status' => 'active']);

            ActivityLog::record(
                'validated',
                "a validé le compte de {$federation->federation_name}",
                $federation->id,
                $federation->federation_name,
                sujet: $federation
            );
            \App\Support\Avis::compteValide($federation);
        }

        $count = $federations->count();

        return back()->with('status', $count > 1
            ? "{$count} comptes ont été validés."
            : "{$count} compte a été validé.");
    }

    public function reject(Request $request, User $federation)
    {
        abort_unless($federation->role === 'federation', 404);

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        $federation->update(['status' => 'rejected', 'rejection_reason' => $data['rejection_reason']]);

        ActivityLog::record(
            'rejected',
            "a rejeté le compte de {$federation->federation_name} (motif : {$data['rejection_reason']})",
            $federation->id,
            $federation->federation_name,
            sujet: $federation
        );
        // La fédération peut corriger sa demande à sa prochaine connexion ; avis (et courriel si activé).
        \App\Support\Avis::compteRejete($federation);

        return back()->with('status', "Le compte de {$federation->federation_name} a été rejeté : la fédération pourra corriger sa demande et la renvoyer.");
    }

    public function update(Request $request, User $federation)
    {
        abort_unless($federation->role === 'federation', 404);

        $data = $request->validate([
            'federation_name' => ['required', 'string', 'max:255'],
            'arrete_numero' => ['required', 'string', 'max:255', Rule::unique('users', 'arrete_numero')->ignore($federation->id)],
            'arrete_date' => ['required', 'date'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($federation->id)],
            'status' => ['required', Rule::in(['pending', 'active', 'rejected'])],
            // Pas de mot de passe : il reste personnel à la fédération (un agent ne doit pas pouvoir se
            // connecter à sa place) ; en cas d'oubli, « Mot de passe oublié ? » sur la page de connexion.
            // Remplacement du PDF de l'arrêté (pièce erronée, compte créé avant que le PDF soit demandé).
            'arrete_fichier' => ['nullable', ...User::REGLE_ARRETE_FICHIER],
        ], User::MESSAGES_ARRETE_FICHIER);
        $ancienArrete = null;
        if ($request->hasFile('arrete_fichier')) {
            $ancienArrete = $federation->arrete_fichier;
            $federation->arrete_fichier = $request->file('arrete_fichier')->store(User::DOSSIER_ARRETES, 'local');
        }

        $changes = [];
        if ($federation->federation_name !== $data['federation_name']) $changes[] = 'dénomination de la fédération';
        if ($federation->arrete_numero !== $data['arrete_numero']) $changes[] = "numéro de l'arrêté";
        if (optional($federation->arrete_date)->format('Y-m-d') !== $data['arrete_date']) $changes[] = "date de l'arrêté";
        if ($federation->email !== $data['email']) $changes[] = 'email';
        if ($federation->status !== $data['status']) $changes[] = 'statut';
        if ($request->hasFile('arrete_fichier')) $changes[] = $ancienArrete ? "PDF de l'arrêté remplacé" : "PDF de l'arrêté joint";

        $ancienneAdresse = $federation->email;
        $federation->name = $data['federation_name'];
        $federation->federation_name = $data['federation_name'];
        $federation->arrete_numero = $data['arrete_numero'];
        $federation->arrete_date = $data['arrete_date'];
        $federation->email = $data['email'];
        $federation->status = $data['status'];

        if ($data['status'] !== 'rejected') {
            $federation->rejection_reason = null;
        }

        $modifications = ActivityLog::modifications($federation, ['federation_name' => 'Dénomination', 'arrete_numero' => "Numéro de l'arrêté", 'arrete_date' => "Date de l'arrêté", 'email' => 'E-mail', 'status' => 'Statut']);
        $federation->save();
        if ($ancienArrete) {
            Storage::disk('local')->delete($ancienArrete);
        }
        // Adresse de connexion changée : c'est aussi l'adresse où part le lien « Mot de passe oublié ? ».
        // Tracé au journal de sécurité pour qu'un détournement du compte se voie.
        if ($ancienneAdresse !== $federation->email) {
            \App\Support\JournalSecurite::enregistrer('adresse_connexion_modifiee', 'avertissement',
                "Adresse de connexion de {$federation->federation_name} changée par {$request->user()->name} : {$ancienneAdresse} → {$federation->email}",
                $request->user(), ['compte_id' => $federation->id, 'avant' => $ancienneAdresse, 'apres' => $federation->email]);
        }

        if (! empty($changes)) {
            ActivityLog::record(
                'updated',
                "a modifié le compte de {$federation->federation_name} (" . implode(', ', $changes) . ')',
                $federation->id,
                $federation->federation_name,
                sujet: $federation,
                details: ['modifications' => $modifications]
            );
        }

        return back()->with('status', "Le compte de {$federation->federation_name} a été mis à jour.");
    }

    public function destroy(User $federation)
    {
        abort_unless($federation->role === 'federation', 404);

        $name = $federation->federation_name;
        $id = $federation->id;
        $federation->delete();
        if ($federation->arrete_fichier) {
            Storage::disk('local')->delete($federation->arrete_fichier);
        }

        ActivityLog::record('deleted', "a supprimé le compte de {$name}", $id, $name, sujet: $federation);

        return redirect()->to(role_route('federations.index'))->with('status', "Le compte de {$name} a été supprimé.");
    }
}
