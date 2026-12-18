<?php

namespace App\Support;

use App\Models\Depense;
use Illuminate\Support\Facades\Auth;

/**
 * Réponse AJAX de la page « Dépenses » : la liste et le total sont re-rendus,
 * les modales d'ajout / d'édition se referment sur `maelya-ajax-succes`.
 */
class FragmentDepenses
{
    /** @return array<string, mixed> */
    public static function donnees(): array
    {
        $user = Auth::user();

        $depenses = Depense::orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->when($user->isEmploye(), fn ($q) => $q->where('user_id', $user->id))
            ->paginate(30);

        $totalPeriode = Depense::when($user->isEmploye(), fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('date', '>=', now()->startOfYear())
            ->sum('montant');

        return compact('depenses', 'totalPeriode');
    }

    /** @return array<string, mixed> */
    public static function charge(string $message, ?string $cible = null, string $etat = 'modifiee'): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.finances._depenses', self::donnees())->render(),
            'cible' => $cible ? ['type' => 'depense', 'id' => $cible, 'etat' => $etat] : null,
        ];
    }
}
