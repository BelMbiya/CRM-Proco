<?php

namespace App\Services\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

/**
 * TOTP (RFC 6238) + codes de récupération, sûrs en concurrence :
 *  - TOTP : compare-and-set atomique sur le dernier pas de temps accepté → un code n'est
 *    accepté qu'une fois, même si deux requêtes parallèles le présentent simultanément ;
 *  - codes de récupération : lecture sous verrou de ligne dans une transaction.
 */
class TwoFactorAuthenticator
{
    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function otpauthUrl(User $user, #[SensitiveParameter] string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('crm.two_factor.issuer'), $user->email, $secret);
    }

    public function qrCodeSvg(string $otpauthUrl): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($otpauthUrl);
    }

    /**
     * @return list<string> codes au format xxxxx-xxxxx (≈ 51 bits d'entropie chacun)
     */
    public function generateRecoveryCodes(): array
    {
        return array_map(
            fn () => Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5)),
            range(1, (int) config('crm.two_factor.recovery_codes')),
        );
    }

    /**
     * Vérifie un code TOTP et le consomme de façon atomique.
     */
    public function verifyTotp(User $user, #[SensitiveParameter] string $code): bool
    {
        $secret = $user->two_factor_secret;

        if ($secret === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $timestep = $this->google2fa->verifyKeyNewer($secret, $code, $user->two_factor_last_timestep ?? 0);

        if (! is_int($timestep)) {
            return false;
        }

        // Compare-and-set : seule la première requête qui fait avancer le pas de temps gagne.
        $won = User::query()
            ->whereKey($user->getKey())
            ->where(fn ($q) => $q->whereNull('two_factor_last_timestep')->orWhere('two_factor_last_timestep', '<', $timestep))
            ->update(['two_factor_last_timestep' => $timestep]);

        if ($won !== 1) {
            return false;
        }

        $user->forceFill(['two_factor_last_timestep' => $timestep])->syncOriginalAttribute('two_factor_last_timestep');

        return true;
    }

    /**
     * Consomme un code de récupération (usage unique) sous verrou de ligne.
     */
    public function consumeRecoveryCode(User $user, #[SensitiveParameter] string $code): bool
    {
        $code = Str::lower(trim($code));

        return DB::transaction(function () use ($user, $code): bool {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $codes = $locked->two_factor_recovery_codes ?? [];
            $remaining = array_values(array_filter($codes, fn (string $c) => ! hash_equals($c, $code)));

            if (count($remaining) === count($codes)) {
                return false;
            }

            $locked->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $user->forceFill(['two_factor_recovery_codes' => $remaining])->syncOriginalAttribute('two_factor_recovery_codes');

            return true;
        }, attempts: 3);
    }
}
