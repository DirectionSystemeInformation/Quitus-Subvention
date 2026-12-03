<?php

namespace App\Http\Controllers;

use App\Support\Avis;
use App\Models\ActivityLog;
use App\Models\FederationActivity;
use App\Support\ActivityCanvasStructure;
use App\Models\BudgetLine;
use App\Support\Delais;
use App\Support\PeriodeSaisie;
use App\Support\ProgrammeAJustifier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ActivityController extends Controller
{
    /** Champs dont les modifications sont tracées (valeurs avant / après). */
    private const CHAMPS_SUIVIS = [
        'designation' => 'Désignation', 'montant' => 'Montant', 'contribution_partenaires' => 'Contribution des partenaires',
        'date_debut' => 'Date de début', 'date_fin' => 'Date de fin', 'observations' => 'Observations',
    ];

    public function index(Request $request)
    {
        $year = $request->query('annee');
        $search = mb_substr(trim((string) $request->query('q')), 0, 150);
        $status = in_array($request->query('statut'), ['a_faire', 'en_examen', 'brouillon', 'soumis', 'valide', 'rejete'], true) ? $request->query('statut') : 'tous';

        // « À faire » : ce qui attend la fédération (brouillon, rejet à corriger,
        // activité soumise que la DGF ne peut pas examiner faute de justificatif).
        $aFaire = fn ($query) => $query->where(fn ($q) => $q
            ->whereIn('status', ['brouillon', 'rejete'])
            ->orWhere(fn ($soumis) => $soumis->where('status', 'soumis')->doesntHave('documents')));
        $enExamen = fn ($query) => $query->where('status', 'soumis')->has('documents');

        $query = Auth::user()->activities()
            ->when($year, fn ($q) => $q->where('year', $year))
            ->when($search !== '', fn ($q) => $q->where('designation', 'like', '%'.$search.'%'));
        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $counts = array_replace(['brouillon' => 0, 'soumis' => 0, 'valide' => 0, 'rejete' => 0], $counts);
        $counts['total'] = array_sum($counts);
        $counts['a_faire'] = (clone $query)->where($aFaire)->count();
        $counts['en_examen'] = (clone $query)->where($enExamen)->count();
        $montantValide = (float) (clone $query)->where('status', 'valide')->sum('montant');

        $activities = $query->withCount('documents')
            ->when($status === 'a_faire', $aFaire)
            ->when($status === 'en_examen', $enExamen)
            ->when(in_array($status, ['brouillon', 'soumis', 'valide', 'rejete'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('year')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)->withQueryString();

        // Programmes réaménagés à justifier (quitus délivré ; dépôt jusqu'au délai du quitus).
        $programmes = ProgrammeAJustifier::aJustifier(Auth::user());
        $programmes->each(fn ($programme) => $programme->lignes->each(fn ($ligne) => $ligne->justification?->loadCount('documents')));

        $availableYears = Auth::user()->activities()
            ->select('year')->distinct()->orderByDesc('year')->pluck('year');

        return view('activities.index', compact('activities', 'availableYears', 'year', 'search', 'status', 'counts', 'programmes', 'montantValide'));
    }

    public function create(Request $request)
    {
        // On ne justifie qu'une activité du programme réaménagé (quitus délivré). Le délai
        // court à partir de la fin réelle déclarée : il est contrôlé à la transmission.
        $trouve = ProgrammeAJustifier::trouver(Auth::user(), $request->query('ligne'));

        if (! $trouve) {
            return redirect()->route('activities.index')
                ->withErrors(['ligne' => 'Choisissez, dans votre programme réaménagé, l’activité à justifier.']);
        }
        [$programme, $ligne] = $trouve;
        if ($ligne->justification) {
            return redirect()->route('activities.show', $ligne->justification);
        }

        return view('activities.create', [
            'activity' => new FederationActivity(),
            'programme' => $programme,
            'ligne' => $ligne,
            'year' => $programme->annee,
        ]);
    }

    public function store(Request $request)
    {
        $trouve = ProgrammeAJustifier::trouver(Auth::user(), $request->input('programme_line_id'));

        if (! $trouve) {
            return redirect()->route('activities.index')
                ->withErrors(['ligne' => 'Cette activité ne fait pas partie d’un programme réaménagé à justifier.']);
        }
        [$programme, $ligne] = $trouve;
        if ($ligne->justification) {
            return redirect()->route('activities.show', $ligne->justification)
                ->withErrors(['ligne' => 'Cette activité du programme est déjà justifiée.']);
        }

        $data = $this->validateActivity($request) + $this->depuisLigne($ligne);
        if ($refus = $this->horsDelai($request, $programme, $data['date_fin'])) {
            return $refus;
        }
        $data += $this->resolveStatusData($request, new FederationActivity());

        $activity = Auth::user()->activities()->create($data);

        $this->storeDocuments($request, $activity);

        if ($activity->status === 'soumis') {
            ActivityLog::record(
                'created',
                "a soumis l'activité « {$activity->designation} » ({$activity->year}) pour vérification",
                $activity->id,
                Auth::user()->federation_name,
                sujet: $activity
            );
            Avis::justificationTransmise($activity);

            return redirect()->route('activities.show', $activity)->with('status', 'Activité soumise pour vérification.');
        }

        ActivityLog::tracer('created', "a déclaré l'activité « {$activity->designation} » ({$activity->year}) en brouillon", $activity, Auth::user()->federation_name);

        return redirect()->route('activities.show', $activity)->with('status', 'Activité enregistrée en brouillon.');
    }

    public function show(FederationActivity $activity)
    {
        abort_unless($activity->user_id === Auth::id(), 403);

        $activity->load('documents', 'programmeLine');
        $depot = $this->etatDepot($activity);

        return view('activities.show', compact('activity', 'depot'));
    }

    public function edit(FederationActivity $activity)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($activity->status !== 'valide', 403);
        if ($refus = $this->depotFerme($activity)) {
            return $refus;
        }

        if ($refus = $this->horsProgramme($activity)) {
            return $refus;
        }

        [$programme, $ligne] = ProgrammeAJustifier::trouver(Auth::user(), $activity->programme_line_id);
        $activity->load('documents');

        return view('activities.create', [
            'activity' => $activity,
            'programme' => $programme,
            'ligne' => $ligne,
            'year' => $programme->annee,
        ]);
    }

    public function update(Request $request, FederationActivity $activity)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($activity->status !== 'valide', 403);
        if ($refus = $this->depotFerme($activity)) {
            return $refus;
        }

        if ($refus = $this->horsProgramme($activity)) {
            return $refus;
        }

        $wasSubmittable = in_array($activity->status, ['brouillon', 'rejete'], true);

        $data = $this->validateActivity($request);
        [$programme, $ligne] = ProgrammeAJustifier::trouver(Auth::user(), $activity->programme_line_id);
        if (! $programme->transmiseDansLeDelai($ligne) && ($refus = $this->horsDelai($request, $programme, $data['date_fin']))) {
            return $refus;
        }
        $data += $this->resolveStatusData($request, $activity);

        $activity->fill($data);
        $modifications = ActivityLog::modifications($activity, self::CHAMPS_SUIVIS);
        $activity->save();

        $this->storeDocuments($request, $activity);

        if ($modifications) {
            ActivityLog::tracer('updated', "a modifié l'activité « {$activity->designation} » ({$activity->year})", $activity,
                Auth::user()->federation_name, ['modifications' => $modifications]);
        }

        if ($wasSubmittable && $activity->status === 'soumis') {
            ActivityLog::record(
                'created',
                "a soumis l'activité « {$activity->designation} » ({$activity->year}) pour vérification",
                $activity->id,
                Auth::user()->federation_name,
                sujet: $activity
            );
            Avis::justificationTransmise($activity);

            return redirect()->route('activities.show', $activity)->with('status', 'Activité soumise pour vérification.');
        }

        return redirect()->route('activities.show', $activity)->with('status', 'Activité mise à jour.');
    }

    public function addDocument(Request $request, FederationActivity $activity)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($activity->status !== 'valide', 403);
        if ($refus = $this->depotFerme($activity)) {
            return $refus;
        }

        $request->validate([
            'pieces' => ['required', 'array', 'max:10'],
            'pieces.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $this->storeDocuments($request, $activity);

        return redirect()->route('activities.show', $activity)->with('status', 'Pièce justificative ajoutée.');
    }

    public function submit(FederationActivity $activity)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($activity->status !== 'valide', 403);
        if ($refus = $this->depotFerme($activity)) {
            return $refus;
        }

        if ($refus = $this->horsProgramme($activity)) {
            return $refus;
        }
        if ($activity->montant === null) {
            return redirect()->route('activities.edit', $activity)
                ->withErrors(['montant' => 'Indiquez le montant réellement dépensé avant de transmettre l’activité à la DGF.']);
        }
        if (! $activity->date_debut || ! $activity->date_fin) {
            return redirect()->route('activities.edit', $activity)
                ->withErrors(['date_fin' => 'Indiquez la période de réalisation (début et fin) avant de transmettre l’activité à la DGF.']);
        }
        if ($activity->date_fin->gt(today())) {
            return redirect()->route('activities.edit', $activity)
                ->withErrors(['date_fin' => 'L’activité doit être terminée pour être transmise : la date de fin ne peut pas être dans le futur.']);
        }
        [$programme, $ligne] = ProgrammeAJustifier::trouver(Auth::user(), $activity->programme_line_id);
        if (! $programme->transmiseDansLeDelai($ligne) && ! $programme->finDansLeDelai($activity->date_fin)) {
            return redirect()->route('activities.show', $activity)->withErrors(['date_fin' => $programme->messageFerme($activity->date_fin)]);
        }

        $activity->update(['status' => 'soumis', 'rejection_reason' => null, 'submitted_at' => now(), 'first_submitted_at' => $activity->first_submitted_at ?? now()]);

        ActivityLog::record(
            'created',
            "a soumis l'activité « {$activity->designation} » ({$activity->year}) pour vérification",
            $activity->id,
            Auth::user()->federation_name,
            sujet: $activity
        );
        Avis::justificationTransmise($activity);

        return redirect()->route('activities.show', $activity)->with('status', 'Activité soumise pour vérification.');
    }

    public function destroy(FederationActivity $activity)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($activity->status === 'brouillon', 403);

        foreach ($activity->documents as $document) {
            Storage::disk('local')->delete($document->file_path);
        }

        $activity->delete();
        ActivityLog::tracer('deleted', "a supprimé l'activité « {$activity->designation} » ({$activity->year}) en brouillon", $activity, Auth::user()->federation_name);

        return redirect()->route('activities.index')->with('status', 'Activité supprimée.');
    }

    public function downloadDocument(FederationActivity $activity, \App\Models\FederationActivityDocument $document)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($document->federation_activity_id === $activity->id, 404);

        abort_unless(Storage::disk('local')->exists($document->file_path), 404, 'Le fichier demandé est introuvable.');
        ActivityLog::tracer('downloaded', "a téléchargé la pièce « {$document->original_filename} » de l'activité « {$activity->designation} »", $document, Auth::user()->federation_name);

        return Storage::disk('local')->download($document->file_path, $document->original_filename);
    }

    public function viewDocument(FederationActivity $activity, \App\Models\FederationActivityDocument $document)
    {
        abort_unless($activity->user_id === Auth::id(), 403);
        abort_unless($document->federation_activity_id === $activity->id, 404);

        abort_unless(Storage::disk('local')->exists($document->file_path), 404, 'Le fichier demandé est introuvable.');

        return Storage::disk('local')->response($document->file_path, $document->original_filename);
    }

    private function resolveStatusData(Request $request, FederationActivity $activity): array
    {
        $intent = $request->input('intent', 'draft');
        $canSubmit = ! $activity->exists || in_array($activity->status, ['brouillon', 'rejete'], true);

        if ($intent === 'submit' && $canSubmit) {
            return [
                'status' => 'soumis',
                'submitted_at' => now(),
                'first_submitted_at' => $activity->first_submitted_at ?? now(),
                'rejection_reason' => null,
            ];
        }

        if (! $activity->exists) {
            return ['status' => 'brouillon'];
        }

        return [];
    }

    /**
     * La fédération peut-elle encore modifier, compléter ou transmettre cette justification ?
     * Activité du programme : jusqu'au délai du quitus, sauf réouverture par la DSHN
     * (voir ProgrammeAJustifier). Activité antérieure à cette règle : année de l'exercice.
     *
     * @return array{ouvert: bool, champ: string, message: string, titre: string, texte: string}
     */
    private function etatDepot(FederationActivity $activity): array
    {
        if (! $activity->programme_line_id) {
            return [
                'ouvert' => PeriodeSaisie::estOuverte(Auth::user(), PeriodeSaisie::ACTIVITES, $activity->year),
                'champ' => 'year',
                'message' => PeriodeSaisie::messageFerme(PeriodeSaisie::ACTIVITES, $activity->year),
                'titre' => 'Exercice '.$activity->year.' clos',
                'texte' => 'Cette activité ne peut plus être modifiée, complétée ni soumise. Si nécessaire, la DSHN peut rouvrir exceptionnellement cet exercice.',
            ];
        }

        $trouve = ProgrammeAJustifier::trouver(Auth::user(), $activity->programme_line_id);
        if (! $trouve) {
            $message = 'Le programme réaménagé de cette activité n’est plus ouvert à la justification.';

            return ['ouvert' => false, 'champ' => 'ligne', 'message' => $message, 'titre' => 'Justification fermée', 'texte' => $message];
        }

        [$programme, $ligne] = $trouve;
        $limite = $programme->limite($ligne->justification);

        return [
            'ouvert' => $programme->depotOuvert($ligne),
            'champ' => 'ligne',
            'message' => $programme->messageFerme($ligne->justification?->date_fin),
            'titre' => 'Délai de dépôt dépassé',
            'texte' => 'Les justificatifs de cette activité devaient être déposés '.Delais::libelle($programme->jours())
                .($limite ? ', soit au plus tard le '.$limite->format('d/m/Y') : '')
                .'. Seule la DSHN peut rouvrir le dépôt : contactez-la si vous devez encore transmettre cette justification.',
        ];
    }

    /** Transmission demandée pour une activité terminée hors délai (sans réouverture) : refus. */
    private function horsDelai(Request $request, ProgrammeAJustifier $programme, mixed $dateFin)
    {
        if ($request->input('intent') !== 'submit' || ! $dateFin) {
            return null;
        }
        $fin = Carbon::parse($dateFin);
        if ($programme->finDansLeDelai($fin)) {
            return null;
        }

        return back()->withInput()->withErrors(['date_fin' => $programme->messageFerme($fin)]);
    }

    private function depotFerme(FederationActivity $activity)
    {
        $depot = $this->etatDepot($activity);
        if ($depot['ouvert']) {
            return null;
        }

        return redirect()->route('activities.show', $activity)->withErrors([$depot['champ'] => $depot['message']]);
    }

    /**
     * Activités antérieures à la règle « programme réaménagé » : consultables, mais plus
     * modifiables ni transmissibles faute d'activité du programme à laquelle les rattacher.
     */
    private function horsProgramme(FederationActivity $activity)
    {
        if ($activity->programme_line_id) {
            return null;
        }

        return redirect()->route('activities.show', $activity)
            ->withErrors(['ligne' => 'Cette activité n’est rattachée à aucune activité du programme réaménagé : elle ne peut plus être modifiée ni transmise.']);
    }

    /** Identification de l'activité : reprise telle quelle du programme réaménagé. */
    private function depuisLigne(BudgetLine $ligne): array
    {
        return [
            'programme_line_id' => $ligne->id,
            'year' => (int) $ligne->report->year,
            'canvas_sous_axe_id' => $ligne->canvas_sous_axe_id,
            'axe' => $ligne->axe,
            'axe_label' => $ligne->axe_label,
            'sous_axe_code' => $ligne->sous_axe_code,
            'sous_axe_label' => $ligne->sous_axe_label,
            'designation' => $ligne->designation ?: $ligne->sous_axe_label,
        ];
    }

    /** Réalisation de l'activité : montant réellement dépensé (libre), partenaires, dates, observations. */
    private function validateActivity(Request $request): array
    {
        $request->merge([
            'montant' => $request->filled('montant') ? preg_replace('/[^\d.]/', '', $request->input('montant')) : null,
            'contribution_partenaires' => $request->filled('contribution_partenaires') ? \App\Support\Montant::normaliser((string) $request->input('contribution_partenaires')) : null,
        ]);

        $validator = Validator::make($request->all(), [
            'intent' => ['nullable', 'in:draft,submit'],
            'montant' => ['nullable', 'required_if:intent,submit', 'numeric', 'min:0'],
            'contribution_partenaires' => ['nullable', 'numeric', 'min:0'],
            'date_debut' => ['nullable', 'required_if:intent,submit', 'date'],
            'date_fin' => ['nullable', 'required_if:intent,submit', 'date', 'after_or_equal:date_debut'],
            'observations' => ['nullable', 'string', 'max:255'],
        ], [
            'montant.required_if' => 'Indiquez le montant réellement dépensé avant de transmettre l’activité à la DGF.',
            'date_debut.required_if' => 'Indiquez la date de début de réalisation avant de transmettre l’activité.',
            'date_fin.required_if' => 'Indiquez la date de fin de réalisation : le délai de dépôt des justificatifs court à partir de cette date.',
            'date_fin.after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
        ]);

        $validator->after(function ($validator) use ($request) {
            $montant = $request->input('montant');
            $contribution = $request->input('contribution_partenaires');

            if ($montant !== null && $contribution !== null && (float) $contribution > (float) $montant) {
                $validator->errors()->add(
                    'contribution_partenaires',
                    "La contribution des partenaires ne peut pas dépasser le montant total de l'activité."
                );
            }
            // On justifie une activité réalisée : sa fin est passée (ou aujourd'hui).
            if ($request->input('intent') === 'submit' && strtotime((string) $request->input('date_fin')) && Carbon::parse($request->input('date_fin'))->gt(today())) {
                $validator->errors()->add('date_fin', 'L’activité doit être terminée pour être transmise : la date de fin ne peut pas être dans le futur.');
            }
        });

        $data = $validator->validate();

        return [
            'montant' => $data['montant'] ?? null,
            'contribution_partenaires' => $data['contribution_partenaires'] ?? null,
            'date_debut' => $data['date_debut'] ?? null,
            'date_fin' => $data['date_fin'] ?? null,
            'observations' => $data['observations'] ?? null,
        ];
    }

    private function storeDocuments(Request $request, FederationActivity $activity): void
    {
        if (! $request->hasFile('pieces')) {
            return;
        }

        $request->validate([
            'pieces' => ['array', 'max:10'],
            'pieces.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $noms = [];
        foreach ($request->file('pieces') as $file) {
            $path = $file->store("activites/{$activity->id}", 'local');

            // Nom d'origine conservé pour l'affichage seulement : sans chemin, sans caractères de contrôle, longueur bornée.
            $nom = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', basename(str_replace('\\', '/', (string) $file->getClientOriginalName())));
            $activity->documents()->create([
                'file_path' => $path,
                'original_filename' => $noms[] = \Illuminate\Support\Str::limit($nom !== '' ? $nom : 'piece-justificative.'.$file->extension(), 200, ''),
            ]);
        }

        ActivityLog::tracer('created', 'a joint '.count($noms)." pièce(s) justificative(s) à l'activité « {$activity->designation} »",
            $activity, $activity->user?->federation_name, ['pieces' => $noms]);
    }
}
