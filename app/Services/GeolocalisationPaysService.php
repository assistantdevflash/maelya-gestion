<?php

namespace App\Services;

use App\Support\PaysAfriqueOuest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Déduit le pays du visiteur à partir de son adresse IP.
 *
 * Sert à présélectionner le pays sur le formulaire d'inscription. Le service
 * est volontairement tolérant : toute erreur (IP privée, API indisponible,
 * réponse inattendue) renvoie null et le formulaire garde son pays par défaut.
 *
 * Aucune adresse IP n'est stockée : la clé de cache est un condensé MD5.
 */
class GeolocalisationPaysService
{
    private const URL_API = 'https://get.geojs.io/v1/ip/country/%s.json';

    private const DUREE_CACHE_SUCCES_HEURES = 24;

    private const DUREE_CACHE_ECHEC_MINUTES = 30;

    public function paysDepuisIp(?string $ip): ?string
    {
        $ip = trim((string) $ip);

        if (! $this->estIpPublique($ip)) {
            return null;
        }

        $cle = 'geo_pays_'.md5($ip);
        $enCache = Cache::get($cle);

        if (is_array($enCache)) {
            return $enCache['pays'] ?? null;
        }

        $pays = $this->resoudrePays($ip);

        if ($pays !== null) {
            Cache::put($cle, ['pays' => $pays], now()->addHours(self::DUREE_CACHE_SUCCES_HEURES));
        } else {
            Cache::put($cle, ['pays' => null], now()->addMinutes(self::DUREE_CACHE_ECHEC_MINUTES));
        }

        return $pays;
    }

    private function estIpPublique(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private function resoudrePays(string $ip): ?string
    {
        try {
            $reponse = Http::connectTimeout(2)
                ->timeout(3)
                ->acceptJson()
                ->get(sprintf(self::URL_API, $ip));

            if (! $reponse->successful()) {
                return null;
            }

            $codeIso = $reponse->json('country');

            return is_string($codeIso) ? PaysAfriqueOuest::paysDepuisCodeIso($codeIso) : null;
        } catch (\Throwable $e) {
            Log::warning('[Géolocalisation IP] '.$e->getMessage());

            return null;
        }
    }
}
