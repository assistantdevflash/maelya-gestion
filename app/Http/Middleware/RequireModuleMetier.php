<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restreint l'accès à un module métier (pressing, …).
 *
 * À la différence du middleware `feature` (qui dépend du plan et redirige vers
 * l'upgrade), un module dépend du type d'établissement : un salon de coiffure
 * qui tenterait d'ouvrir une route pressing reçoit un 404, pas une offre de
 * mise à niveau.
 */
class RequireModuleMetier
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $config = config('modules-metier.'.$module);

        if (! is_array($config) || ! ($config['actif'] ?? false)) {
            abort(404);
        }

        if (! $user->aModule($module)) {
            abort(404);
        }

        // Feature optionnelle pour les fonctions avancées du module.
        $feature = $config['feature'] ?? null;

        if ($feature && ! $user->aFonctionnalite($feature)) {
            if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Cette fonctionnalité nécessite un plan supérieur.',
                        'feature' => $feature,
                    ], 403);
                }

                return back()->with('error', 'Cette fonctionnalité nécessite un plan supérieur.');
            }

            return redirect()->route('abonnement.upgrade', ['feature' => $feature]);
        }

        return $next($request);
    }
}
