<?php

namespace App\Services;

use App\Models\SportAbonnement;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Fiche d'abonnement remise au membre : identité, formule, période,
 * séances, paiements et échéancier éventuel, au format A4.
 *
 * La fiche change à chaque encaissement ou pointage : elle est régénérée à
 * chaque demande plutôt que servie depuis un cache.
 */
class SportAbonnementPdfService
{
    public function reponse(SportAbonnement $abonnement)
    {
        $abonnement->loadMissing([
            'membre.client', 'formule', 'institut', 'user',
            'ventes', 'passages', 'credit.echeances',
        ]);

        $pdf = Pdf::loadView('pdf.sport-abonnement', ['abonnement' => $abonnement])
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('enable_remote', false)
            ->setOption('isFontSubsettingEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('dpi', 96);

        $nom = 'abonnement-'.$abonnement->membre?->numero.'-'.$abonnement->id.'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
        ]);
    }
}
