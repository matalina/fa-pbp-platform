<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Signs a member in with their username or email address plus password.
 * Imported members can use their old forum password (and their old forum
 * name) once; it is then upgraded to a modern hash.
 */
class AuthenticateLogin
{
    private const RESOLVED = 'fa.authenticated-login';

    public function __construct(private LegacyPasswords $legacy) {}

    /**
     * Fortify calls this more than once per login request (the two-factor
     * check, then the sign-in), so the result is kept on the request: an old
     * password is upgraded on the first call and would not match again.
     */
    public function __invoke(Request $request): ?User
    {
        if ($request->attributes->has(self::RESOLVED)) {
            return $request->attributes->get(self::RESOLVED);
        }

        $user = $this->resolve($request);

        // A banned login is told so, but only once its password is right.
        if ($user?->banned_at !== null) {
            throw ValidationException::withMessages(['login' => 'This account is banned.']);
        }

        $request->attributes->set(self::RESOLVED, $user);

        return $user;
    }

    private function resolve(Request $request): ?User
    {
        $identifier = trim((string) $request->input('login'));
        $password = (string) $request->input('password');

        if ($identifier === '' || $password === '') {
            return null;
        }

        $user = self::findLogin($identifier);

        // Deleted members, and old logins whose character was claimed, can't sign in.
        if ($user?->isDeletedMember() || $user?->merged_into_id !== null) {
            return null;
        }

        if ($user && $user->password !== null) {
            return Hash::check($password, $user->password) ? $user : null;
        }

        if ($user && $this->legacy->verifyLogin($user, $password)) {
            $this->legacy->upgrade($user, $password);

            return $user;
        }

        $owner = $this->legacy->loginForCharacter($identifier, $password);

        if ($owner) {
            $this->legacy->upgrade($owner, $password);

            return $owner;
        }

        return null;
    }

    /**
     * The login whose email or account name matches, ignoring capitals.
     */
    public static function findLogin(string $identifier): ?User
    {
        $identifier = trim($identifier);

        $user = User::where('email', mb_strtolower($identifier))->first() ?? User::findByName($identifier);

        return $user?->isDeletedMember() ? null : $user;
    }
}
