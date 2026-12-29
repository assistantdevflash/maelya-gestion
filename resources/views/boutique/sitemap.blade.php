{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc>{{ route('shop.index', $institut->slug) }}</loc>
        <changefreq>daily</changefreq>
    </url>
    <url>
        <loc>{{ route('shop.conditions', $institut->slug) }}</loc>
        <changefreq>monthly</changefreq>
    </url>
    @foreach($categories as $categorie)
    <url>
        <loc>{{ route('shop.categorie', ['slug' => $institut->slug, 'categorieSlug' => $categorie->slug ?: $categorie->id]) }}</loc>
        <changefreq>weekly</changefreq>
    </url>
    @endforeach
    @foreach($produits as $produit)
    <url>
        <loc>{{ route('shop.produit', ['slug' => $institut->slug, 'id' => $produit->slug ?: $produit->id]) }}</loc>
        <lastmod>{{ $produit->updated_at?->toDateString() ?? now()->toDateString() }}</lastmod>
        <changefreq>weekly</changefreq>
    </url>
    @endforeach
</urlset>
