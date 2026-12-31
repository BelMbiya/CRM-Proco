<?php

namespace App\Http\Requests\Settings;

use App\Enums\LogoVariant;
use enshrined\svgSanitize\Sanitizer;
use finfo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Logo : PNG, WebP ou SVG, ≤ 1 Mo.
 *
 * Défense en profondeur (OWASP A08) :
 *  1. type réel détecté par le contenu (libmagic), pas par l'extension ni l'en-tête du client ;
 *  2. extension cohérente avec ce type ;
 *  3. images matricielles : décodage réel de l'image (un fichier forgé échoue) ;
 *  4. SVG : assainissement par liste blanche (scripts, événements, liens javascript, entités externes retirés).
 */
class UploadLogoRequest extends FormRequest
{
    private const MIME_TO_EXTENSION = [
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
    ];

    /** En dessous, l'icône serait floue sur les écrans à haute densité. */
    private const ICON_MIN_PIXELS = 48;

    private ?string $sanitizedContents = null;

    private string $detectedMime = '';

    public function authorize(): bool
    {
        return $this->user()?->can('manageSettings') ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'variant' => ['sometimes', 'string', Rule::enum(LogoVariant::class)],
            'logo' => [
                'required',
                'file',
                'max:1024',
                'mimetypes:'.implode(',', array_keys(self::MIME_TO_EXTENSION)),
                'extensions:'.implode(',', self::MIME_TO_EXTENSION),
            ],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Fichier illisible (envoi interrompu, mis en quarantaine par l'antivirus…) : refus propre, jamais une 500.
            $contents = @file_get_contents($this->logo()->getPathname());

            if ($contents === false || $contents === '') {
                $validator->errors()->add('logo', 'Le fichier envoyé est illisible.');

                return;
            }

            // Type réel déterminé sur les octets (libmagic), indépendamment de tout ce que fournit le client.
            $this->detectedMime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
            $detectedExtension = self::MIME_TO_EXTENSION[$this->detectedMime] ?? null;

            if ($detectedExtension === null || strtolower($this->logo()->getClientOriginalExtension()) !== $detectedExtension) {
                $validator->errors()->add('logo', 'Le contenu du fichier ne correspond pas à une image PNG, WebP ou SVG.');

                return;
            }

            if ($detectedExtension === 'svg') {
                $sanitized = (new Sanitizer)->sanitize($contents);

                if ($sanitized === false || ! str_contains($sanitized, '<svg')) {
                    $validator->errors()->add('logo', 'Ce fichier SVG est invalide.');

                    return;
                }

                $this->sanitizedContents = $sanitized;

                return;
            }

            $size = @getimagesizefromstring($contents);

            if ($size === false) {
                $validator->errors()->add('logo', 'Ce fichier n\'est pas une image valide.');

                return;
            }

            if ($this->variant() === LogoVariant::Icon && ($size[0] !== $size[1] || $size[0] < self::ICON_MIN_PIXELS)) {
                $validator->errors()->add('logo', 'L\'icône doit être carrée et mesurer au moins '.self::ICON_MIN_PIXELS.' pixels de côté.');

                return;
            }

            $this->sanitizedContents = $contents;
        }];
    }

    public function contents(): string
    {
        return (string) $this->sanitizedContents;
    }

    public function variant(): LogoVariant
    {
        return $this->enum('variant', LogoVariant::class) ?? LogoVariant::Light;
    }

    /**
     * Extension déduite du type réel (jamais du nom fourni par le client).
     */
    public function extension(): string
    {
        return self::MIME_TO_EXTENSION[$this->detectedMime] ?? 'bin';
    }

    private function logo(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('logo');
    }
}
