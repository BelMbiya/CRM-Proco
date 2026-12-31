<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Actions\Settings\ReplaceLogo;
use App\Actions\Settings\UpdateSettings;
use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\RemoveLogoRequest;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Requests\Settings\UploadLogoRequest;
use App\Http\Resources\Settings\SettingsPresenter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SettingsController extends Controller
{
    /** Types servis (le nom de fichier est généré par l'API : jamais celui de l'utilisateur). */
    private const LOGO_TYPES = ['png' => 'image/png', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Marque de l'instance (publique).
     *
     * Nom, couleur primaire et logo, pour la page de connexion ; langues proposées aux clients.
     * Servie depuis le cache.
     *
     * @unauthenticated
     *
     * @response array{data: array{company_name: string, primary_color: string, accent_color: string|null, logo_url: string|null, logo_dark_url: string|null, favicon_url: string|null, customer_languages: list<array{code: string, label: string}>}}
     */
    public function branding(): JsonResponse
    {
        return response()->json(['data' => SettingsPresenter::branding($this->settings->all())]);
    }

    /**
     * Paramètres de l'instance.
     *
     * @response array{data: array{company_name: string, primary_color: string, accent_color: string|null, timezone: string, ticket_reference_prefix: string, business_hours: array<string, list<list<string>>>, holidays: list<string>, sla_targets: array<string, array{first_response: int, resolution: int}>, customer_languages: list<array{code: string, label: string}>, logo_url: string|null, logo_dark_url: string|null, favicon_url: string|null}}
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
     * @response array{data: array{company_name: string, primary_color: string, accent_color: string|null, timezone: string, ticket_reference_prefix: string, business_hours: array<string, list<list<string>>>, holidays: list<string>, sla_targets: array<string, array{first_response: int, resolution: int}>, customer_languages: list<array{code: string, label: string}>, logo_url: string|null, logo_dark_url: string|null, favicon_url: string|null}}
     */
    public function update(UpdateSettingsRequest $request, UpdateSettings $action): JsonResponse
    {
        return response()->json(['data' => SettingsPresenter::full($action->handle($this->actor($request), $request->values()))]);
    }

    /**
     * Remplacer un logo ou l'icône de l'onglet (PNG, WebP ou SVG, ≤ 1 Mo).
     *
     * `variant` : `light` (défaut), `dark`, ou `icon` (favicon : image carrée, 48 pixels au moins).
     */
    public function uploadLogo(UploadLogoRequest $request, ReplaceLogo $action): JsonResponse
    {
        $url = $action->handle($this->actor($request), $request->contents(), $request->extension(), $request->variant());

        return response()->json(['data' => ['logo_url' => $url]]);
    }

    /**
     * Logo de l'instance (public), pour l'insérer dans les PDF générés par le navigateur.
     *
     * `variant` : `light` (défaut) ou `dark` ; sans logo sombre, le logo clair. 404 sans logo.
     *
     * @unauthenticated
     */
    public function logo(Request $request): StreamedResponse
    {
        $variant = $request->validate(['variant' => ['sometimes', 'string', 'in:light,dark']])['variant'] ?? 'light';
        $path = ($variant === 'dark' ? $this->settings->get(Setting::LogoDarkPath) : null) ?? $this->settings->get(Setting::LogoPath);
        $disk = Storage::disk('public_images');

        if (! is_string($path) || ! $disk->exists($path)) {
            throw new NotFoundHttpException;
        }

        return $disk->response($path, null, [
            'Content-Type' => self::LOGO_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Retirer un logo (`variant` : `light` par défaut, `dark` ou `icon`).
     */
    public function removeLogo(RemoveLogoRequest $request, ReplaceLogo $action): Response
    {
        $action->handle($this->actor($request), null, null, $request->variant());

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
