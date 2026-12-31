<?php

namespace App\Console\Commands;

use App\Mail\VoeuxNouvelAn;
use App\Models\Institut;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Envoie les vœux de nouvel an à chaque établissement actif.
 *
 * Un seul e-mail par établissement et par année (table `voeux_envoyes`) :
 * la commande planifiée chaque jour de janvier ne renvoie rien aux
 * établissements déjà servis. Refusée avant le 1er janvier (sauf --force).
 */
class EnvoyerVoeuxNouvelAn extends Command
{
    protected $signature = 'voeux:nouvel-an
        {--annee= : Année des vœux (défaut : année en cours)}
        {--institut= : Limiter à un établissement (identifiant)}
        {--dry-run : Simuler sans envoyer d\'email}
        {--force : Envoyer même avant le 1er janvier ou si déjà envoyé}';

    protected $description = 'Envoie les vœux de nouvel an par email aux établissements (une fois par an, dès le 1er janvier).';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $annee = (int) ($this->option('annee') ?: now()->year);

        if ($annee < 2024 || $annee > 2100) {
            $this->error("Année invalide : {$annee}.");

            return self::FAILURE;
        }

        $debut = Carbon::create($annee, 1, 1, 0, 0, 0);

        if (! $force && now()->lt($debut)) {
            $this->warn("Les vœux {$annee} partent à partir du 1er janvier {$annee}. Utilisez --force pour un envoi anticipé.");

            return self::SUCCESS;
        }

        $instituts = Institut::query()
            ->where('actif', true)
            ->where('en_sommeil', false)
            ->when($this->option('institut'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('nom')
            ->get();

        if ($instituts->isEmpty()) {
            $this->warn('Aucun établissement actif à traiter.');

            return self::SUCCESS;
        }

        $dejaEnvoyes = DB::table('voeux_envoyes')
            ->where('annee', $annee)
            ->pluck('institut_id')
            ->all();

        $this->info(
            ($dryRun ? '[Simulation] ' : '')
            ."Vœux {$annee} — ".$instituts->count().' établissement(s) à examiner.'
        );

        $envoyes = 0;
        $ignores = 0;
        $erreurs = 0;
        $lignes = [];

        foreach ($instituts as $institut) {
            if (! $force && in_array($institut->id, $dejaEnvoyes, true)) {
                $ignores++;

                continue;
            }

            $proprietaire = $institut->proprietaireEffectif();

            if (! $proprietaire || ! $proprietaire->email) {
                $ignores++;
                Log::info("[voeux:nouvel-an] Aucun destinataire pour « {$institut->nom} ».");

                continue;
            }

            $lignes[] = [$institut->nom, $proprietaire->email];

            if ($dryRun) {
                $envoyes++;

                continue;
            }

            try {
                Mail::to($proprietaire->email)->send(new VoeuxNouvelAn($proprietaire, $institut, $annee));

                $existe = DB::table('voeux_envoyes')
                    ->where('institut_id', $institut->id)
                    ->where('annee', $annee)
                    ->exists();

                if ($existe) {
                    DB::table('voeux_envoyes')
                        ->where('institut_id', $institut->id)
                        ->where('annee', $annee)
                        ->update([
                            'user_id' => $proprietaire->id,
                            'envoye_le' => now(),
                            'updated_at' => now(),
                        ]);
                } else {
                    DB::table('voeux_envoyes')->insert([
                        'id' => (string) Str::uuid(),
                        'institut_id' => $institut->id,
                        'user_id' => $proprietaire->id,
                        'annee' => $annee,
                        'envoye_le' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $envoyes++;
            } catch (\Throwable $e) {
                $erreurs++;
                Log::error("[voeux:nouvel-an] Échec pour {$institut->nom} : ".$e->getMessage());
                $this->error("Échec pour {$institut->nom} : ".$e->getMessage());
            }
        }

        if ($lignes) {
            $this->table(['Établissement', 'Destinataire'], $lignes);
        }

        $this->info(sprintf(
            '%s%d vœux %s, %d ignoré(s), %d erreur(s).',
            $dryRun ? '[Simulation] ' : '',
            $envoyes,
            $dryRun ? 'à envoyer' : 'envoyés',
            $ignores,
            $erreurs
        ));

        return $erreurs > 0 ? self::FAILURE : self::SUCCESS;
    }
}
