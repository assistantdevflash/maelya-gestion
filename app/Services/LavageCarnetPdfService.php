<?php

namespace App\Services;

use App\Models\LavageAbonnement;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Fiche d'un carnet de lavage : récapitulatif du carnet et historique des
 * lavages consommés, au format A4 (document remis ou envoyé au client).
 */
class LavageCarnetPdfService
{
    public function chemin(LavageAbonnement $abonnement): string
    {
        return storage_path('app/private/lavage-carnets/'.$abonnement->id.'.pdf');
    }

    /**
     * Un carnet change à chaque lavage consommé : la fiche est régénérée à
     * chaque demande plutôt que servie depuis un cache.
     */
    public function generer(LavageAbonnement $abonnement): string
    {
        $chemin = $this->chemin($abonnement);

        $dossier = dirname($chemin);
        if (! is_dir($dossier)) {
            @mkdir($dossier, 0775, true);
        }

        $dossierPolices = storage_path('fonts');
        if (! is_dir($dossierPolices)) {
            @mkdir($dossierPolices, 0775, true);
        }

        $abonnement->loadMissing([
            'client', 'vehicule.categorieVehicule', 'prestation',
            'utilisations.passage.lignes', 'utilisations.user',
            'institut', 'user',
        ]);

        $pdf = Pdf::loadView('pdf.lavage-carnet', ['abonnement' => $abonnement])
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('enable_remote', false)
            ->setOption('isFontSubsettingEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('dpi', 96);

        file_put_contents($chemin, $pdf->output());

        return $chemin;
    }

    public function reponse(LavageAbonnement $abonnement)
    {
        $chemin = $this->generer($abonnement);

        return response()->file($chemin, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="carnet-'.($abonnement->vehicule?->plaque ?? $abonnement->id).'.pdf"',
        ]);
    }

    public function oublier(LavageAbonnement $abonnement): void
    {
        $chemin = $this->chemin($abonnement);

        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }
}
