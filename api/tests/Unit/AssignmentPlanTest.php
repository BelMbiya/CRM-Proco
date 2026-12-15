<?php

/*
 * Bases d'appel par agent (US-B2) — calcul pur de la répartition : combien de numéros chaque agent
 * reçoit. Parts égales, ou équilibrage (remplissage par le bas : les moins chargés d'abord).
 */

use App\Domain\Campaign\AssignmentPlan;

it('parts égales : le reste va aux premiers agents, un par un', function () {
    expect(AssignmentPlan::equal(10, [7, 8, 9]))->toBe([7 => 4, 8 => 3, 9 => 3])
        ->and(AssignmentPlan::equal(9, [7, 8, 9]))->toBe([7 => 3, 8 => 3, 9 => 3])
        ->and(AssignmentPlan::equal(2, [7, 8, 9]))->toBe([7 => 1, 8 => 1, 9 => 0]);
});

it('équilibrer : les agents les moins chargés reçoivent davantage, pour finir à égalité', function () {
    // Awa a déjà 10 numéros restants, Fatou 0, Jean 4 : 16 numéros à répartir → 10 chacun.
    expect(AssignmentPlan::balanced(16, [1 => 10, 2 => 0, 3 => 4]))->toBe([1 => 0, 2 => 10, 3 => 6]);
});

it('équilibrer : le surplus au-delà de l\'égalité se partage comme des parts égales', function () {
    // Égalité atteinte à 10 avec 16 numéros ; les 3 restants : +1 aux trois.
    expect(AssignmentPlan::balanced(19, [1 => 10, 2 => 0, 3 => 4]))->toBe([1 => 1, 2 => 11, 3 => 7]);
});

it('équilibrer : trop peu de numéros, seuls les moins chargés en reçoivent', function () {
    expect(AssignmentPlan::balanced(3, [1 => 10, 2 => 0, 3 => 4]))->toBe([1 => 0, 2 => 3, 3 => 0]);
});

it('la somme distribuée est toujours exactement le nombre disponible', function (int $available, array $loads) {
    expect(array_sum(AssignmentPlan::balanced($available, $loads)))->toBe($available)
        ->and(array_sum(AssignmentPlan::equal($available, array_keys($loads))))->toBe($available);
})->with([
    [0, [1 => 3, 2 => 5]],
    [1, [1 => 0, 2 => 0, 3 => 0]],
    [1000, [1 => 7, 2 => 900, 3 => 13, 4 => 0]],
    [37, [5 => 12]],
]);

it('refuse une répartition sans agent', function () {
    AssignmentPlan::equal(5, []);
})->throws(InvalidArgumentException::class);
