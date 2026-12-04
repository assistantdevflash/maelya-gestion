<?php

namespace App\Services;

use App\Models\PressingDepot;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Génère et met en cache le ticket de dépôt pressing au format rouleau.
 *
 * Même logique que TicketPdfService : dompdf est coûteux au premier rendu, et
 * un ticket de dépôt ne change plus une fois le dépôt terminé.
 */
class PressingTicketPdfService
{
    /** Largeur d'un rouleau 80 mm (226,77 pt). */
    private const PAPIER = [0, 0, 226.77, 700];

    public function chemin(PressingDepot $depot): string
    {
        return storage_path('app/private/pressing-tickets/'.$depot->id.'.pdf');
    }

    public function generer(PressingDepot $depot, bool $forcer = false): string
    {
        $chemin = $this->chemin($depot);

        $aJour = is_file($chemin)
            && $depot->updated_at !== null
            && filemtime($chemin) >= $depot->updated_at->getTimestamp();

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

        $depot->loadMissing('lignes', 'client', 'institut', 'user');

        $pdf = Pdf::loadView('pdf.pressing-ticket', ['depot' => $depot])
            ->setPaper(self::PAPIER, 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('enable_remote', false)
            ->setOption('isFontSubsettingEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('dpi', 96);

        file_put_contents($chemin, $pdf->output());

        return $chemin;
    }

    public function reponse(PressingDepot $depot)
    {
        $chemin = $this->generer($depot);

        return response()->file($chemin, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="depot-'.$depot->numero.'.pdf"',
        ]);
    }

    public function oublier(PressingDepot $depot): void
    {
        $chemin = $this->chemin($depot);

        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }
}
