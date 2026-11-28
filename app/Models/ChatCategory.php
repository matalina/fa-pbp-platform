<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A heading in the chat sidebar ("Game", "Community"). Channels sit
 * directly under it; there are no sub-channels.
 *
 * @property int $id
 * @property string $name
 * @property int $position
 */
#[Fillable(['name', 'position'])]
class ChatCategory extends Model
{
    /**
     * @return HasMany<ChatChannel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(ChatChannel::class, 'category_id');
    }
}
