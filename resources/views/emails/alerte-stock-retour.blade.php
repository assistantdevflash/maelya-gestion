@component('mail::message')
# De retour en stock !

Bonjour,

Le produit **{{ $produit->nom }}** que vous attendiez est de nouveau disponible chez **{{ $institut->nom }}**.

@component('mail::button', ['url' => route('shop.produit', ['slug' => $institut->slug, 'id' => $produit->id])])
Voir le produit
@endcomponent

Les quantités sont limitées : passez commande rapidement.

Merci,
**{{ $institut->nom }}**
@endcomponent
