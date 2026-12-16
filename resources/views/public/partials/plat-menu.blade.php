{{-- Ligne d'un plat sur la fiche de menu publique (§3.12 / §3.13).
     Attend $plat (une prestation active de la carte), et éventuellement
     $categorie (nom de la section) pour l'afficher en tout petit sous le nom —
     cas du bloc « Menu du jour », hors section. --}}
<article class="flex items-start gap-4 px-4 py-4">
    @if($plat->photo)
        <img src="{{ \App\Services\ImageVariants::url($plat->photo, 'thumb') }}"
             @if($srcset = \App\Services\ImageVariants::srcset($plat->photo)) srcset="{{ $srcset }}" @endif
             sizes="64px"
             width="64" height="64"
             alt="{{ $plat->nom }}"
             class="w-16 h-16 rounded-xl object-cover flex-shrink-0 bg-gray-100"
             loading="lazy" decoding="async">
    @endif
    <div class="min-w-0 flex-1">
        <h3 class="font-semibold text-gray-900 leading-snug">{{ $plat->nom }}</h3>
        @isset($categorie)
            <p class="text-[10px] font-medium uppercase tracking-wider text-amber-600/80 mt-0.5">{{ $categorie }}</p>
        @endisset
        @if($plat->description)
            <p class="text-sm text-gray-500 mt-0.5">{{ $plat->description }}</p>
        @endif
        @if($plat->duree)
            <p class="text-xs text-gray-400 mt-1">{{ $plat->duree }} min de préparation</p>
        @endif
    </div>
    <p class="font-bold text-gray-900 whitespace-nowrap flex-shrink-0">
        {{ number_format($plat->prix, 0, ',', ' ') }} <span class="text-xs font-medium text-gray-500">F</span>
    </p>
</article>
