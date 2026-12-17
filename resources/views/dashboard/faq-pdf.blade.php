<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Documentation Maëlya Gestion — Aide & FAQ</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10.5px; color: #1f2937; line-height: 1.55; }
    .page { padding: 22px 26px; }

    /* En-tête principal */
    .main-header { padding: 20px 22px; margin-bottom: 18px; border-radius: 10px; background: #9333ea; }
    .main-header-title { font-size: 20px; font-weight: 800; color: #ffffff; margin-bottom: 3px; }
    .main-header-sub { font-size: 10px; color: rgba(255,255,255,0.8); }
    .main-header-meta { font-size: 9px; color: rgba(255,255,255,0.6); margin-top: 6px; }

    /* Table des matières */
    .toc { margin-bottom: 20px; padding: 12px 14px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb; }
    .toc-title { font-size: 11px; font-weight: 700; color: #374151; margin-bottom: 8px; }
    .toc-grid { display: table; width: 100%; }
    .toc-row { display: table-row; }
    .toc-cell { display: table-cell; padding: 2px 6px 2px 0; font-size: 9.5px; color: #6b7280; width: 50%; }
    .toc-cell strong { color: #374151; }

    /* Sections */
    .section { margin-bottom: 18px; }
    .section-header { display: block; overflow: hidden; padding: 7px 12px; border-radius: 8px; margin-bottom: 10px; page-break-after: avoid; }
    .section-num { width: 22px; height: 22px; border-radius: 6px; background: rgba(255,255,255,0.25); color: #fff; font-size: 10px; font-weight: 700; display: block; text-align: center; line-height: 22px; float: left; margin-right: 9px; margin-top: 1px; }
    .section-title { font-size: 12px; font-weight: 700; color: #ffffff; display: block; overflow: hidden; line-height: 24px; }
    .section-body { padding: 0 4px; }

    /* Sous-sections FAQ */
    .faq-item { margin-bottom: 12px; page-break-inside: avoid; }
    .faq-q { font-size: 10.5px; font-weight: 700; color: #1f2937; margin-bottom: 4px; padding-left: 8px; border-left: 3px solid #9333ea; page-break-after: avoid; }
    .faq-a { font-size: 10px; color: #374151; padding-left: 11px; line-height: 1.5; }
    .faq-a p { margin: 0 0 5px; }
    .faq-a ul, .faq-a ol { margin: 3px 0 6px 16px; }
    .faq-a li { margin-bottom: 2px; }
    .faq-a code { font-family: DejaVu Sans Mono, monospace; font-size: 9px; background: #f3f4f6; padding: 0 3px; border-radius: 3px; }
    .faq-a em { font-style: italic; }

    /* Tableaux */
    table { width: 100%; border-collapse: collapse; margin: 6px 0; font-size: 9.5px; }
    th { background: #f3e8ff; color: #6b21a8; font-weight: 700; padding: 5px 7px; border: 1px solid #e9d5ff; text-align: left; }
    td { padding: 4px 7px; border: 1px solid #e5e7eb; vertical-align: top; }
    tr:nth-child(even) td { background: #fafafa; }

    /* Listes */
    ul, ol { margin: 4px 0 6px 16px; }
    li { margin-bottom: 2px; }
    strong { font-weight: 700; }
    em { color: #6b7280; }

    /* Tip / Warn */
    .tip { background: #f0fdf4; border-left: 3px solid #22c55e; padding: 6px 10px; border-radius: 0 6px 6px 0; margin: 5px 0; font-size: 9.5px; color: #166534; }
    .warn { background: #fffbeb; border-left: 3px solid #f59e0b; padding: 6px 10px; border-radius: 0 6px 6px 0; margin: 5px 0; font-size: 9.5px; color: #92400e; }

    /* Page break */
    .page-break { page-break-before: always; }

    /* Footer */
    .footer { margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 8px; text-align: center; font-size: 9px; color: #9ca3af; }
</style>
</head>
<body>
<div class="page">

{{-- En-tête --}}
<div class="main-header">
    <div class="main-header-title">Documentation Maëlya Gestion</div>
    <div class="main-header-sub">Aide &amp; FAQ — toutes les réponses sur Maëlya Gestion</div>
    <div class="main-header-meta">maelyagestion.com · Support WhatsApp (moins de {{ \App\Support\Faq::SUPPORT }}) · {{ \App\Support\Faq::DATE }} · {{ $totalFaqs }} questions · {{ count($categories) }} catégories · {{ \App\Support\Faq::VERSION }}</div>
</div>

{{-- Sommaire (généré depuis les mêmes catégories que la page Aide & FAQ) --}}
@php $moitie = (int) ceil(count($categories) / 2); @endphp
<div class="toc">
    <div class="toc-title">Sommaire</div>
    <div class="toc-grid">
        @foreach($categories as $i => $categorie)
        @if($i < $moitie)
        <div class="toc-row">
            <div class="toc-cell"><strong>{{ $i + 1 }}.</strong> {{ $categorie['label'] }} ({{ count($categorie['faqs']) }})</div>
            @isset($categories[$i + $moitie])
            <div class="toc-cell"><strong>{{ $i + $moitie + 1 }}.</strong> {{ $categories[$i + $moitie]['label'] }} ({{ count($categories[$i + $moitie]['faqs']) }})</div>
            @else
            <div class="toc-cell"></div>
            @endisset
        </div>
        @endif
        @endforeach
    </div>
</div>

{{-- Catégories --}}
@foreach($categories as $index => $categorie)
<div class="section">
    <div class="section-header" style="background: {{ $categorie['color'] }};">
        <span class="section-num">{{ $index + 1 }}</span>
        <span class="section-title">{{ mb_strtoupper($categorie['label']) }} — {{ count($categorie['faqs']) }} question{{ count($categorie['faqs']) > 1 ? 's' : '' }}</span>
    </div>
    <div class="section-body">
        @foreach($categorie['faqs'] as $faq)
        <div class="faq-item">
            <div class="faq-q">{{ $faq['q'] }}</div>
            <div class="faq-a">{!! $faq['a'] !!}</div>
        </div>
        @endforeach
    </div>
</div>
@endforeach

<div class="footer">
    Maëlya Gestion · maelyagestion.com · Support WhatsApp (moins de {{ \App\Support\Faq::SUPPORT }}) · Documentation {{ \App\Support\Faq::VERSION }} · {{ \App\Support\Faq::DATE }} · {{ $totalFaqs }} questions
</div>

</div>
</body>
</html>
