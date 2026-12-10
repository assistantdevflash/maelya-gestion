@php
    $institut = $abonnement->institut;
    $membre = $abonnement->membre;
    $cp = $institut->couleur_primaire ?? '#8B5CF6';
    $seancesRestantes = $abonnement->seancesRestantes();
    $ventes = $abonnement->ventes;
    $dernierPaiement = $ventes->first();
    $statutPaiement = $abonnement->statut_paiement;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; padding: 26px 32px; }
    .header { display: table; width: 100%; border-bottom: 2px solid {{ $cp }}; padding-bottom: 12px; }
    .header-left { display: table-cell; vertical-align: middle; width: 60%; }
    .header-right { display: table-cell; vertical-align: middle; text-align: right; width: 40%; }
    .header h1 { font-size: 19px; color: {{ $cp }}; }
    .header .etab-meta { font-size: 9px; color: #6b7280; margin-top: 2px; }
    .doc-title { font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
    .doc-sub { font-size: 9px; color: #6b7280; margin-top: 3px; }
    .badge { display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 8px; font-weight: bold; text-transform: uppercase; background: {{ $cp }}14; color: {{ $cp }}; }
    .badge-grey { background: #f3f4f6; color: #6b7280; }
    .badge-warn { background: #fef3c7; color: #b45309; }
    .badge-ok { background: #d1fae5; color: #047857; }

    .card { margin-top: 16px; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
    .card-head { background: {{ $cp }}12; padding: 7px 12px; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: .8px; color: {{ $cp }}; }
    .card-body { padding: 12px; }

    table { width: 100%; border-collapse: collapse; }
    .infos td { font-size: 10px; padding: 3px 0; vertical-align: top; }
    .infos td.label { color: #6b7280; width: 30%; }
    .infos td.valeur { font-weight: bold; color: #111827; }

    .duo { display: table; width: 100%; }
    .duo > .col { display: table-cell; width: 50%; vertical-align: top; }
    .duo > .col:first-child { padding-right: 8px; }
    .duo > .col:last-child { padding-left: 8px; }

    .montants { display: table; width: 100%; border-top: 1px solid #e5e7eb; margin-top: 8px; }
    .montant-box { display: table-cell; text-align: center; padding: 9px 4px; border-right: 1px solid #e5e7eb; }
    .montant-box:last-child { border-right: none; }
    .montant-box .valeur { font-size: 15px; font-weight: bold; color: #111827; }
    .montant-box .valeur.accent { color: {{ $cp }}; }
    .montant-box .valeur.du { color: #b45309; }
    .montant-box .libelle { font-size: 8px; text-transform: uppercase; letter-spacing: .7px; color: #9ca3af; margin-top: 2px; }

    .liste thead th { font-size: 8px; text-transform: uppercase; color: #9ca3af; text-align: left; padding: 5px 0; border-bottom: 1px solid #e5e7eb; }
    .liste thead th.right { text-align: right; }
    .liste tbody td { font-size: 10px; padding: 5px 0; border-bottom: 1px solid #f3f4f6; }
    .liste tbody td.right { text-align: right; }
    .liste tbody td.muted { color: #6b7280; }
    .liste tbody tr:last-child td { border-bottom: none; }
    .empty { font-size: 10px; color: #9ca3af; padding: 4px 0; }

    .conditions { margin-top: 16px; font-size: 9px; color: #6b7280; }
    .conditions li { margin-left: 14px; margin-bottom: 3px; }
    .signature { display: table; width: 100%; margin-top: 22px; }
    .signature > div { display: table-cell; width: 50%; font-size: 9px; color: #6b7280; }
    .signature .ligne { margin-top: 26px; border-top: 1px solid #d1d5db; padding-top: 4px; width: 85%; }
    .footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #e5e7eb; font-size: 8px; color: #9ca3af; text-align: center; }
</style>
</head>
<body>
<div class="header">
    <div class="header-left">
        @if($institut?->logo)
            <img src="{{ storage_path('app/public/'.$institut->logo) }}" style="max-height: 42px; max-width: 130px; margin-bottom: 4px; display: block;">
        @endif
        <h1>{{ $institut->nom ?? 'Maëlya Gestion' }}</h1>
        <p class="etab-meta">
            @if($institut?->telephone) Tél : {{ $institut->telephone }} @endif
            @if($institut?->adresse) — {{ $institut->adresse }}@if($institut->ville), {{ $institut->ville }}@endif @endif
            @if($institut?->email)<br>{{ $institut->email }}@endif
        </p>
    </div>
    <div class="header-right">
        <p class="doc-title">Fiche d’abonnement</p>
        <p class="doc-sub">Émise le {{ now()->format('d/m/Y à H:i') }}</p>
        @php
            $badgeStatut = match ($abonnement->statut) {
                'actif' => 'badge-ok',
                'suspendu' => 'badge-warn',
                default => 'badge-grey',
            };
        @endphp
        <p style="margin-top: 6px;"><span class="badge {{ $badgeStatut }}">{{ $abonnement->libelle_statut }}</span></p>
    </div>
</div>

{{-- Membre --}}
<div class="card">
    <div class="card-head">Membre</div>
    <div class="card-body">
        <div class="duo">
            <div class="col">
                <table class="infos">
                    <tr><td class="label">Nom</td><td class="valeur">{{ $membre?->nom_complet ?? '—' }}</td></tr>
                    <tr><td class="label">N° de membre</td><td class="valeur">{{ $membre?->numero ?? '—' }}</td></tr>
                    <tr><td class="label">Téléphone</td><td>{{ $membre?->client?->telephone ?? '—' }}</td></tr>
                </table>
            </div>
            <div class="col">
                <table class="infos">
                    <tr><td class="label">E-mail</td><td>{{ $membre?->client?->email ?? '—' }}</td></tr>
                    <tr><td class="label">Membre depuis</td><td>{{ $membre?->date_inscription?->format('d/m/Y') ?? '—' }}</td></tr>
                    <tr><td class="label">Objectif</td><td>{{ $membre?->libelle_objectif ?? '—' }}</td></tr>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Abonnement --}}
<div class="card">
    <div class="card-head">Abonnement souscrit</div>
    <div class="card-body">
        <div class="duo">
            <div class="col">
                <table class="infos">
                    <tr><td class="label">Formule</td><td class="valeur">{{ $abonnement->libelle }}</td></tr>
                    <tr><td class="label">Type</td><td>{{ $abonnement->formule?->libelle_type ?? '—' }}</td></tr>
                    <tr><td class="label">Début</td><td class="valeur">{{ $abonnement->date_debut?->format('d/m/Y') ?? '—' }}</td></tr>
                    <tr><td class="label">Fin</td><td class="valeur">{{ $abonnement->date_fin?->format('d/m/Y') ?? 'sans échéance' }}</td></tr>
                </table>
            </div>
            <div class="col">
                <table class="infos">
                    <tr>
                        <td class="label">Séances</td>
                        <td>
                            @if($abonnement->nb_seances === null)
                                Illimitées
                            @else
                                {{ $abonnement->seances_utilisees }} utilisée(s) sur {{ $abonnement->nb_seances }}
                                — reste <strong>{{ $seancesRestantes }}</strong>
                            @endif
                        </td>
                    </tr>
                    <tr><td class="label">Cours collectifs</td><td>{{ $abonnement->formule?->acces_cours ? 'Inclus' : 'Non inclus' }}</td></tr>
                    <tr><td class="label">Référence</td><td style="font-size: 9px;">{{ strtoupper(substr((string) $abonnement->id, 0, 8)) }}</td></tr>
                    <tr><td class="label">Vendu par</td><td>{{ $abonnement->user?->nom_complet ?? '—' }}</td></tr>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Paiement --}}
<div class="card">
    <div class="card-head">Paiement</div>
    <div class="card-body">
        <div class="montants">
            <div class="montant-box">
                <p class="valeur">{{ number_format($abonnement->montant_total, 0, ',', ' ') }} F</p>
                <p class="libelle">Montant</p>
            </div>
            <div class="montant-box">
                <p class="valeur accent">{{ number_format($abonnement->montant_paye, 0, ',', ' ') }} F</p>
                <p class="libelle">Payé</p>
            </div>
            <div class="montant-box">
                <p class="valeur {{ $abonnement->montant_restant > 0 ? 'du' : '' }}">{{ number_format($abonnement->montant_restant, 0, ',', ' ') }} F</p>
                <p class="libelle">Reste à payer</p>
            </div>
            <div class="montant-box">
                <p class="valeur" style="font-size: 11px;">{{ $abonnement->libelle_statut_paiement }}</p>
                <p class="libelle">Statut</p>
            </div>
        </div>

        <table class="liste" style="margin-top: 12px;">
            <thead>
                <tr>
                    <th>Encaissements</th>
                    <th>Mode</th>
                    <th class="right">Montant</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ventes as $vente)
                    <tr>
                        <td>{{ $vente->created_at?->format('d/m/Y à H:i') }}<br><span class="muted" style="font-size: 8px;">Vente {{ $vente->numero }}</span></td>
                        <td class="muted">{{ $vente->libelle_mode_paiement }}</td>
                        <td class="right">{{ number_format($vente->total, 0, ',', ' ') }} F</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">Aucun encaissement enregistré.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if($abonnement->credit)
            <table class="liste" style="margin-top: 12px;">
                <thead>
                    <tr>
                        <th>Échéancier (crédit)</th>
                        <th>Prévue le</th>
                        <th class="right">Montant</th>
                        <th class="right">Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($abonnement->credit->echeances as $echeance)
                        <tr>
                            <td>Échéance {{ $echeance->numero }}/{{ $abonnement->credit->nb_echeances }}</td>
                            <td class="muted">{{ $echeance->date_prevue?->format('d/m/Y') }}</td>
                            <td class="right">{{ number_format($echeance->montant, 0, ',', ' ') }} F</td>
                            <td class="right muted">
                                {{ match ($echeance->statut) { 'payee' => 'payée', 'retard' => 'en retard', 'annulee' => 'annulée', default => 'en attente' } }}
                            </td>
                        </tr>
                    @endforeach
                    <tr>
                        <td colspan="2" style="font-weight: bold;">Reste à payer sur le crédit</td>
                        <td class="right" style="font-weight: bold;">{{ number_format($abonnement->credit->reste_a_payer, 0, ',', ' ') }} F</td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
        @endif
    </div>
</div>

<div class="conditions">
    <p style="font-weight: bold; color: #374151; margin-bottom: 4px;">Conditions d’utilisation</p>
    <ul>
        <li>La fiche est nominative : elle est demandée à l’accueil à chaque entrée.</li>
        <li>Les séances incluses sont valables jusqu’à la date de fin indiquée ; elles ne sont ni reportables ni remboursables.</li>
        <li>Le solde éventuel reste dû selon l’échéancier ; tout retard peut suspendre l’accès à la salle.</li>
        <li>Toute séance non utilisée à la date de fin est perdue.</li>
    </ul>
</div>

<div class="signature">
    <div>
        <p>Le membre</p>
        <div class="ligne">{{ $membre?->nom_complet }}</div>
    </div>
    <div style="text-align: right;">
        <p>Pour {{ $institut->nom ?? 'l’établissement' }}</p>
        <div class="ligne" style="margin-left: auto;">{{ $abonnement->user?->nom_complet }}</div>
    </div>
</div>

<div class="footer">
    {{ $institut->nom ?? 'Maëlya Gestion' }} — document généré par Maëlya Gestion le {{ now()->format('d/m/Y à H:i') }}.
</div>
</body>
</html>
