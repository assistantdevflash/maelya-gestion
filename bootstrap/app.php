<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Performance optimization middleware
        $middleware->append(\App\Http\Middleware\OptimizePerformance::class);

        // Exclure les webhooks de la vérification CSRF
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);

        $middleware->alias([
            'abonnement.actif' => \App\Http\Middleware\AbonnementActif::class,
            'role'             => \App\Http\Middleware\CheckRole::class,
            'feature'          => \App\Http\Middleware\RequireFeature::class,
            'module'           => \App\Http\Middleware\RequireModuleMetier::class,
            'email.verifie'    => \App\Http\Middleware\EnsureEmailVerifie::class,
            'compte.actif'     => \App\Http\Middleware\CompteActif::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
