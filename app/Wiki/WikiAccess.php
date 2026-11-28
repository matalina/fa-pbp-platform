<?php

namespace App\Wiki;

use App\Enums\Permission;
use App\Models\Character;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what with block-editor pages. Every wiki page is public;
 * Wiki editors (and admins) edit them, and only they and staff may add
 * the HTML block. A character's bio page is edited by its owner and by
 * staff who approve characters, without the HTML block.
 */
class WikiAccess
{
    public function editsWiki(?User $user): bool
    {
        return $user !== null && $user->isApproved() && $user->hasPermission(Permission::EditWiki);
    }

    /**
     * Main site pages: Site editors and admins (staff without the
     * permission don't).
     */
    public function editsSitePages(?User $user): bool
    {
        return $user !== null && $user->isApproved() && $user->hasPermission(Permission::EditSitePages);
    }

    public function usesHtmlBlock(?User $user): bool
    {
        return $user !== null && $user->isApproved()
            && ($user->hasPermission(Permission::EditWiki) || $user->hasPermission(Permission::EditSitePages));
    }

    public function editsBio(?User $user, Character $character): bool
    {
        return $user !== null && ! $user->isDeletedMember() && Gate::forUser($user)->allows('update', $character);
    }
}
