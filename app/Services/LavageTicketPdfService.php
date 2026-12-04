<?php

namespace App\Services;

use App\Models\LavagePassage;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Génère et met en cache le ticket de lavage au format rouleau.
 * Même logique que les tickets de caisse et de dépôt pressing.
 */
class LavageTicketPdfService
{
    /** Largeur d'un rouleau 80 mm (226,77 pt). */
    private const PAPIER = [0, 0, 226.77, 700];

    public function chemin(LavagePassage $passage): string
    {
        return storage_path('app/private/lavage-tickets/'.$passage->id.'.pdf');
    }

    public function generer(LavagePassage $passage, bool $forcer = false): string
    {
        $chemin = $this->chemin($passage);

        $aJour = is_file($chemin)
            && $passage->updated_at !== null
            && filemtime($chemin) >= $passage->updated_at->getTimestamp();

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

        $passage->loadMissing('lignes', 'client', 'vehicule', 'institut', 'user', 'employe');

        $pdf = Pdf::loadView('pdf.lavage-ticket', ['passage' => $passage])
            ->setPaper(self::PAPIER, 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('enable_remote', false)
            ->setOption('isFontSubsettingEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('dpi', 96);

        file_put_contents($chemin, $pdf->output());

        return $chemin;
    }

    public function reponse(LavagePassage $passage)
    {
        $chemin = $this->generer($passage);

        return response()->file($chemin, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="lavage-'.$passage->numero.'.pdf"',
        ]);
    }

    public function oublier(LavagePassage $passage): void
    {
        $chemin = $this->chemin($passage);

        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }
}
