<?php

namespace App\Enums;

/**
 * One ability, granted to groups. Admins (a flag on the login) have them all.
 */
enum Permission: string
{
    case ApproveAccounts = 'approve-accounts';
    case ApproveCharacters = 'approve-characters';
    case ModerateForums = 'moderate-forums';
    case ModerateChat = 'moderate-chat';
    case EditWiki = 'edit-wiki';
    case EditSitePages = 'edit-site-pages';
    case ManageGroups = 'manage-groups';

    public function label(): string
    {
        return match ($this) {
            self::ApproveAccounts => 'Approve new accounts',
            self::ApproveCharacters => 'Approve characters',
            self::ModerateForums => 'Moderate forums',
            self::ModerateChat => 'Moderate chat',
            self::EditWiki => 'Edit the wiki',
            self::EditSitePages => 'Edit main site pages',
            self::ManageGroups => 'Manage groups',
        };
    }
}
