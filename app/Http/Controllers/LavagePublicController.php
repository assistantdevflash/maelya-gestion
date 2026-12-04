<?php

namespace App\Http\Controllers;

use App\Models\LavagePassage;
use App\Scopes\InstitutScope;
use App\Services\LavageTicketPdfService;

/**
 * Pages publiques du module lavage, accessibles uniquement par lien signé :
 * le passage n'appartient à aucun compte, la signature empêche l'énumération.
 */
class LavagePublicController extends Controller
{
    public function ticket(string $passage, LavageTicketPdfService $pdf)
    {
        $passage = $this->trouver($passage, ['lignes', 'client', 'vehicule', 'institut', 'user', 'employe']);

        return $pdf->reponse($passage);
    }

    public function suivi(string $passage)
    {
        $passage = $this->trouver($passage, ['lignes', 'client', 'vehicule', 'institut', 'employe']);

        return view('lavage.suivi', compact('passage'));
    }

    private function trouver(string $id, array $avec): LavagePassage
    {
        return LavagePassage::withoutGlobalScope(InstitutScope::class)
            ->with($avec)
            ->findOrFail($id);
    }
}
