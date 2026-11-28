<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Contact staff": a new private message to the staff account (the
 * Ascendancy). Visitors log in or join first and come back here.
 */
class ContactStaffController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        if ($request->user() === null) {
            return redirect()->guest('/login');
        }

        $staff = User::findByName((string) config('fa.defaults.contact_account', 'Ascendancy'));

        return redirect($staff !== null && $staff->id !== $request->user()->id
            ? "/messages/new?to={$staff->id}"
            : '/messages/new');
    }
}
