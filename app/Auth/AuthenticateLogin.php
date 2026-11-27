<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Signs a member in with their username or email address plus password.
 */
class AuthenticateLogin
{
    public function __invoke(Request $request): ?User
    {
        $identifier = trim((string) $request->input('login'));
        $password = (string) $request->input('password');

        if ($identifier === '' || $password === '') {
            return null;
        }

        $user = self::findLogin($identifier);

        if ($user && $user->password !== null && Hash::check($password, $user->password)) {
            return $user;
        }

        return null;
    }

    /**
     * The login whose email or account name matches, ignoring capitals.
     */
    public static function findLogin(string $identifier): ?User
    {
        $identifier = trim($identifier);

        return User::where('email', mb_strtolower($identifier))->first()
            ?? User::findByName($identifier);
    }
}
