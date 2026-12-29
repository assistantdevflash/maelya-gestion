@component('mail::message')
# Votre lien de connexion

Bonjour,

Cliquez sur le bouton ci-dessous pour accéder à votre espace client chez **{{ $institut->nom }}**.

@component('mail::button', ['url' => $lien])
Accéder à mon compte
@endcomponent

Ce lien est valable **30 minutes** et ne fonctionne qu'une seule fois. Si vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail.

Merci,
**{{ $institut->nom }}**
@endcomponent
