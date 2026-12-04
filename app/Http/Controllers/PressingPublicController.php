<?php

namespace App\Http\Controllers;

use App\Models\PressingDepot;
use App\Services\PressingTicketPdfService;

class PressingPublicController extends Controller
{
    public function ticket(string $depot, PressingTicketPdfService $pdf)
    {
        $depot = PressingDepot::withoutGlobalScope(\App\Scopes\InstitutScope::class)
            ->with(['lignes', 'client', 'institut', 'user'])
            ->findOrFail($depot);

        return $pdf->reponse($depot);
    }

    public function suivi(string $depot)
    {
        $depot = PressingDepot::withoutGlobalScope(\App\Scopes\InstitutScope::class)
            ->with(['lignes', 'client', 'institut'])
            ->findOrFail($depot);

        return view('pressing.suivi', compact('depot'));
    }
}
