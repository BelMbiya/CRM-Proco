<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Models\User;
use Illuminate\Http\Response;

class PasswordController extends Controller
{
    /**
     * Changer son mot de passe.
     *
     * Les autres sessions de l'utilisateur sont révoquées ; la session courante reste ouverte.
     */
    public function __invoke(UpdatePasswordRequest $request, ChangePassword $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->handle($user, $request->string('password')->toString(), $request->session()->getId());

        return response()->noContent();
    }
}
