<?php

namespace App\Http\Controllers\Chat;

use App\Chat\ChatAccess;

/**
 * One ChatAccess per request. Controllers are kept between requests by
 * the router (in tests and long-running workers), so chat's access
 * rules are never injected through a constructor, where they would go
 * stale.
 */
trait ResolvesChatAccess
{
    protected function chat(): ChatAccess
    {
        $attributes = request()->attributes;

        if (! $attributes->get(ChatAccess::class) instanceof ChatAccess) {
            $attributes->set(ChatAccess::class, app(ChatAccess::class));
        }

        return $attributes->get(ChatAccess::class);
    }
}
