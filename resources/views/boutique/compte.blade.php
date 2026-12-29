@extends('boutique.layouts.app')

@section('title', 'Mon compte — ' . $institut->nom)
@section('sans_confiance')
@endsection

@section('content')
<main class="container mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="max-w-3xl mx-auto space-y-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Mon compte</h1>

        @if(session('success'))
        <p class="text-sm font-medium text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 rounded-xl px-4 py-3">
            {{ session('success') }}
        </p>
        @endif

        @if($client)
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-5 space-y-2">
                <p class="font-semibold text-gray-900 dark:text-white">{{ $client->prenom }} {{ $client->nom }}</p>
                <p class="text-sm text-gray-500 dark:text-slate-400">{{ $client->email ?: $client->telephone }}</p>
                <p class="text-sm text-gray-600 dark:text-slate-300">
                    {{ \App\Helpers\TexteHelper::pluriel((int) $client->points_fidelite, 'point de fidélité', 'points de fidélité') }}
                </p>
                <form method="POST" action="{{ route('shop.compte.deconnexion', $institut->slug) }}" class="pt-2">
                    @csrf
                    <button type="submit" class="text-sm font-semibold text-gray-500 underline">Se déconnecter</button>
                </form>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-5">
                <h2 class="font-semibold text-gray-900 dark:text-white mb-3">Mes commandes</h2>
                @forelse($commandes as $commande)
                <div class="flex items-center justify-between py-2 border-b border-gray-100 dark:border-slate-700 last:border-0">
                    <div>
                        <p class="font-mono text-sm text-gray-700 dark:text-slate-200">{{ $commande->numero }}</p>
                        <p class="text-xs text-gray-400">{{ $commande->created_at->format('d/m/Y') }} · {{ $commande->libelleModeReception() }}</p>
                    </div>
                    <a href="{{ \Illuminate\Support\Facades\URL::signedRoute('shop.suivi', ['slug' => $institut->slug, 'numero' => $commande->numero]) }}"
                       class="text-sm font-semibold boutique-accent underline">Suivre</a>
                </div>
                @empty
                <p class="text-sm text-gray-500 dark:text-slate-400">Aucune commande pour le moment.</p>
                @endforelse
            </div>
        @else
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-5 space-y-3">
                <p class="text-sm text-gray-600 dark:text-slate-300">
                    Saisissez votre e-mail : recevez un lien de connexion valable 30 minutes. Aucun mot de passe n'est nécessaire.
                </p>
                <form method="POST" action="{{ route('shop.compte.lien', $institut->slug) }}" class="flex flex-col sm:flex-row gap-2">
                    @csrf
                    <input type="email" name="email" required placeholder="vous@exemple.com"
                           class="form-input flex-1" aria-label="Votre e-mail">
                    <button type="submit" class="boutique-btn px-5 py-3 rounded-xl font-semibold shadow-sm">Recevoir mon lien</button>
                </form>
                @error('email')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        @endif

        <div class="text-sm">
            <a href="{{ route('shop.commandes.form', $institut->slug) }}" class="underline text-gray-500">Retrouver mes commandes sans compte</a>
        </div>
    </div>
</main>
@endsection
