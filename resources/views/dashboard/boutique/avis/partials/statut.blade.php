@php
    $classes = [
        'en_attente' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        'publie'     => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        'refuse'     => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    ];
    $libelles = ['en_attente' => 'En attente', 'publie' => 'Publié', 'refuse' => 'Refusé'];
@endphp
<span class="inline-block px-2.5 py-1 text-xs font-semibold rounded-lg {{ $classes[$statut] ?? 'bg-gray-100 text-gray-700' }}">
    {{ $libelles[$statut] ?? $statut }}
</span>
