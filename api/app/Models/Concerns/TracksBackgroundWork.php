<?php

namespace App\Models\Concerns;

/**
 * Cycle de vie d'une demande traitée en arrière-plan (exports, imports) : pending → processing →
 * terminé ou failed. Toutes les transitions sont des UPDATE conditionnels (compare-and-set) :
 * jamais de lecture-puis-écriture, donc ni double traitement ni écrasement d'un état final.
 *
 * Le modèle hôte déclare les constantes PENDING, PROCESSING et FAILED, et les colonnes d'échec.
 */
trait TracksBackgroundWork
{
    /**
     * Valeurs SQL brutes écrites lors d'une mise en échec (UPDATE direct : pas de casts Eloquent).
     *
     * @return array<string, mixed>
     */
    abstract public static function failureAttributes(string $reason): array;

    /**
     * Prise en charge atomique par un worker : null si la demande n'est plus en attente
     * (déjà prise par un autre worker, mise en échec, supprimée).
     */
    public static function claim(int $id): ?static
    {
        $claimed = static::query()
            ->whereKey($id)
            ->where('status', static::PENDING)
            ->update(['status' => static::PROCESSING, 'updated_at' => now()]);

        return $claimed === 1 ? static::query()->find($id) : null;
    }

    /**
     * Mise en échec d'une demande encore en cours ; un état final (prêt, terminé, échec) n'est jamais modifié.
     */
    public static function markFailed(int $id, string $reason): bool
    {
        return static::query()
            ->whereKey($id)
            ->whereIn('status', [static::PENDING, static::PROCESSING])
            ->update([...static::failureAttributes($reason), 'updated_at' => now()]) === 1;
    }
}
