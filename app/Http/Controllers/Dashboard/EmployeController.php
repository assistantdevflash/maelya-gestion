<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\FragmentEmployes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

class EmployeController extends Controller
{
    public function index()
    {
        return view('dashboard.employes.index', FragmentEmployes::donnees());
    }

    public function create()
    {
        return view('dashboard.employes.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'prenom' => ['required', 'string', 'max:50'],
            'nom_famille' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'unique:users,email'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Rules\Password::min(8)],
            'role' => ['nullable', 'in:employe,gerant,admin'],
        ]);

        // Vérifier la limite d'employés selon le plan (employés + gérants)
        $user = Auth::user();
        $institutId = $user->currentInstitutId();
        $abonnement = $user->abonnementActif;
        if ($abonnement && $abonnement->plan && $abonnement->plan->max_employes !== null) {
            $nbEmployes = User::where('institut_id', $institutId)->whereIn('role', ['employe', 'gerant', 'admin'])->where('id', '!=', $user->id)->count();
            if ($nbEmployes >= $abonnement->plan->max_employes) {
                $refus = 'Limite atteinte : votre plan autorise ' . \App\Helpers\TexteHelper::pluriel($abonnement->plan->max_employes, 'employé', 'employés') . '. Passez au plan supérieur.';

                return $request->expectsJson() ? FragmentEmployes::refus($refus) : back()->with('error', $refus);
            }
        }

        $employe = User::create([
            'institut_id' => $institutId,
            'prenom' => $request->prenom,
            'nom_famille' => $request->nom_famille,
            'name' => $request->prenom . ' ' . $request->nom_famille,
            'email' => $request->email,
            'telephone' => $request->telephone,
            'password' => Hash::make($request->password),
            'role' => $request->role ?: 'employe',
            'actif' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json(FragmentEmployes::charge('Compte employé créé.', $employe->id, 'nouvelle'));
        }

        return redirect()->route('dashboard.employes.index')
            ->with('success', 'Compte employé créé.');
    }

    public function edit(User $employe)
    {
        return view('dashboard.employes.edit', compact('employe'));
    }

    public function update(Request $request, User $employe)
    {
        $request->validate([
            'prenom' => ['required', 'string', 'max:50'],
            'nom_famille' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'unique:users,email,' . $employe->id],
            'telephone' => ['nullable', 'string', 'max:30'],
            'role' => ['nullable', 'in:employe,gerant,admin'],
        ]);

        $employe->update([
            'prenom' => $request->prenom,
            'nom_famille' => $request->nom_famille,
            'name' => $request->prenom . ' ' . $request->nom_famille,
            'email' => $request->email,
            'telephone' => $request->telephone,
            'role' => $request->role ?: $employe->role,
        ]);

        if ($request->expectsJson()) {
            return response()->json(FragmentEmployes::charge('Employé mis à jour.', $employe->id));
        }

        return redirect()->route('dashboard.employes.index')
            ->with('success', 'Employé mis à jour.');
    }

    public function destroy(Request $request, User $employe)
    {
        $employe->delete();

        if ($request->expectsJson()) {
            return response()->json(FragmentEmployes::charge('Compte employé supprimé.'));
        }

        return redirect()->route('dashboard.employes.index')
            ->with('success', 'Compte employé supprimé.');
    }

    public function toggle(Request $request, User $employe)
    {
        $employe->update(['actif' => !$employe->actif]);
        $message = $employe->actif ? 'Compte activé.' : 'Compte désactivé.';

        if ($request->expectsJson()) {
            return response()->json(FragmentEmployes::charge($message, $employe->id));
        }

        return back()->with('success', $message);
    }

    /**
     * Réactive un employé mis en sommeil, si le quota du plan le permet.
     */
    public function reactiver(User $employe)
    {
        $user = Auth::user();

        abort_unless($user->isAdmin(), 403, 'Accès refusé.');

        $ok = app(\App\Services\PlanLimitesService::class)->reactiverEmploye($employe, $user);

        if (!$ok) {
            return back()->with('error', 'Votre plan ne permet pas de réactiver cet employé. '
                . 'Passez à un plan supérieur pour augmenter votre quota.');
        }

        return back()->with('success', "Le compte de {$employe->nom_complet} est de nouveau actif.");
    }
}
