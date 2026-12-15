<?php

namespace App\Domain\Campaign;

use InvalidArgumentException;

/**
 * Combien de numéros chaque agent reçoit lors d'une répartition (US-B2). Calcul pur, sans base de
 * données : la répartition effective (AgentBaseManager) applique ce plan en une seule requête.
 */
final class AssignmentPlan
{
    /**
     * Parts égales ; le reste va aux premiers agents, un par un.
     *
     * @param  list<int>  $agents
     * @return array<int, int> agent => nombre
     */
    public static function equal(int $available, array $agents): array
    {
        if ($agents === []) {
            throw new InvalidArgumentException('Au moins un agent est nécessaire.');
        }

        $count = count($agents);
        $share = intdiv($available, $count);
        $rest = $available % $count;
        $plan = [];

        foreach ($agents as $index => $agent) {
            $plan[$agent] = $share + ($index < $rest ? 1 : 0);
        }

        return $plan;
    }

    /**
     * Équilibrage par remplissage par le bas : les agents les moins chargés (numéros restants)
     * reçoivent d'abord, jusqu'à une charge commune ; le surplus se partage à parts égales.
     *
     * @param  array<int, int>  $remaining  agent => numéros restants dans sa base
     * @return array<int, int> agent => nombre
     */
    public static function balanced(int $available, array $remaining): array
    {
        if ($remaining === []) {
            throw new InvalidArgumentException('Au moins un agent est nécessaire.');
        }

        $plan = array_fill_keys(array_keys($remaining), 0);
        $loads = $remaining;
        asort($loads);
        $left = $available;

        while ($left > 0) {
            $level = min($loads);
            $lowest = array_keys(array_filter($loads, fn (int $load) => $load === $level));
            $above = array_filter($loads, fn (int $load) => $load > $level);
            // Monter tous les moins chargés jusqu'au palier suivant, ou distribuer ce qui reste.
            $step = $above === [] ? PHP_INT_MAX : min($above) - $level;
            $needed = $step === PHP_INT_MAX ? PHP_INT_MAX : $step * count($lowest);

            if ($needed <= $left) {
                foreach ($lowest as $agent) {
                    $plan[$agent] += $step;
                    $loads[$agent] += $step;
                }
                $left -= $needed;

                continue;
            }

            foreach (self::equal($left, $lowest) as $agent => $count) {
                $plan[$agent] += $count;
            }
            $left = 0;
        }

        return $plan;
    }
}
