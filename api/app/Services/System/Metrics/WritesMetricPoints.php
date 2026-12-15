<?php

namespace App\Services\System\Metrics;

/**
 * Marque un recorder qui écrit déjà ses compteurs dans system_metric_points : l'agrégation par
 * minute (crm:metrics:flush) ne doit alors pas les recopier (elle écraserait un incrément tardif).
 */
interface WritesMetricPoints {}
