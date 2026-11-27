<?php

namespace App\Models;

use App\Enums\Permission;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A group of logins with a set of permissions.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_builtin
 */
#[Fillable(['name', 'slug', 'description'])]
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    public const STAFF = 'staff';

    public const WIKI_EDITORS = 'wiki-editors';

    protected function casts(): array
    {
        return ['is_builtin' => 'boolean'];
    }

    public static function staff(): self
    {
        return static::where('slug', self::STAFF)->firstOrFail();
    }

    public static function wikiEditors(): self
    {
        return static::where('slug', self::WIKI_EDITORS)->firstOrFail();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return Collection<int, Permission>
     */
    public function permissions(): Collection
    {
        return DB::table('group_permissions')->where('group_id', $this->id)->pluck('permission')
            ->map(fn (string $value) => Permission::tryFrom($value))
            ->filter()
            ->values();
    }

    public function grant(Permission ...$permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('group_permissions')->insertOrIgnore([
                'group_id' => $this->id,
                'permission' => $permission->value,
            ]);
        }
    }

    public function revoke(Permission ...$permissions): void
    {
        DB::table('group_permissions')->where('group_id', $this->id)
            ->whereIn('permission', array_map(fn (Permission $p) => $p->value, $permissions))
            ->delete();
    }
}
