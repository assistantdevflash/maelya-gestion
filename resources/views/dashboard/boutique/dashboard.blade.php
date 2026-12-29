<x-dashboard-layout>
<div class="space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-3xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Tableau de bord boutique</h1>
            <p class="text-gray-500 dark:text-slate-400 mt-2">Vue d'ensemble de votre boutique en ligne</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('dashboard.boutique.commandes.index') }}" class="btn-outline">Commandes</a>
            <a href="{{ route('dashboard.boutique.commandes.kanban') }}" class="btn-outline">Kanban</a>
            <a href="{{ route('dashboard.boutique.commandes.tournee') }}" class="btn-outline">Tournée</a>
        </div>
    </div>

    {{-- Indicateurs --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="card"><div class="card-body">
            <p class="text-sm text-gray-500 dark:text-slate-400">CA encaissé aujourd'hui</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($caJour, 0, ',', ' ') }} F</p>
        </div></div>
        <div class="card"><div class="card-body">
            <p class="text-sm text-gray-500 dark:text-slate-400">CA 7 jours</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($ca7Jours, 0, ',', ' ') }} F</p>
        </div></div>
        <div class="card"><div class="card-body">
            <p class="text-sm text-gray-500 dark:text-slate-400">CA du mois</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($caMois, 0, ',', ' ') }} F</p>
        </div></div>
        <div class="card"><div class="card-body">
            <p class="text-sm text-gray-500 dark:text-slate-400">Panier moyen</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($panierMoyen, 0, ',', ' ') }} F</p>
            <p class="text-xs text-gray-400 mt-1">{{ $nbPayees }} commande(s) payée(s) · {{ $tauxAcceptation }} % acceptées</p>
        </div></div>
    </div>

    {{-- Files d'attente --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('dashboard.boutique.commandes.index', ['statut' => 'nouvelle']) }}" class="card hover:border-primary-300 transition">
            <div class="card-body flex items-center justify-between">
                <span class="text-sm font-medium text-gray-700 dark:text-slate-200">À accepter</span>
                <span class="text-xl font-bold text-primary-600">{{ $nouvelles }}</span>
            </div>
        </a>
        <a href="{{ route('dashboard.boutique.commandes.tournee') }}" class="card hover:border-primary-300 transition">
            <div class="card-body flex items-center justify-between">
                <span class="text-sm font-medium text-gray-700 dark:text-slate-200">À livrer aujourd'hui</span>
                <span class="text-xl font-bold text-primary-600">{{ $aLivrerAujourdhui }}</span>
            </div>
        </a>
        <a href="{{ route('dashboard.boutique.avis.index') }}" class="card hover:border-amber-300 transition">
            <div class="card-body flex items-center justify-between">
                <span class="text-sm font-medium text-gray-700 dark:text-slate-200">Avis à modérer</span>
                <span class="text-xl font-bold text-amber-600">{{ $avisEnAttente }}</span>
            </div>
        </a>
        <div class="card">
            <div class="card-body flex items-center justify-between">
                <span class="text-sm font-medium text-gray-700 dark:text-slate-200">Alertes stock en attente</span>
                <span class="text-xl font-bold text-gray-700 dark:text-slate-200">{{ $alertesStock }}</span>
            </div>
        </div>
    </div>

    {{-- Alertes opérationnelles --}}
    @if($enRetard > 0 || $ruptures > 0 || $stockBas > 0)
    <div class="card">
        <div class="card-header"><h2 class="text-lg font-semibold text-gray-900 dark:text-white">À surveiller</h2></div>
        <div class="card-body flex flex-wrap gap-3 text-sm">
            @if($enRetard > 0)
            <span class="px-3 py-1.5 rounded-lg bg-red-50 text-red-700 font-semibold">{{ $enRetard }} commande(s) en retard</span>
            @endif
            @if($ruptures > 0)
            <span class="px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 font-semibold">{{ $ruptures }} produit(s) en rupture</span>
            @endif
            @if($stockBas > 0)
            <span class="px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 font-semibold">{{ $stockBas }} produit(s) en stock bas</span>
            @endif
        </div>
    </div>
    @endif

    {{-- Courbe CA 14 jours --}}
    <div class="card">
        <div class="card-header"><h2 class="text-lg font-semibold text-gray-900 dark:text-white">Chiffre d'affaires encaissé (14 jours)</h2></div>
        <div class="card-body">
            <canvas id="caChart" height="90"></canvas>
        </div>
    </div>

    {{-- Top produits --}}
    <div class="card">
        <div class="card-header"><h2 class="text-lg font-semibold text-gray-900 dark:text-white">Meilleures ventes</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-700">
                <thead class="bg-gray-50 dark:bg-slate-800">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 dark:text-slate-400 uppercase">Produit</th>
                        <th class="px-6 py-3 text-right text-xs font-semibold text-gray-600 dark:text-slate-400 uppercase">Quantité</th>
                        <th class="px-6 py-3 text-right text-xs font-semibold text-gray-600 dark:text-slate-400 uppercase">Chiffre d'affaires</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($topProduits as $ligne)
                    <tr>
                        <td class="px-6 py-3 text-sm text-gray-900 dark:text-white">{{ $ligne->nom }}</td>
                        <td class="px-6 py-3 text-right text-sm font-semibold">{{ (int) $ligne->quantite }}</td>
                        <td class="px-6 py-3 text-right text-sm">{{ number_format((float) $ligne->ca, 0, ',', ' ') }} F</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-6 py-6 text-center text-sm text-gray-500">Aucune vente livrée pour le moment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<x-slot:scripts>
    <script type="application/json" id="caChartData">@json($chartData)</script>
    @vite('resources/js/chart-dashboard.js')
</x-slot:scripts>
</x-dashboard-layout>
