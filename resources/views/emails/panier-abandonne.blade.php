@component('mail::message')
# Votre panier vous attend

Bonjour,

Vous avez laissé des articles dans votre panier chez **{{ $institut->nom }}**. Ils sont toujours disponibles :

@foreach($panier->panier as $ligne)
- {{ $ligne['quantite'] }}× {{ $ligne['nom'] }} — {{ number_format((float) $ligne['prix'] * (int) $ligne['quantite'], 0, ',', ' ') }} FCFA
@endforeach

**Total :** {{ number_format((float) $panier->total, 0, ',', ' ') }} FCFA

@component('mail::button', ['url' => $lien])
Reprendre mon panier
@endcomponent

À très vite,
**{{ $institut->nom }}**
@endcomponent
