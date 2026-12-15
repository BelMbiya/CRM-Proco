<?php

namespace App\Services\Tickets;

use App\Services\Tickets\Exceptions\RejectedAttachment;
use finfo;
use ZipArchive;

/**
 * Contrôle d'une pièce jointe sur son CONTENU (OWASP A08 — intégrité, A03 — injection).
 *
 * Strategy : une règle de vérification par famille de types (PDF, image, OOXML). Le type est
 * déterminé par libmagic sur les octets ; l'extension fournie doit correspondre ; puis chaque
 * famille applique son contrôle profond :
 *  - PDF : aucune action active (JavaScript, lancement, fichiers embarqués), même masquée par encodage ;
 *  - image : décodage réel ;
 *  - Word/Excel : paquet OOXML authentique, sans projet VBA ni contenu ActiveX, protégé des bombes ZIP.
 * Formats Office anciens (.doc/.xls), HTML, SVG, archives : refusés (porteurs de macros ou de scripts).
 */
class AttachmentInspector
{
    public const MAX_KILOBYTES = 10 * 1024;

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Type canonique => extensions acceptées. */
    private const ALLOWED = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        self::DOCX => ['docx'],
        self::XLSX => ['xlsx'],
    ];

    /** Types que libmagic peut renvoyer pour un paquet OOXML (selon la version de sa base). */
    private const OOXML_DETECTED = [self::DOCX, self::XLSX, 'application/zip', 'application/octet-stream'];

    /** Marqueurs d'actions actives dans un PDF. */
    private const PDF_ACTIVE = '#/(JavaScript|JS|Launch|EmbeddedFiles?|RichMedia|XFA|AcroForm\s*<<[^>]*/JS)\b#i';

    /** Garde-fous contre les bombes ZIP. */
    private const ZIP_MAX_ENTRIES = 2000;

    private const ZIP_MAX_UNCOMPRESSED = 100 * 1024 * 1024;

    /**
     * @return array{mime: string, extension: string}
     *
     * @throws RejectedAttachment
     */
    public function inspect(string $path, string $clientName): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false || $contents === '') {
            throw new RejectedAttachment('Le fichier envoyé est vide ou illisible.');
        }

        $extension = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
        $detected = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        $mime = $this->canonicalMime($detected, $extension);

        if ($mime === null || ! in_array($extension, self::ALLOWED[$mime], true)) {
            throw new RejectedAttachment('Type de fichier non accepté : PDF, image (JPEG, PNG, WebP), Word (.docx) ou Excel (.xlsx) uniquement.');
        }

        match ($mime) {
            'application/pdf' => $this->inspectPdf($contents),
            self::DOCX, self::XLSX => $this->inspectOoxml($path, $mime),
            default => $this->inspectImage($contents),
        };

        return ['mime' => $mime, 'extension' => $extension];
    }

    private function canonicalMime(string $detected, string $extension): ?string
    {
        if (in_array($detected, self::OOXML_DETECTED, true)) {
            return match ($extension) {
                'docx' => self::DOCX,
                'xlsx' => self::XLSX,
                default => null,
            };
        }

        return array_key_exists($detected, self::ALLOWED) ? $detected : null;
    }

    private function inspectPdf(string $contents): void
    {
        if (! str_starts_with($contents, '%PDF-')) {
            throw new RejectedAttachment('Ce fichier n\'est pas un PDF valide.');
        }

        // Les noms PDF peuvent être masqués par encodage hexadécimal (/J#61vaScript) : on les décode avant la recherche.
        $normalized = (string) preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn (array $m) => chr((int) hexdec($m[1]) & 0xFF), $contents);

        if (preg_match(self::PDF_ACTIVE, $normalized) === 1) {
            throw new RejectedAttachment('Ce PDF contient du contenu actif (script, lancement ou fichier embarqué) et a été refusé.');
        }
    }

    private function inspectImage(string $contents): void
    {
        if (@getimagesizefromstring($contents) === false) {
            throw new RejectedAttachment('Ce fichier n\'est pas une image valide.');
        }
    }

    private function inspectOoxml(string $path, string $mime): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RejectedAttachment('Ce document Office est invalide.');
        }

        try {
            if ($zip->numFiles > self::ZIP_MAX_ENTRIES) {
                throw new RejectedAttachment('Ce document Office est anormalement complexe.');
            }

            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = strtolower((string) ($stat['name'] ?? ''));
                $total += (int) ($stat['size'] ?? 0);

                if (str_ends_with($name, 'vbaproject.bin') || str_contains($name, 'activex') || str_ends_with($name, 'vbadata.xml')) {
                    throw new RejectedAttachment('Ce document contient des macros ou des contrôles actifs et a été refusé.');
                }
            }

            if ($total > self::ZIP_MAX_UNCOMPRESSED) {
                throw new RejectedAttachment('Ce document Office est anormalement volumineux une fois décompressé.');
            }

            $types = (string) $zip->getFromName('[Content_Types].xml');
            $expected = $mime === self::DOCX ? 'wordprocessingml.document.main+xml' : 'spreadsheetml.sheet.main+xml';

            if (! str_contains($types, $expected) || stripos($types, 'macroEnabled') !== false) {
                throw new RejectedAttachment('Ce document Office est invalide ou contient des macros.');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Nom d'affichage sûr : sans chemin, sans caractère de contrôle ni balisage, extension réelle.
     */
    public static function displayName(string $clientName, string $extension): string
    {
        $base = pathinfo(str_replace('\\', '/', $clientName), PATHINFO_FILENAME);
        $base = (string) preg_replace('/[^\p{L}\p{N} ._()-]+/u', '', $base);
        $base = trim((string) preg_replace('/\s+/', ' ', $base), ' .-');
        $base = mb_substr($base === '' ? 'piece-jointe' : $base, 0, 120);

        return "{$base}.{$extension}";
    }
}
