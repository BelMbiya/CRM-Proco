<?php

namespace App\Actions\Settings;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Remplace (ou retire) le logo de l'instance, stocké dans public/images/branding/.
 *
 * - Nom de fichier aléatoire : jamais le nom fourni par l'utilisateur (traversée, collisions, XSS).
 * - Le nouveau fichier est écrit avant la transaction ; si elle échoue, il est supprimé.
 * - L'ancien fichier n'est supprimé qu'après le commit : aucune page ne pointe vers un fichier absent.
 */
class ReplaceLogo
{
    private const DIRECTORY = 'branding';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  string|null  $contents  contenu déjà validé (et assaini pour un SVG) ; null = retirer le logo
     */
    public function handle(User $actor, ?string $contents, ?string $extension): ?string
    {
        $newPath = null;

        if ($contents !== null && $extension !== null) {
            $newPath = self::DIRECTORY.'/logo-'.Str::lower(Str::random(24)).'.'.$extension;
            $this->disk()->put($newPath, $contents, 'public');
        }

        try {
            $oldPath = DB::transaction(function () use ($actor, $newPath): ?string {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['crm.settings']);

                /** @var string|null $oldPath */
                $oldPath = $this->settings->get(Setting::LogoPath);

                $this->settings->put([Setting::LogoPath->value => $newPath], $actor);
                $this->audit->record(
                    $newPath === null ? 'settings.logo.removed' : 'settings.logo.updated',
                    changes: ['before' => ['logo_path' => $oldPath], 'after' => ['logo_path' => $newPath]],
                    actor: $actor,
                );

                return $oldPath;
            }, attempts: 3);
        } catch (Throwable $e) {
            if ($newPath !== null) {
                $this->disk()->delete($newPath);
            }

            throw $e;
        }

        if ($oldPath !== null && $oldPath !== $newPath) {
            DB::afterCommit(fn () => $this->disk()->delete($oldPath));
        }

        return $newPath === null ? null : $this->disk()->url($newPath);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('public_images');
    }
}
