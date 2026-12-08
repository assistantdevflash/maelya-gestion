<?php

namespace App\Http\Controllers;

use App\Models\LavageAbonnement;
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

    /**
     * Suivi public d'un carnet : solde restant et historique de consommation.
     * Le lien est signé, comme le suivi d'un lavage.
     */
    public function carnet(string $abonnement)
    {
        $abonnement = LavageAbonnement::withoutGlobalScope(InstitutScope::class)
            ->with([
                'client', 'vehicule', 'prestation', 'institut',
                'utilisations.passage.lignes',
            ])
            ->findOrFail($abonnement);

        return view('lavage.carnet-suivi', compact('abonnement'));
    }

    private function trouver(string $id, array $avec): LavagePassage
    {
        return LavagePassage::withoutGlobalScope(InstitutScope::class)
            ->with($avec)
            ->findOrFail($id);
    }
}
