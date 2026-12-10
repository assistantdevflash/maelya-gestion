<?php

namespace App\Services;

use App\Models\RestaurantCommande;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Génère et met en cache le ticket d'une commande de restaurant au format
 * rouleau. Même logique que les tickets de lavage et de dépôt pressing.
 */
class RestaurantTicketPdfService
{
    /** Largeur d'un rouleau 80 mm (226,77 pt). */
    private const PAPIER = [0, 0, 226.77, 700];

    public function chemin(RestaurantCommande $commande): string
    {
        return storage_path('app/private/restaurant-tickets/'.$commande->id.'.pdf');
    }

    public function generer(RestaurantCommande $commande, bool $forcer = false): string
    {
        $chemin = $this->chemin($commande);

        $aJour = is_file($chemin)
            && $commande->updated_at !== null
            && filemtime($chemin) >= $commande->updated_at->getTimestamp();

        if (! $forcer && $aJour) {
            return $chemin;
        }

        $dossier = dirname($chemin);
        if (! is_dir($dossier)) {
            @mkdir($dossier, 0775, true);
        }

        $dossierPolices = storage_path('fonts');
        if (! is_dir($dossierPolices)) {
            @mkdir($dossierPolices, 0775, true);
        }

        $commande->loadMissing([
            'lignes', 'client', 'tableSalle', 'institut', 'user', 'ventes', 'codeReduction',
        ]);

        $pdf = Pdf::loadView('pdf.restaurant-ticket', ['commande' => $commande])
            ->setPaper(self::PAPIER, 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('enable_remote', false)
            ->setOption('isFontSubsettingEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('dpi', 96);

        file_put_contents($chemin, $pdf->output());

        return $chemin;
    }

    public function reponse(RestaurantCommande $commande)
    {
        $chemin = $this->generer($commande, true);

        return response()->file($chemin, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="commande-'.$commande->numero.'.pdf"',
        ]);
    }

    public function oublier(RestaurantCommande $commande): void
    {
        $chemin = $this->chemin($commande);

        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }
}
