<?php

namespace App\Console\Commands;

use App\Mail\PanierAbandonneClient;
use App\Models\Institut;
use App\Models\PanierBoutique;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Relance des paniers abandonnés avant commande.
 *
 * Un panier non converti depuis 2 h (et de moins de 7 jours) reçoit un seul
 * e-mail avec un lien qui restaure le panier. Les paniers de plus de 30 jours
 * sont purgés.
 */
class RelancerPaniers extends Command
{
    protected $signature = 'commandes:relances-paniers {--dry-run : Simule sans rien envoyer}';

    protected $description = 'Relance par e-mail les paniers abandonnés (une seule fois).';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        // Purge des paniers de plus de 30 jours (données personnelles).
        $purges = PanierBoutique::where('updated_at', '<', now()->subDays(30))->delete();

        $paniers = PanierBoutique::whereNull('relance_envoyee_at')
            ->whereNull('converti_commande_id')
            ->where('updated_at', '<=', now()->subHours(2))
            ->where('updated_at', '>=', now()->subDays(7))
            ->get();

        $envoyes = 0;

        foreach ($paniers as $panier) {
            if ($dryRun) {
                $this->line('[dry-run] panier ' . $panier->token);
                continue;
            }

            try {
                $contact = Crypt::decryptString($panier->contact_chiffre);
                $institut = Institut::find($panier->institut_id);

                if (! $institut || ! filter_var($contact, FILTER_VALIDATE_EMAIL)) {
                    $panier->update(['relance_envoyee_at' => now()]);
                    continue;
                }

                $lien = route('shop.index', $institut->slug) . '?paniers=' . $panier->token;

                Mail::to($contact)->send(new PanierAbandonneClient($institut, $panier, $lien));
                $panier->update(['relance_envoyee_at' => now()]);
                $envoyes++;
            } catch (\Throwable $e) {
                Log::warning('[Boutique] relance panier impossible : ' . $e->getMessage());
                $panier->update(['relance_envoyee_at' => now()]);
            }
        }

        $this->info("{$envoyes} panier(s) relancé(s), {$purges} panier(s) purgé(s).");

        return self::SUCCESS;
    }
}
