<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Actions\Settings\ReplaceLogo;
use App\Actions\Settings\UpdateSettings;
use App\Contracts\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Requests\Settings\UploadLogoRequest;
use App\Http\Resources\Settings\SettingsPresenter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SettingsController extends Controller
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Marque de l'instance (publique).
     *
     * Nom, couleur primaire et logo, pour la page de connexion ; langues proposées aux clients.
     * Servie depuis le cache.
     *
     * @unauthenticated
     *
     * @response array{data: array{company_name: string, primary_color: string, logo_url: string|null, customer_languages: list<array{code: string, label: string}>}}
     */
    public function branding(): JsonResponse
    {
        return response()->json(['data' => SettingsPresenter::branding($this->settings->all())]);
    }

    /**
     * Paramètres de l'instance.
     *
     * @response array{data: array{company_name: string, primary_color: string, timezone: string, ticket_reference_prefix: string, business_hours: array<string, list<list<string>>>, holidays: list<string>, sla_targets: array<string, array{first_response: int, resolution: int}>, customer_languages: list<array{code: string, label: string}>, logo_url: string|null}}
     */
    public function show(): JsonResponse
    {
        Gate::authorize('viewSettings');

        return response()->json(['data' => SettingsPresenter::full($this->settings->all())]);
    }

    /**
     * Modifier les paramètres (partiel).
     *
     * La couleur primaire doit offrir un contraste ≥ 4,5:1 avec du texte blanc (WCAG AA).
     *
     * @response array{data: array{company_name: string, primary_color: string, timezone: string, ticket_reference_prefix: string, business_hours: array<string, list<list<string>>>, holidays: list<string>, sla_targets: array<string, array{first_response: int, resolution: int}>, customer_languages: list<array{code: string, label: string}>, logo_url: string|null}}
     */
    public function update(UpdateSettingsRequest $request, UpdateSettings $action): JsonResponse
    {
        return response()->json(['data' => SettingsPresenter::full($action->handle($this->actor($request), $request->values()))]);
    }

    /**
     * Remplacer le logo (PNG, WebP ou SVG, ≤ 1 Mo).
     */
    public function uploadLogo(UploadLogoRequest $request, ReplaceLogo $action): JsonResponse
    {
        $url = $action->handle($this->actor($request), $request->contents(), $request->extension());

        return response()->json(['data' => ['logo_url' => $url]]);
    }

    /**
     * Retirer le logo.
     */
    public function removeLogo(Request $request, ReplaceLogo $action): Response
    {
        Gate::authorize('manageSettings');

        $action->handle($this->actor($request), null, null);

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
