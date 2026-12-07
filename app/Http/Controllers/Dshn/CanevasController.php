<?php

namespace App\Http\Controllers\Dshn;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CanvasAxe;
use App\Models\CanvasSousAxe;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CanevasController extends Controller
{
    private const CHAMPS = ['code' => 'Code', 'label' => 'Libellé'];

    public function index()
    {
        $axes = CanvasAxe::with('sousAxes')->orderBy('sort_order')->get();

        return view('dshn.canevas', compact('axes'));
    }

    public function storeAxe(Request $request)
    {
        $data = $this->valider($request, 'canvas_axes');

        $axe = CanvasAxe::create([
            'code' => $data['code'],
            'label' => $data['label'],
            'sort_order' => CanvasAxe::max('sort_order') + 1,
        ]);

        ActivityLog::record('created', "a ajouté l'axe {$axe->code} « {$axe->label} » au canevas des activités", $axe->id, 'Canevas des activités');

        return back()->withFragment('axe-'.$axe->id)->with('status', 'Axe ajouté.');
    }

    public function updateAxe(Request $request, CanvasAxe $axe)
    {
        $data = $this->valider($request, 'canvas_axes', $axe->id);

        $axe->fill($data);
        $modifications = ActivityLog::modifications($axe, self::CHAMPS);
        $axe->save();

        if ($modifications) {
            ActivityLog::record('updated', "a modifié l'axe {$axe->code} « {$axe->label} » du canevas des activités", $axe->id, 'Canevas des activités',
                details: ['modifications' => $modifications]);
        }

        return back()->withFragment('axe-'.$axe->id)->with('status', 'Axe mis à jour.');
    }

    public function destroyAxe(CanvasAxe $axe)
    {
        $axe->delete();

        ActivityLog::record('deleted', "a supprimé l'axe {$axe->code} « {$axe->label} » du canevas des activités", $axe->id, 'Canevas des activités');

        return back()->with('status', 'Axe supprimé. Les rapports déjà soumis conservent leurs données.');
    }

    public function storeSousAxe(Request $request, CanvasAxe $axe)
    {
        $data = $this->valider($request, 'canvas_sous_axes');

        $sousAxe = $axe->sousAxes()->create([
            'code' => $data['code'],
            'label' => $data['label'],
            'lignes_count' => 1,
            'sort_order' => $axe->sousAxes()->max('sort_order') + 1,
        ]);

        ActivityLog::record('created', "a ajouté le sous-axe {$sousAxe->code} « {$sousAxe->label} » à l'axe {$axe->code} du canevas des activités", $sousAxe->id, 'Canevas des activités');

        return back()->withFragment('sous-axe-'.$sousAxe->id)->with('status', 'Sous-axe ajouté.');
    }

    public function updateSousAxe(Request $request, CanvasSousAxe $sousAxe)
    {
        $data = $this->valider($request, 'canvas_sous_axes', $sousAxe->id);

        $sousAxe->fill($data);
        $modifications = ActivityLog::modifications($sousAxe, self::CHAMPS);
        $sousAxe->save();

        if ($modifications) {
            ActivityLog::record('updated', "a modifié le sous-axe {$sousAxe->code} « {$sousAxe->label} » du canevas des activités", $sousAxe->id, 'Canevas des activités',
                details: ['modifications' => $modifications]);
        }

        return back()->withFragment('sous-axe-'.$sousAxe->id)->with('status', 'Sous-axe mis à jour.');
    }

    public function destroySousAxe(CanvasSousAxe $sousAxe)
    {
        $sousAxe->delete();

        ActivityLog::record('deleted', "a supprimé le sous-axe {$sousAxe->code} « {$sousAxe->label} » du canevas des activités", $sousAxe->id, 'Canevas des activités');

        return back()->withFragment('axe-'.$sousAxe->canvas_axe_id)->with('status', 'Sous-axe supprimé. Les rapports déjà soumis conservent leurs données.');
    }

    /**
     * Code et libellé d'un axe ou d'un sous-axe. Le code est unique dans tout le canevas
     * (les lignes budgétaires sont repérées par « code du sous-axe | numéro de ligne »).
     */
    private function valider(Request $request, string $table, ?int $ignorer = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique($table, 'code')->ignore($ignorer)],
            'label' => ['required', 'string', 'max:255'],
        ], [
            'code.unique' => 'Le code :input est déjà utilisé dans le canevas.',
        ]);
    }
}
