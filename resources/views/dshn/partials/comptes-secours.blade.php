{{-- Accès de secours (super administrateur) : débloquer le compte d'un administrateur métier. --}}
@if ($secours = session('secours'))
    <div class="notice notice-success" role="status">
        <strong>Compte de {{ $secours['nom'] }} débloqué.</strong> Mot de passe temporaire, affiché une seule fois :
        <br><code class="secours-mdp">{{ $secours['mot_de_passe'] }}</code>
        <br>Transmettez-le à la personne par un moyen sûr. Elle devra choisir son propre mot de passe à sa prochaine connexion.
    </div>
@endif

@php($administrateurs = $users->filter->isAdminMetier())
@if ($administrateurs->isNotEmpty())
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header"><h2 class="card-title">Accès de secours des administrateurs</h2></div>
        <p class="form-hint" style="margin: 0 0 12px;">Si un administrateur ne peut plus se connecter (mot de passe oublié, compte désactivé),
            « Débloquer » réactive son compte, ferme ses sessions ouvertes et lui attribue un mot de passe temporaire.</p>
        <div class="table-responsive">
            <table class="market-table">
                <thead><tr><th>Nom</th><th>E-mail</th><th>État</th><th></th></tr></thead>
                <tbody>
                    @foreach ($administrateurs as $user)
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>{{ $user->isActive() ? 'Actif' : 'Désactivé' }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.users.secours', $user) }}" data-confirm="Débloquer le compte de {{ $user->name }} et lui attribuer un mot de passe temporaire ?">
                                    @csrf
                                    <button type="submit" class="btn">Débloquer</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
