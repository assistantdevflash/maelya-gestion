<x-dashboard-layout>

<style>
.faq-btn { width:100%; display:flex; align-items:center; gap:12px; padding:16px 20px; text-align:left; transition:background .15s; cursor:pointer; background:transparent; border:none; }
.faq-btn:hover { background:rgba(0,0,0,.03); }
.dark .faq-btn:hover { background:rgba(255,255,255,.04); }
.faq-question { font-weight:600; font-size:.875rem; flex:1; color:#111827; text-align:left; }
.dark .faq-question { color:#f9fafb; }
.faq-answer { padding:4px 20px 20px 52px; font-size:.875rem; line-height:1.7; color:#374151; }
.dark .faq-answer { color:#d1d5db; }
.faq-answer p { margin:0 0 10px; }
.faq-answer ul, .faq-answer ol { margin:6px 0 12px 20px; }
.faq-answer li { margin-bottom:4px; }
.faq-answer strong { color:#111827; font-weight:700; }
.dark .faq-answer strong { color:#f9fafb; }
.faq-answer .tip { background:#f0fdf4; border-left:3px solid #22c55e; padding:8px 12px; border-radius:0 8px 8px 0; margin:8px 0; }
.dark .faq-answer .tip { background:rgba(34,197,94,.1); }
.faq-answer .warn { background:#fffbeb; border-left:3px solid #f59e0b; padding:8px 12px; border-radius:0 8px 8px 0; margin:8px 0; }
.dark .faq-answer .warn { background:rgba(245,158,11,.1); }
.faq-cat-badge { display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; }
@media (max-width:640px) {
    .faq-btn { padding:13px 14px; }
    .faq-question { font-size:.8125rem; }
    .faq-answer { padding:4px 14px 16px 44px; font-size:.8125rem; }
}
</style>

{{-- En-tête --}}
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Aide & FAQ</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">Toutes les réponses à vos questions sur Maëlya Gestion</p>
    </div>
    <a href="{{ route('dashboard.faq.pdf') }}"
       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold text-white shadow-lg transition-opacity hover:opacity-90 flex-shrink-0"
       style="background: linear-gradient(135deg, #9333ea, #ec4899);">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
        </svg>
        Télécharger la documentation PDF
    </a>
</div>

{{-- Barre de recherche --}}
<div class="relative mb-6" x-data="{ q: '' }">
    <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
    </svg>
    <input type="text" x-model="q" @input="filterFaq(q)"
           placeholder="Rechercher dans la FAQ..."
           class="w-full pl-11 pr-4 py-3 rounded-xl border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-400">
</div>


{{-- Stats rapides (toutes calculées : aucun chiffre figé) --}}
@php
    $totalFaqs = \App\Support\Faq::totalQuestions($categories);
@endphp
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
    <div class="card p-4 text-center">
        <p class="text-2xl font-bold text-primary-600 dark:text-primary-400">{{ $totalFaqs }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Questions répondues</p>
    </div>
    <div class="card p-4 text-center">
        <p class="text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ count($categories) }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Catégories</p>
    </div>
    <div class="card p-4 text-center">
        <p class="text-2xl font-bold text-blue-600 dark:text-blue-400">{{ \App\Support\Faq::nbModulesMetier() }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Modules métier</p>
    </div>
    <div class="card p-4 text-center">
        <p class="text-2xl font-bold text-amber-600 dark:text-amber-400">{{ \App\Support\Faq::SUPPORT }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-300 mt-0.5">Support WhatsApp</p>
    </div>
</div>

{{-- FAQ par catégorie --}}
<div class="space-y-5" id="faq-container">
    @foreach($categories as $cat)
    <div class="faq-category" data-cat="{{ $cat['id'] }}">
        {{-- En-tête catégorie --}}
        <div class="flex items-center gap-2 mb-2">
            <div class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0"
                 style="background: {{ $cat['bg'] }}; color: {{ $cat['color'] }};">
                @if(!empty($cat['emoji']))
                <span class="text-base leading-none">{{ $cat['emoji'] }}</span>
                @else
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $cat['icon'] }}"/>
                </svg>
                @endif
            </div>
            <h2 class="font-bold text-gray-900 dark:text-white text-sm tracking-wide">{{ $cat['label'] }}</h2>
            <span class="text-xs text-gray-400">({{ count($cat['faqs']) }} question{{ count($cat['faqs']) > 1 ? 's' : '' }})</span>
        </div>

        {{-- Questions --}}
        <div class="space-y-1.5" x-data="{ open: null }">
            @foreach($cat['faqs'] as $i => $faq)
            <div class="faq-item rounded-xl border border-gray-200 dark:border-white/[0.08] bg-white dark:bg-gray-800/60 overflow-hidden"
                 data-text="{{ strtolower($faq['q']) }} {{ strtolower(strip_tags($faq['a'])) }}">
                <button type="button"
                        class="faq-btn"
                        @click="open = (open === {{ $i }} ? null : {{ $i }})">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold flex-shrink-0"
                          style="background: {{ $cat['bg'] }}; color: {{ $cat['color'] }};">?</span>
                    <span class="faq-question">{{ $faq['q'] }}</span>
                    <svg class="w-4 h-4 flex-shrink-0 transition-transform duration-200"
                         style="color:#9ca3af;"
                         :style="open === {{ $i }} ? 'transform:rotate(180deg)' : ''"
                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>
                <div x-show="open === {{ $i }}" x-collapse>
                    <div class="faq-answer">{!! $faq['a'] !!}</div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endforeach
</div>

{{-- Bloc support --}}
<div class="mt-8 rounded-2xl p-6 text-center" style="background: linear-gradient(135deg, rgba(147,51,234,0.07), rgba(236,72,153,0.07)); border: 1px solid rgba(147,51,234,0.15);">
    <div class="w-12 h-12 rounded-2xl mx-auto mb-3 flex items-center justify-center text-2xl" style="background: linear-gradient(135deg, #9333ea, #ec4899);">
        💬
    </div>
    <h3 class="font-bold text-gray-900 dark:text-white mb-1">Vous n'avez pas trouvé votre réponse ?</h3>
    <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Notre équipe support répond sur WhatsApp en moins de {{ \App\Support\Faq::SUPPORT }}.</p>
    <a href="https://wa.me/2250709874067?text=Bonjour+j%27ai+besoin+d%27aide+avec+Maëlya+Gestion"
       target="_blank" rel="noopener"
       class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-sm font-semibold text-white transition-opacity hover:opacity-90"
       style="background: linear-gradient(135deg, #9333ea, #ec4899);">
        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
            <path d="M20.52 3.48A11.94 11.94 0 0012 0C5.37 0 0 5.37 0 12a11.93 11.93 0 001.64 6.06L0 24l6.18-1.62A11.93 11.93 0 0012 24c6.63 0 12-5.37 12-12 0-3.2-1.25-6.21-3.48-8.52z"/>
        </svg>
        Contacter le support WhatsApp
    </a>
</div>

<p class="mt-6 text-center text-xs text-gray-400 dark:text-gray-600 pb-safe">
    Maëlya Gestion · maelyagestion.com · Documentation {{ \App\Support\Faq::VERSION }} — {{ \App\Support\Faq::DATE }} · {{ $totalFaqs }} questions
</p>

<script>
function filterFaq(q) {
    const query = q.toLowerCase().trim();
    document.querySelectorAll('.faq-item').forEach(function(item) {
        const text = item.dataset.text || '';
        const visible = !query || text.includes(query);
        item.style.display = visible ? '' : 'none';
    });
    document.querySelectorAll('.faq-category').forEach(function(cat) {
        const hasVisible = Array.from(cat.querySelectorAll('.faq-item')).some(i => i.style.display !== 'none');
        cat.style.display = hasVisible ? '' : 'none';
    });
}
</script>

</x-dashboard-layout>
