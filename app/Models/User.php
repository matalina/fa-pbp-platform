<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\Permission;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A login. It is also the member's account identity: the name, avatar and
 * signature shown when they post as themselves rather than a character.
 *
 * @property int $id
 * @property string $name
 * @property string|null $name_key
 * @property Carbon|null $name_changed_at
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property int|null $mybb_uid
 * @property string|null $legacy_password
 * @property string|null $legacy_salt
 * @property string|null $legacy_password_type
 * @property string|null $avatar
 * @property string|null $signature
 * @property bool $is_admin
 * @property bool $bypass_approval
 * @property ApprovalStatus $approval_status
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 * @property string|null $approval_note
 * @property Carbon|null $deleted_member_at
 * @property Carbon|null $birthdate
 * @property string|null $rules_version
 * @property Carbon|null $rules_accepted_at
 * @property string|null $terms_version
 * @property Carbon|null $terms_accepted_at
 * @property string|null $appearance
 * @property string|null $timezone
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $forums_read_at
 * @property Carbon|null $last_active_at
 * @property Carbon|null $last_visit_at
 * @property bool $subscribe_on_post
 * @property array<int, string>|null $notifications_off
 * @property bool $hide_online
 * @property Carbon|null $welcomed_at
 * @property int|null $merged_into_id
 * @property Carbon|null $banned_at
 * @property string|null $ban_reason
 * @property int|null $banned_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'avatar', 'signature', 'timezone'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'name_key', 'birthdate', 'legacy_password', 'legacy_salt', 'legacy_password_type', 'forums_read_at', 'last_active_at', 'last_visit_at'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @var Collection<int, Permission>|null */
    private ?Collection $permissionCache = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'name_changed_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'bypass_approval' => 'boolean',
            'approval_status' => ApprovalStatus::class,
            'approved_at' => 'datetime',
            'deleted_member_at' => 'datetime',
            'birthdate' => 'date',
            'rules_accepted_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'forums_read_at' => 'datetime',
            'last_active_at' => 'datetime',
            'last_visit_at' => 'datetime',
            'subscribe_on_post' => 'boolean',
            'notifications_off' => 'array',
            'hide_online' => 'boolean',
            'welcomed_at' => 'datetime',
            'banned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            $user->name = trim((string) preg_replace('/\s+/u', ' ', $user->name));
            // Deleted members all share one display name and hold no name.
            $user->name_key = $user->deleted_member_at === null ? self::keyFor($user->name) : null;
        });
    }

    /**
     * Fortify reads the login field ("username or email") off the user, for
     * example to label the two-factor QR code: the email, or the name.
     *
     * @return Attribute<string, never>
     */
    protected function login(): Attribute
    {
        return Attribute::get(fn () => $this->email ?? $this->name);
    }

    /**
     * The key that makes account names unique, ignoring capitals.
     */
    public static function keyFor(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    public static function findByName(string $name): ?self
    {
        return static::where('name_key', self::keyFor($name))->first();
    }

    /**
     * @return HasMany<Character, $this>
     */
    public function characters(): HasMany
    {
        return $this->hasMany(Character::class);
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->withTimestamps();
    }

    /**
     * The account's profile page. Addresses use the id, so renames keep old links working.
     */
    public function profileUrl(): string
    {
        return "/members/{$this->id}/".(Str::slug($this->name) ?: 'member');
    }

    public function isApproved(): bool
    {
        return $this->approval_status === ApprovalStatus::Approved && ! $this->isDeletedMember();
    }

    /**
     * A member who left: the login stays for their characters and posts, with
     * no personal data, and can never sign in.
     */
    public function isDeletedMember(): bool
    {
        return $this->deleted_member_at !== null;
    }

    /**
     * An imported member who hasn't been through the Welcome back page.
     */
    public function needsWelcome(): bool
    {
        return $this->mybb_uid !== null && $this->welcomed_at === null && ! $this->isDeletedMember();
    }

    /**
     * What the Welcome back page can't let them skip: a birthdate and the
     * Rules and Terms agreement.
     */
    public function hasRequiredWelcome(): bool
    {
        return $this->birthdate !== null && $this->rules_version !== null && $this->terms_version !== null;
    }

    public function inGroup(string $slug): bool
    {
        return $this->groups->contains('slug', $slug);
    }

    /**
     * Staff: admins and members of the Staff group.
     */
    public function isStaff(): bool
    {
        return $this->is_admin || $this->inGroup(Group::STAFF);
    }

    /**
     * @return Collection<int, Permission>
     */
    public function permissions(): Collection
    {
        if ($this->is_admin) {
            /** @var Collection<int, Permission> $all */
            $all = collect(Permission::cases());

            return $all;
        }

        return $this->permissionCache ??= DB::table('group_permissions')
            ->join('group_user', 'group_user.group_id', '=', 'group_permissions.group_id')
            ->where('group_user.user_id', $this->id)
            ->distinct()
            ->pluck('permission')
            ->map(fn (string $value): ?Permission => Permission::tryFrom($value))
            ->filter()
            ->values();
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->permissions()->contains($permission);
    }

    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
        $this->unsetRelation('groups');
    }

    /**
     * When the member may next rename their account, or null if they can now.
     */
    public function nextRenameAt(): ?Carbon
    {
        if ($this->name_changed_at === null) {
            return null;
        }

        $next = $this->name_changed_at->add((string) config('fa.accounts.rename_interval', '1 month'));

        return $next->isFuture() ? Carbon::instance($next) : null;
    }

    public function canRenameAccount(): bool
    {
        return $this->nextRenameAt() === null;
    }
}
