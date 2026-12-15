<?php

namespace App\Http\Problems;

use App\Domain\Ticket\Exceptions\InvalidTicketTransition;
use App\Exceptions\Http\ProblemException;
use App\Support\Observability\RequestId;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Convertit toute exception en réponse RFC 9457 (application/problem+json).
 *
 * Règle de divulgation : le message d'une exception n'est renvoyé que pour les erreurs
 * client explicitement levées par le code (abort(409, '…')). Les 5xx ne divulguent rien
 * hors mode debug.
 */
class ProblemDetailsRenderer
{
    public const CONTENT_TYPE = 'application/problem+json';

    /**
     * @var array<int, array{0: string, 1: string}> statut => [slug de type, titre]
     */
    private const STATUSES = [
        400 => ['bad-request', 'Requête invalide.'],
        401 => ['unauthenticated', 'Authentification requise.'],
        403 => ['forbidden', 'Action non autorisée.'],
        404 => ['not-found', 'Ressource introuvable.'],
        405 => ['method-not-allowed', 'Méthode non autorisée.'],
        409 => ['conflict', 'Conflit avec l\'état actuel de la ressource.'],
        412 => ['precondition-failed', 'La ressource a été modifiée entre-temps.'],
        413 => ['payload-too-large', 'Contenu trop volumineux.'],
        419 => ['csrf-token-mismatch', 'Session expirée ou jeton CSRF invalide.'],
        422 => ['validation', 'Les données envoyées sont invalides.'],
        423 => ['locked', 'Ressource verrouillée.'],
        429 => ['too-many-requests', 'Trop de tentatives. Réessayez plus tard.'],
        500 => ['server-error', 'Une erreur interne est survenue.'],
        503 => ['service-unavailable', 'Service temporairement indisponible.'],
    ];

    /**
     * Statuts dont le message brut de l'exception n'est jamais renvoyé
     * (messages du framework, chemins de route, détails internes).
     */
    private const GENERIC_ONLY = [401, 403, 404, 405, 419, 429];

    public function __construct(private readonly bool $debug) {}

    public function render(Throwable $e, Request $request): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => $this->validation($e),
            $e instanceof AuthenticationException => $this->make(401),
            $e instanceof ProblemException => $this->make(
                $e->getStatusCode(),
                $e->getMessage(),
                extra: $e->extensions,
                headers: $e->getHeaders(),
                slug: $e->slug,
                title: $e->title,
            ),
            // Règle métier du circuit des tickets : message de domaine, sûr à afficher.
            $e instanceof InvalidTicketTransition => $this->make(
                409,
                $e->getMessage(),
                slug: 'invalid-ticket-transition',
                title: 'Action impossible dans l\'état actuel du ticket.',
            ),
            $e instanceof HttpExceptionInterface => $this->http($e),
            default => $this->serverError($e),
        };
    }

    private function validation(ValidationException $e): JsonResponse
    {
        return $this->make($e->status, extra: ['errors' => $e->errors()]);
    }

    private function http(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $message = trim($e->getMessage());

        $detail = ($message !== '' && $status < 500 && ! in_array($status, self::GENERIC_ONLY, true))
            ? $message
            : null;

        return $this->make($status, $detail, headers: $e->getHeaders());
    }

    private function serverError(Throwable $e): JsonResponse
    {
        $extra = $this->debug
            ? ['debug' => ['exception' => $e::class, 'message' => $e->getMessage()]]
            : [];

        return $this->make(500, extra: $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string|list<string>>  $headers
     */
    private function make(
        int $status,
        ?string $detail = null,
        array $extra = [],
        array $headers = [],
        ?string $slug = null,
        ?string $title = null,
    ): JsonResponse {
        [$defaultSlug, $defaultTitle] = self::STATUSES[$status] ?? ['about-blank', 'Erreur.'];
        $slug ??= $defaultSlug;
        $title ??= $defaultTitle;

        $body = [
            'type' => rtrim((string) config('crm.problem_base_uri'), '/').'/'.$slug,
            'title' => $title,
            'status' => $status,
            'detail' => $detail ?? $title,
        ] + $extra;

        // Erreur serveur : la référence à transmettre au support, retrouvable dans les logs (US-4.1).
        if ($status >= 500 && Context::has(RequestId::CONTEXT_KEY)) {
            $body['request_id'] = Context::get(RequestId::CONTEXT_KEY);
        }

        return new JsonResponse($body, $status, array_merge($headers, ['Content-Type' => self::CONTENT_TYPE]));
    }
}
