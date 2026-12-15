<?php

namespace App\Services\System\Health;

/**
 * Un contrôle de santé (Strategy). Ajouter un contrôle = ajouter une classe et la déclarer dans
 * SystemHealth::CHECKS, sans toucher aux autres (OCP).
 */
interface HealthCheck
{
    public function key(): string;

    public function label(): string;

    public function run(): CheckResult;
}
