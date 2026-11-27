<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Another life a character lived, as the Statistics page lists them:
 * Jole (2nd Age). Past-life wiki pages come with the wiki.
 *
 * @property int $id
 * @property int $character_id
 * @property string $name
 * @property string|null $age_label
 * @property int $position
 */
class CharacterOtherLife extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function label(): string
    {
        return $this->age_label ? "{$this->name} ({$this->age_label})" : $this->name;
    }
}
