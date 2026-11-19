<?php

namespace App\Infrastructure\Security;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\NotPwnedVerifier;
use Throwable;

/**
 * Adapter HIBP (Have I Been Pwned) avec délai maximal et repli explicite.
 *
 * k-anonymat : seuls les 5 premiers caractères du SHA-1 quittent le serveur.
 * Indisponibilité : le mot de passe est accepté (les autres règles restent appliquées) et
 * l'événement est journalisé — un service tiers ne doit jamais bloquer la plateforme.
 */
class HibpPasswordVerifier extends NotPwnedVerifier
{
    /**
     * @param  string  $hashPrefix
     * @return Collection<int, string>
     */
    protected function search($hashPrefix)
    {
        try {
            $response = $this->factory
                ->withHeaders(['Add-Padding' => 'true'])
                ->timeout($this->timeout)
                ->connectTimeout($this->timeout)
                ->get('https://api.pwnedpasswords.com/range/'.$hashPrefix);
        } catch (Throwable $e) {
            Log::warning('HIBP indisponible : vérification des mots de passe compromis ignorée.', [
                'exception' => $e::class,
            ]);

            return new Collection;
        }

        if (! $response->successful()) {
            Log::warning('HIBP indisponible : vérification des mots de passe compromis ignorée.', [
                'status' => $response->status(),
            ]);

            return new Collection;
        }

        return Str::of($response->body())
            ->trim()
            ->explode("\n")
            ->filter(fn (string $line) => str_contains($line, ':'))
            ->map(fn (string $line): string => trim($line))
            ->values();
    }
}
