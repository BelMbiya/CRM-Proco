<?php

use App\Domain\Sla\BusinessCalendar;
use Carbon\CarbonImmutable;

/*
 * Calendrier ouvré : base de tous les délais SLA. Calcul pur, aucune dépendance.
 * Horaires de référence : lun.–ven. 08:00–17:00, sam. 08:00–12:00, dim. fermé (Kinshasa, UTC+1).
 */

function kinshasa(array $holidays = ['01-01', '06-30', '2026-12-24']): BusinessCalendar
{
    $week = [['08:00', '17:00']];

    return BusinessCalendar::fromConfig(
        ['1' => $week, '2' => $week, '3' => $week, '4' => $week, '5' => $week, '6' => [['08:00', '12:00']], '7' => []],
        $holidays,
        'Africa/Kinshasa',
    );
}

/** Heure locale de Kinshasa → instant UTC. */
function at(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Africa/Kinshasa')->utc();
}

function local(CarbonImmutable $instant): string
{
    return $instant->setTimezone('Africa/Kinshasa')->format('Y-m-d H:i');
}

describe('ajout de minutes ouvrées', function () {
    it('reste dans la journée quand c\'est possible', function () {
        expect(local(kinshasa()->addBusinessMinutes(at('2026-11-18 09:00'), 120)))->toBe('2026-11-18 11:00');
    });

    it('reporte au lendemain matin après la fermeture', function () {
        // mercredi 16:00 + 2 h = 1 h mercredi + 1 h jeudi
        expect(local(kinshasa()->addBusinessMinutes(at('2026-11-18 16:00'), 120)))->toBe('2026-11-19 09:00');
    });

    it('démarre à l\'ouverture si l\'appel arrive la nuit', function () {
        expect(local(kinshasa()->addBusinessMinutes(at('2026-11-18 22:30'), 60)))->toBe('2026-11-19 09:00');
    });

    it('saute le dimanche et respecte la demi-journée du samedi', function () {
        // samedi 11:00 + 3 h = 1 h samedi + 2 h lundi
        expect(local(kinshasa()->addBusinessMinutes(at('2026-11-21 11:00'), 180)))->toBe('2026-11-23 10:00');
    });

    it('saute les jours fériés récurrents et ponctuels', function () {
        // mardi 30 juin 2026 (Indépendance) : un appel du lundi 16:00 + 2 h finit le mercredi
        expect(local(kinshasa()->addBusinessMinutes(at('2026-06-29 16:00'), 120)))->toBe('2026-07-01 09:00');
        // jeudi 24 décembre 2026 (ponctuel)
        expect(local(kinshasa()->addBusinessMinutes(at('2026-12-23 16:30'), 60)))->toBe('2026-12-25 08:30');
    });

    it('zéro minute à l\'instant d\'un appel hors horaires = prochaine ouverture', function () {
        expect(local(kinshasa()->addBusinessMinutes(at('2026-11-22 10:00'), 0)))->toBe('2026-11-23 08:00');
    });

    it('traverse plusieurs jours pour les longs délais', function () {
        // 72 h ouvrées depuis lundi 08:00 = 8 jours de 9 h (sam. compte 4 h)
        $due = kinshasa()->addBusinessMinutes(at('2026-11-16 08:00'), 72 * 60);
        expect(kinshasa()->businessMinutesBetween(at('2026-11-16 08:00'), $due))->toBe(72 * 60);
    });
});

describe('durée ouvrée entre deux instants', function () {
    it('ne compte que les heures d\'ouverture', function () {
        expect(kinshasa()->businessMinutesBetween(at('2026-11-18 16:00'), at('2026-11-19 09:00')))->toBe(120);
        expect(kinshasa()->businessMinutesBetween(at('2026-11-21 11:00'), at('2026-11-23 10:00')))->toBe(180);
    });

    it('vaut zéro si la fin précède le début', function () {
        expect(kinshasa()->businessMinutesBetween(at('2026-11-19 09:00'), at('2026-11-18 09:00')))->toBe(0);
    });
});

describe('robustesse', function () {
    it('gère le changement d\'heure (Europe/Paris, 29 mars 2026)', function () {
        $week = [['08:00', '17:00']];
        $paris = BusinessCalendar::fromConfig(array_fill_keys(['1', '2', '3', '4', '5', '6', '7'], $week), [], 'Europe/Paris');

        $due = $paris->addBusinessMinutes(CarbonImmutable::parse('2026-03-28 16:00', 'Europe/Paris')->utc(), 120);
        expect($due->setTimezone('Europe/Paris')->format('Y-m-d H:i'))->toBe('2026-03-29 09:00');
    });

    it('🛡️ refuse un calendrier sans aucune heure d\'ouverture (délai infini)', function () {
        expect(fn () => BusinessCalendar::fromConfig(array_fill_keys(['1', '2', '3', '4', '5', '6', '7'], []), [], 'UTC'))
            ->toThrow(InvalidArgumentException::class);
    });

    it('🛡️ refuse des horaires incohérents', function (array $range) {
        expect(fn () => BusinessCalendar::fromConfig(['1' => [$range]], [], 'UTC'))->toThrow(InvalidArgumentException::class);
    })->with([[['17:00', '08:00']], [['25:00', '26:00']], [['8h', '17h']]]);
});
