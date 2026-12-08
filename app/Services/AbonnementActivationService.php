<?php

namespace App\Services;

use App\Mail\AbonnementValide;
use App\Mail\CommercialCommissionGagnee;
use App\Models\Abonnement;
use App\Models\Parrainage;
use Illuminate\Support\Facades\Mail;

/**
 * Activation d'un abonnement dont le paiement est acquis.
 *
 * Deux appelants : la validation d'une demande en attente par un
 * administrateur, et l'activation immédiate lorsqu'un crédit de mise à niveau
 * couvre l'intégralité du prix (aucun encaissement à attendre).
 *
 * Tout est ici plutôt que dupliqué : quotas du plan, option boutique,
 * parrainage, commission commerciale et notifications doivent se comporter
 * pareil, quel que soit le guichet d'entrée.
 */
class AbonnementActivationService
{
    /**
     * Active l'abonnement et applique tous ses effets de bord.
     *
     * L'appelant crée l'abonnement (statut `en_attente`) puis délègue ici :
     * dates de période, clôture du précédent, quotas, boutiques, parrainage.
     *
     * @param  string|null  $valideParId  administrateur à l'origine de l'activation, `null` si automatique
     * @return array{periode: array, parrainage: ?\App\Models\Parrainage, abonnement: Abonnement}
     */
    public function activer(Abonnement $abonnement, ?string $valideParId = null): array
    {
        $plan = $abonnement->plan;
        $jours = $plan->joursPourPeriode($abonnement->periode);

        // Dates et sort du précédent abonnement : renouvellement et
        // rétrogradation enchaînent sur l'échéance en cours, une mise à
        // niveau démarre tout de suite. Règle centralisée dans le service.
        $periode = app(\App\Services\AbonnementPeriodeService::class)
            ->activer($abonnement, $jours, ['valide_par' => $valideParId]);

        // Invalider le cache d'accès boutique (si l'option est incluse)
        $user = $abonnement->user;
        if ($user) {
            $user->forgetBoutiqueAccessCache();

            // ── Réconcilier les quotas du nouveau plan ─────────────────────
            // Rétrogradation → les établissements/employés excédentaires
            // passent en sommeil (réversible). Mise à niveau → ils sont
            // réveillés automatiquement dans la limite du nouveau quota.
            try {
                app(\App\Services\PlanLimitesService::class)->appliquer($plan, $user);
            } catch (\Throwable $e) {
                \Log::warning('[PlanLimites] ' . $e->getMessage());
            }
        }

        // ── Appliquer la liste des établissements boutique cochés ──────────
        // Les établissements cochés sont activés/prolongés jusqu'à la nouvelle
        // date d'expiration ; ceux qui ne sont plus cochés sont désactivés.
        if ($user) {
            $metadata = $abonnement->metadata ?? [];

            if (array_key_exists('boutiques_ids', $metadata)) {
                // Flux actuel : on applique la liste cochée (vide = tout décocher)
                $idsCoches = collect($metadata['boutiques_ids']);
            } else {
                // Legacy : pas de liste → prolonger simplement les boutiques actives
                $idsCoches = $user->mesInstituts()
                    ->get()
                    ->filter(fn ($i) => $i->hasBoutiqueOption())
                    ->pluck('id');
            }

            $idsCoches = $idsCoches->filter()->unique()->values()->all();

            $user->mesInstituts()
                ->get()
                ->each(function ($institut) use ($abonnement, $user, $idsCoches) {
                    if (in_array($institut->id, $idsCoches)) {
                        $institut->setBoutiqueOption(true, $abonnement->expire_le->toDateString(), 3900);
                    } else {
                        // Pas cochée → on retire l'option boutique
                        $institut->setBoutiqueOption(false);
                    }
                    $institut->save();
                    $user->forgetBoutiqueAccessCache($institut->id);
                });
        }

        // ── Récompense de parrainage ──────────────────────────────────────────
        $parrainage = Parrainage::where('filleul_id', $abonnement->user_id)
            ->where('statut', 'en_attente')
            ->first();

        if ($parrainage) {
            $parrainage->update(['statut' => 'valide']);

            // Bonus parrain : prolonger son abonnement actif
            $aboParrain = app(\App\Services\AbonnementPeriodeService::class)
                ->enCoursPour($parrainage->parrain_id);

            if ($aboParrain) {
                $aboParrain->update([
                    'expire_le' => $aboParrain->expire_le->addDays($parrainage->jours_offerts_parrain)->toDateString(),
                    'notes_admin' => ($aboParrain->notes_admin ? $aboParrain->notes_admin . "\n" : '')
                        . 'Parrainage : +' . $parrainage->jours_offerts_parrain . ' jours le ' . now()->format('d/m/Y'),
                ]);
            }

            // Bonus filleul : prolonger l'abonnement qu'on vient de valider
            $abonnement->update([
                'expire_le' => $abonnement->fresh()->expire_le->addDays($parrainage->jours_offerts_filleul)->toDateString(),
            ]);
        }

        // ── Commission commerciale si parrainage commercial actif ─────────────
        if ($abonnement->montant > 0) {
            $commercialParrainage = \App\Models\CommercialParrainage::where('proprietaire_id', $abonnement->user_id)
                ->where('expire_le', '>=', now()->toDateString())
                // Un commercial désactivé ne perçoit plus de commission : ses
                // parrainages existants restent, mais plus rien n'est versé.
                ->whereHas('commercial.user', fn ($q) => $q->where('actif', true))
                ->first();
            if ($commercialParrainage) {
                $config = \DB::table('commercial_config')->first();
                $taux = $config?->taux ?? 20;

                // Durée de la période de commission, telle que configurée dans
                // la console. Elle pilotait déjà `expire_le` : la calculer ici
                // avec un 6 codé en dur rendait les deux incohérents.
                $dureeCommission = max(1, (int) ($config?->duree_mois ?? 6));

                // Durée en mois selon la période choisie par le filleul
                $dureeMois = match ($abonnement->periode) {
                    'annuel'   => 12,
                    'triennal' => 36,
                    default    => 1,
                };

                // Commission proratisée sur les mois couverts par la période
                // de commission (jamais plus que la durée payée).
                $moisEligibles = min($dureeMois, $dureeCommission);
                $commissionProratisee = (int) round($abonnement->montant * $moisEligibles / $dureeMois * $taux / 100);

                // Budget global max pour ce parrainage = prix mensuel × taux × durée
                $budgetMax = (int) round($plan->prix * $taux / 100 * $dureeCommission);

                // Commissions déjà générées pour ce parrainage (mensualités précédentes)
                $dejaVerse = (int) \App\Models\CommercialCommission::where('parrainage_id', $commercialParrainage->id)->sum('montant');

                // Ne jamais dépasser le budget global, quelle que soit la période
                $commissionFinale = min($commissionProratisee, max(0, $budgetMax - $dejaVerse));

                if ($commissionFinale > 0) {
                    \App\Models\CommercialCommission::firstOrCreate(
                        ['abonnement_id' => $abonnement->id],
                        [
                            'commercial_id' => $commercialParrainage->commercial_id,
                            'parrainage_id' => $commercialParrainage->id,
                            'montant_base'  => $abonnement->montant,
                            'taux'          => $taux,
                            'montant'       => $commissionFinale,
                            'statut'        => 'en_attente',
                        ]
                    );
                }
            }
        }

        // ── Notification in-app au propriétaire ────────────────────────────────
        $abonnementFresh = $abonnement->fresh(['user', 'plan', 'validePar']);
        if ($abonnementFresh->user) {
            NotificationService::notifyUser(
                $abonnementFresh->user,
                'abonnement_valide',
                '✅ Abonnement ' . ($abonnementFresh->plan?->nom ?? '') . ' validé',
                'Votre abonnement est actif jusqu\'au ' . $abonnementFresh->expire_le->format('d/m/Y') . '.',
                '/abonnement/historique'
            );
        }
        // ── Notification email au propriétaire de l'établissement ─────────────
        try {
            Mail::to($abonnementFresh->user->email)->send(new AbonnementValide($abonnementFresh));
        } catch (\Throwable) {
            // Ne pas bloquer la validation si l'envoi échoue
        }
        try {
            app(\App\Services\PushNotificationService::class)->sendToUser(
                $abonnementFresh->user,
                '✅ Abonnement validé !',
                'Votre abonnement ' . ($abonnementFresh->plan?->nom ?? '') . ' est actif jusqu\'au ' . $abonnementFresh->expire_le->format('d/m/Y') . '.',
                '/abonnement/historique'
            );
        } catch (\Throwable $e) { \Log::warning('[Push] ' . $e->getMessage()); }
        // Notifier le commercial si commission créée
        if ($abonnement->montant > 0) {
            $commission = \App\Models\CommercialCommission::where('abonnement_id', $abonnement->id)
                ->with(['commercial.user', 'abonnement.user', 'abonnement.plan'])
                ->first();
            if ($commission?->commercial?->user) {
                $commercialUser = $commission->commercial->user;
                try {
                    Mail::to($commercialUser->email)->send(new CommercialCommissionGagnee($commercialUser, $commission));
                } catch (\Throwable $e) { \Log::warning('[Mail Commercial] ' . $e->getMessage()); }
                try {
                    app(\App\Services\PushNotificationService::class)->sendToUser(
                        $commercialUser,
                        '💰 Commission générée !',
                        ($abonnementFresh->user->prenom ?? 'Votre filleul') . ' a souscrit au plan ' . ($abonnementFresh->plan?->nom ?? '') . '. Commission : ' . number_format($commission->montant, 2, ',', ' ') . ' €.',
                        '/commercial'
                    );
                } catch (\Throwable $e) { \Log::warning('[Push Commercial] ' . $e->getMessage()); }
                NotificationService::notifyUser(
                    $commercialUser,
                    'commission_gagnee',
                    '💰 Commission de ' . number_format($commission->montant, 2, ',', ' ') . ' € générée',
                    ($abonnementFresh->user->prenom ?? 'Votre filleul') . ' a souscrit au plan ' . ($abonnementFresh->plan?->nom ?? '') . '.',
                    '/commercial'
                );
            }
        }
        return [
            'periode'    => $periode,
            'parrainage' => $parrainage,
            'abonnement' => $abonnementFresh,
        ];
    }
}
