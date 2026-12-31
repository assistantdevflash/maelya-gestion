@php
    $prenom = $destinataire->prenom ?: ($destinataire->nom ?? '');
    $nomEtablissement = $institut?->nom ?? 'votre établissement';
    $lienEspace = url('/dashboard');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bonne année {{ $annee }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;color:#333;">
<div style="max-width:600px;margin:32px auto;background:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 8px 32px rgba(46,16,101,0.18);">

    {{-- EN-TÊTE FESTIF --}}
    <div style="background-color:#4c1d95;background:linear-gradient(135deg,#3b0764 0%,#7c3aed 55%,#ec4899 100%);padding:44px 32px 38px;text-align:center;">

        {{-- Étoiles décoratives --}}
        <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;" border="0">
            <tr>
                <td style="font-size:14px;text-align:left;color:rgba(255,255,255,0.5);">✦</td>
                <td style="text-align:center;font-size:36px;line-height:1;font-family:'Segoe UI Emoji','Apple Color Emoji',sans-serif;">✨&nbsp;🥂&nbsp;🎉</td>
                <td style="font-size:14px;text-align:right;color:rgba(255,255,255,0.5);">✦</td>
            </tr>
        </table>

        <p style="margin:16px 0 0;color:#fcd34d !important;font-size:11px;font-weight:800;letter-spacing:0.3em;text-transform:uppercase;">
            Nouvel An {{ $annee }}
        </p>
        <h1 style="margin:8px 0 0;color:#ffffff !important;font-size:30px;line-height:1.15;font-weight:900;letter-spacing:-0.5px;">
            Bonne année {{ $annee }} !
        </h1>
        <p style="margin:12px 0 0;color:rgba(255,255,255,0.85) !important;font-size:14px;line-height:1.6;">
            Toute l'équipe de Maëlya Gestion vous souhaite une année pleine de réussite et de beaux projets.
        </p>
    </div>

    <div style="padding:34px 32px 28px;">

        <p style="margin:0 0 18px;font-size:16px;font-weight:700;color:#111827;">
            Bonjour {{ $prenom }},
        </p>

        <p style="margin:0 0 16px;font-size:15px;line-height:1.75;color:#374151;">
            Merci de votre confiance. Toute l'équipe de <strong style="color:#7c3aed;">Maëlya Gestion</strong>
            est fière de vous accompagner au quotidien dans la gestion de
            <strong style="color:#111827;">{{ $nomEtablissement }}</strong>.
        </p>

        <p style="margin:0 0 26px;font-size:15px;line-height:1.75;color:#374151;">
            Pour cette nouvelle année {{ $annee }}, nous vous souhaitons de la réussite, de la sérénité
            et beaucoup de nouveaux clients satisfaits. Que cette année vous apporte tout ce que vous espérez,
            à vous et à ceux qui vous sont chers.
        </p>

        {{-- TROIS VŒUX --}}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:28px;" border="0">
            <tr>
                <td width="33.33%" style="padding:0 5px 0 0;vertical-align:top;">
                    <div style="background:#faf5ff;border:1px solid #e9d5ff;border-radius:14px;padding:16px 10px;text-align:center;">
                        <p style="margin:0;font-size:24px;line-height:1;">💫</p>
                        <p style="margin:8px 0 0;font-size:13px;font-weight:800;color:#7c3aed;">Santé</p>
                        <p style="margin:4px 0 0;font-size:11px;line-height:1.5;color:#6b7280;">Vous et vos proches</p>
                    </div>
                </td>
                <td width="33.33%" style="padding:0 2.5px;vertical-align:top;">
                    <div style="background:#fdf2f8;border:1px solid #fbcfe8;border-radius:14px;padding:16px 10px;text-align:center;">
                        <p style="margin:0;font-size:24px;line-height:1;">🚀</p>
                        <p style="margin:8px 0 0;font-size:13px;font-weight:800;color:#db2777;">Succès</p>
                        <p style="margin:4px 0 0;font-size:11px;line-height:1.5;color:#6b7280;">De belles ventes</p>
                    </div>
                </td>
                <td width="33.33%" style="padding:0 0 0 5px;vertical-align:top;">
                    <div style="background:#fefce8;border:1px solid #fde68a;border-radius:14px;padding:16px 10px;text-align:center;">
                        <p style="margin:0;font-size:24px;line-height:1;">🤝</p>
                        <p style="margin:8px 0 0;font-size:13px;font-weight:800;color:#b45309;">Prospérité</p>
                        <p style="margin:4px 0 0;font-size:11px;line-height:1.5;color:#6b7280;">Pour votre établissement</p>
                    </div>
                </td>
            </tr>
        </table>

        {{-- MESSAGE --}}
        <div style="background:#f5f3ff;border-left:4px solid #7c3aed;border-radius:0 12px 12px 0;padding:16px 20px;margin-bottom:28px;">
            <p style="margin:0;font-size:14px;line-height:1.7;color:#374151;font-style:italic;">
                « Que {{ $annee }} soit une année de croissance, de sérénité et de grandes réussites
                pour vous et votre équipe. »
            </p>
        </div>

        <div style="text-align:center;margin:0 0 8px;">
            <a href="{{ $lienEspace }}"
               style="display:inline-block;padding:15px 38px;background-color:#7c3aed;background:linear-gradient(135deg,#7c3aed,#ec4899);color:#ffffff !important;text-decoration:none;border-radius:12px;font-weight:800;font-size:15px;">
                ✨ Accéder à mon espace
            </a>
        </div>

        <p style="margin:24px 0 0;font-size:14px;line-height:1.7;color:#374151;">
            Toute l'équipe reste à vos côtés tout au long de l'année pour vous aider à développer votre activité.
        </p>

        <p style="margin:16px 0 0;font-size:14px;line-height:1.7;color:#374151;">
            Avec nos meilleurs vœux,<br>
            <strong style="color:#7c3aed;">L'équipe Maëlya Gestion</strong>
        </p>
    </div>

    {{-- PIED DE PAGE --}}
    <div style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:20px 32px;text-align:center;font-size:12px;color:#9ca3af;">
        <p style="margin:0 0 4px;color:#6b7280;"><strong>Maëlya Gestion</strong> — la gestion simple pour les établissements</p>
        <p style="margin:0 0 4px;">Vous recevez ce message en tant que propriétaire de {{ $nomEtablissement }}.</p>
        <p style="margin:0;font-size:10px;color:#c4c4c4;">&copy; {{ $annee }} Maëlya Gestion — Tous droits réservés.</p>
    </div>

</div>
</body>
</html>
