<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AbonnementRejete;
use App\Models\Abonnement;
use App\Models\Parrainage;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class AdminAbonnementController extends Controller
{
    public function index(Request $request)
    {
        $abonnements = Abonnement::with('user.institut', 'plan')
            ->when($request->statut, fn($q) => $q->where('statut', $request->statut))
            ->when($request->q, fn($q, $search) => $q->whereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $stats = [
            'en_attente' => Abonnement::where('statut', 'en_attente')->count(),
            'actif' => Abonnement::where('statut', 'actif')->where('expire_le', '>=', now())->count(),
            'expire' => Abonnement::where('statut', 'expire')->orWhere(fn($q) => $q->where('statut', 'actif')->where('expire_le', '<', now()))->count(),
        ];

        return view('admin.abonnements.index', compact('abonnements', 'stats'));
    }

    public function show(Abonnement $abonnement)
    {
        $abonnement->load('user.institut', 'user.mesInstituts', 'plan', 'validePar');

        // Charger le parrainage lié à cet utilisateur (filleul)
        $parrainage = Parrainage::where('filleul_id', $abonnement->user_id)
            ->with('parrain.institut')
            ->first();

        return view('admin.abonnements.show', compact('abonnement', 'parrainage'));
    }

    public function valider(Abonnement $abonnement)
    {
        if ($abonnement->statut !== 'en_attente') {
            return back()->with('error', 'Ce n\'est pas une demande en attente.');
        }

        // ── Cas spécial : ajout d'option boutique en cours d'abonnement ───────
        if (($abonnement->metadata['type'] ?? '') === 'ajout_option_boutique') {
            $aboSource = Abonnement::find($abonnement->metadata['abonnement_source_id'] ?? null);

            if (!$aboSource || $aboSource->statut !== 'actif') {
                return back()->with('error', 'L\'abonnement source n\'est plus actif.');
            }

            // Établissement cible : celui d'où part la demande (sinon le principal)
            $institut = \App\Models\Institut::find($abonnement->metadata['institut_id'] ?? null)
                ?? \App\Models\Institut::find($aboSource->user?->institut_id);

            if (!$institut) {
                return back()->with('error', 'Établissement cible introuvable.');
            }

            // Activer l'option boutique sur l'établissement (alignée sur l'abonnement)
            $institut->setBoutiqueOption(true, $aboSource->expire_le?->toDateString(), 3900);
            $institut->save();

            // Invalider le cache d'accès boutique pour cet établissement
            $aboSource->user?->forgetBoutiqueAccessCache($institut->id);

            // Marquer cette demande comme traitée
            $abonnement->update([
                'statut' => 'actif',
                'valide_par' => Auth::id(),
                'debut_le' => now()->toDateString(),
                'expire_le' => $aboSource->expire_le, // même date d'expiration que l'abonnement principal
            ]);

            // Notifier l'utilisateur
            $user = $aboSource->user;
            if ($user) {
                NotificationService::notifyUser(
                    $user,
                    'option_boutique_activee',
                    '🛍️ Option boutique activée',
                    'Votre option boutique en ligne est maintenant active ! Vos clients peuvent commander en ligne.',
                    '/dashboard/boutique/config'
                );

                try {
                    app(\App\Services\PushNotificationService::class)->sendToUser(
                        $user,
                        '🛍️ Boutique activée !',
                        'Votre boutique en ligne est maintenant active.',
                        '/dashboard/boutique/config'
                    );
                } catch (\Throwable $e) { \Log::warning('[Push] ' . $e->getMessage()); }
            }

            return back()->with('success', 'Option boutique activée pour ' . ($user->name ?? 'l\'utilisateur') . ' !');
        }

        // ── Validation normale d'abonnement ────────────────────────────────────
        // Activation partagée avec l'activation immédiate par crédit intégral :
        // dates, quotas, boutiques, parrainage et notifications au même endroit.
        $resultat = app(\App\Services\AbonnementActivationService::class)
            ->activer($abonnement, Auth::id());

        $abonnementFresh = $resultat['abonnement'];
        $periode         = $resultat['periode'];
        $parrainage      = $resultat['parrainage'];

        return back()->with('success', "Abonnement validé ! Actif du " . $abonnementFresh->debut_le->format('d/m/Y') . " au " . $abonnementFresh->expire_le->format('d/m/Y') . '.'
            . ($periode['jours_reportes'] > 0 ? ' Les ' . \App\Helpers\TexteHelper::pluriel($periode['jours_reportes'], 'jour restant', 'jours restants') . ' ont été reportés.' : '')
            . ($parrainage ? ' Bonus parrainage appliqué.' : ''));
    }

    public function rejeter(Request $request, Abonnement $abonnement)
    {
        if ($abonnement->statut !== 'en_attente') {
            return back()->with('error', 'Ce n\'est pas une demande en attente.');
        }

        // Rejet silencieux : on clôture une demande abandonnée sans rien dire
        // au client. Aucune notification, aucun e-mail, aucun push.
        $silencieux = $request->boolean('silencieux');

        $request->validate(['notes_admin' => ['nullable', 'string', 'max:500']]);

        $abonnement->update([
            'statut' => 'rejete',
            // `notes_admin` est affiché au client dans son historique : y
            // laisser un motif rendrait le rejet « silencieux » explicite.
            'notes_admin' => $silencieux ? null : $request->notes_admin,
            'valide_par' => Auth::id(),
        ]);

        if ($silencieux) {
            // Seule trace : le journal de l'application. `valide_par` dit qui.
            \Log::info('[Abonnement] Demande clôturée sans notification', [
                'abonnement_id' => $abonnement->id,
                'user_id'       => $abonnement->user_id,
                'admin_id'      => Auth::id(),
            ]);

            return back()->with('success', 'Demande clôturée. Le client n\'a reçu aucune notification.');
        }

        if ($abonnement->user) {
            NotificationService::notifyUser(
                $abonnement->user,
                'abonnement_rejete',
                '❌ Demande d\'abonnement rejetée',
                $request->notes_admin ? 'Motif : ' . $request->notes_admin : 'Votre demande n\'a pas pu être validée. Contactez le support.',
                '/abonnement/plans'
            );
            try {
                Mail::to($abonnement->user->email)->send(new AbonnementRejete($abonnement));
            } catch (\Throwable $e) { \Log::warning('[Mail Rejet] ' . $e->getMessage()); }
            try {
                app(\App\Services\PushNotificationService::class)->sendToUser(
                    $abonnement->user,
                    '❌ Demande d\'abonnement non validée',
                    $request->notes_admin ? 'Motif : ' . $request->notes_admin : 'Votre demande n\'a pas pu être validée.',
                    '/abonnement/plans'
                );
            } catch (\Throwable $e) { \Log::warning('[Push Rejet] ' . $e->getMessage()); }
        }

        return back()->with('success', 'Demande rejetée.');
    }

    public function prolongerEssai(Request $request, Abonnement $abonnement)
    {
        $request->validate(['jours' => ['required', 'integer', 'min:1', 'max:90']]);

        $jours = (int) $request->jours; // Cast explicite en int pour Carbon

        $newExpire = ($abonnement->expire_le && $abonnement->expire_le->isFuture())
            ? $abonnement->expire_le->addDays($jours)
            : now()->addDays($jours);

        $abonnement->update([
            'statut' => 'actif',
            'expire_le' => $newExpire->toDateString(),
            'debut_le' => $abonnement->debut_le ?? now()->toDateString(),
            'notes_admin' => ($abonnement->notes_admin ? $abonnement->notes_admin . "\n" : '') . "Prolongé de {$jours} jours le " . now()->format('d/m/Y'),
        ]);

        return back()->with('success', "Essai prolongé de {$jours} jours.");
    }
}
