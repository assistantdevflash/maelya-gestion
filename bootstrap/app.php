<?php

use App\Http\Middleware\AbonnementActif;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\CompteActif;
use App\Http\Middleware\EnsureEmailVerifie;
use App\Http\Middleware\OptimizePerformance;
use App\Http\Middleware\RequireFeature;
use App\Http\Middleware\RequireModuleMetier;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Performance optimization middleware
        $middleware->append(OptimizePerformance::class);

        // Exclure les webhooks de la vérification CSRF
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);

        $middleware->alias([
            'abonnement.actif' => AbonnementActif::class,
            'role' => CheckRole::class,
            'feature' => RequireFeature::class,
            'module' => RequireModuleMetier::class,
            'email.verifie' => EnsureEmailVerifie::class,
            'compte.actif' => CompteActif::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Après un changement d'établissement (sélecteur de la sidebar), la page
        // en cours peut ne plus exister : module métier non disponible dans le
        // nouvel établissement, enregistrement rattaché à l'ancien, etc. Dans ce
        // cas on ramène l'utilisateur au tableau de bord plutôt que sur un 404.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 404 || ! $request->isMethod('GET') || $request->expectsJson()) {
                return $response;
            }

            if (! $request->hasSession() || ! $request->session()->has('institut_switch')) {
                return $response;
            }

            $etablissement = $request->session()->get('institut_switch');

            return redirect()
                ->route('dashboard.index')
                ->with('warning', "Vous êtes maintenant sur « {$etablissement} », où la page demandée n'existe pas. Vous avez été redirigé vers le tableau de bord.");
        });
    })->create();
