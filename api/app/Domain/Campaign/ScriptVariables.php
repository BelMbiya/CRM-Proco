<?php

namespace App\Domain\Campaign;

/**
 * Variables du script d'appel (« Bonjour Mr/Mme XX… Mon nom est XXX » devient automatique).
 *
 * 🛡️ Liste blanche : un concepteur ne peut pas faire afficher une donnée arbitraire
 * (ex. `{user.password}`) ; une variable inconnue est refusée à l'enregistrement.
 * Le rendu est du TEXTE : l'interface ne l'interprète jamais comme du HTML.
 */
final class ScriptVariables
{
    /** Variable => valeur affichée quand la donnée manque (lecture naturelle au téléphone). */
    public const ALLOWED = [
        'client.nom' => 'Mr/Mme',
        'client.telephone' => '',
        'client.langue' => '',
        'agent.nom' => '',
        'agent.prenom' => '',
        'campagne.nom' => '',
        'campagne.periode' => '',
        'commanditaire' => '',
    ];

    private const PATTERN = '/\{([a-z]+(?:\.[a-z]+)?)\}/';

    /**
     * @return list<string> variables utilisées mais inconnues
     */
    public static function unknownIn(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);

        return array_values(array_unique(array_diff($matches[1], array_keys(self::ALLOWED))));
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function render(string $text, array $values): string
    {
        return (string) preg_replace_callback(self::PATTERN, function (array $match) use ($values): string {
            $name = $match[1];
            if (! array_key_exists($name, self::ALLOWED)) {
                return $match[0];
            }

            $value = trim((string) ($values[$name] ?? ''));

            return $value !== '' ? $value : self::ALLOWED[$name];
        }, $text);
    }
}
