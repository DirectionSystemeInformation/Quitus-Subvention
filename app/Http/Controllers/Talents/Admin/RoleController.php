<?php

namespace App\Http\Controllers\Talents\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Matrice rôles × permissions : chaque acteur (Ministère, fédération, DTN, médecin...) est paramétrable.
 */
class RoleController extends Controller implements HasMiddleware
{
    /**
     * Rôles attribués automatiquement depuis Quitus, non modifiables ici ni attribuables à un compte :
     * Administrateur (toutes les permissions) et Support technique (super administrateur de la
     * plateforme, consultation seule). Ils n'apparaissent pas dans l'écran « Rôles & permissions ».
     */
    public const PROTEGES = ['Administrateur', 'Support technique'];

    public static function middleware(): array
    {
        return [new Middleware('can:roles.gerer')];
    }

    public function index(Request $request)
    {
        // Rôles attribués automatiquement depuis Quitus (administrateur, super administrateur) : hors de cet écran.
        $roles = Role::with('permissions')->withCount('users')->whereNotIn('name', self::PROTEGES)->orderBy('id')->get();

        return view('suivi.admin.roles', [
            'roles' => $roles,
            'role' => $roles->firstWhere('id', $request->integer('role')) ?? $roles->first(),
            'modules' => config('talents.modules'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'max:100', Rule::unique('talent_roles', 'name'), Rule::notIn(self::PROTEGES)],
            'copie_de' => ['nullable', Rule::exists('talent_roles', 'id')->whereNotIn('name', self::PROTEGES)]]);
        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        if (! empty($data['copie_de'])) {
            $role->syncPermissions(Role::findById($data['copie_de'])->permissions);
        }

        return redirect()->route('suivi.roles.index', ['role' => $role->id])->with('succes', 'Rôle créé.');
    }

    public function update(Request $request, Role $role)
    {
        abort_if(in_array($role->name, self::PROTEGES, true), 422, 'Ce rôle est protégé : ses permissions ne se modifient pas.');
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('talent_permissions', 'name')],
        ]);
        $permissions = Permission::whereIn('name', $data['permissions'] ?? [])->get();
        $avant = $role->permissions->pluck('name')->sort()->values()->all();
        $role->syncPermissions($permissions);
        \App\Support\JournalSecurite::enregistrer('droits_modifies', 'critique', "Permissions du rôle « {$role->name} » modifiées", $request->user(), ['ajoutees' => array_values(array_diff($permissions->pluck('name')->all(), $avant)), 'retirees' => array_values(array_diff($avant, $permissions->pluck('name')->all()))]);

        return back()->with('succes', "Permissions du rôle « {$role->name} » enregistrées.");
    }

    public function destroy(Role $role)
    {
        abort_if(in_array($role->name, self::PROTEGES, true) || $role->users()->exists(), 422, 'Rôle protégé ou encore attribué.');
        $role->delete();

        return redirect()->route('suivi.roles.index')->with('succes', 'Rôle supprimé.');
    }
}
