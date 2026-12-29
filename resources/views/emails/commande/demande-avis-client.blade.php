@php
    /** @var \App\Models\Commande $commande */
    $institut = $commande->institut;
    // Un seul lien par produit : la commande peut contenir deux lignes du
    // même article (quantités séparées), un avis par produit suffit.
    $produits = $commande->items
        ->filter(fn ($item) => $item->produit_id && $item->produit)
        ->unique('produit_id')
        ->values();
    $lienSuivi = \Illuminate\Support\Facades\URL::signedRoute('shop.suivi', [
        'slug' => $institut->slug,
        'numero' => $commande->numero,
    ]);
@endphp
@component('mail::message')
# Comment s'est passé votre achat ?

Bonjour {{ $commande->client_prenom }},

Votre commande **{{ $commande->numero }}** vous a été livrée. Nous espérons que tout vous convient.

Votre avis aide les autres clients à choisir : prenez une minute pour noter ce que vous avez reçu. Il sera publié après validation par l'établissement.

@foreach($produits as $item)
@component('mail::button', ['url' => \Illuminate\Support\Facades\URL::signedRoute('shop.avis.form', ['slug' => $institut->slug, 'id' => $item->produit_id, 'commande' => $commande->id])])
Noter : {{ $item->nom_snapshot }}
@endcomponent
@endforeach

[Voir le détail de ma commande]({{ $lienSuivi }})

Merci de votre confiance,
**{{ $institut->nom }}**
@endcomponent
