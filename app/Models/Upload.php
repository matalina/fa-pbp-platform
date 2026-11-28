<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A file in the shared uploads library.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property string $sha256
 * @property string $source
 * @property string|null $source_url
 * @property string|null $source_hash
 * @property int $downloads
 * @property Carbon|null $created_at
 */
class Upload extends Model
{
    public const SOURCE_UPLOAD = 'upload';

    public const SOURCE_MYBB_ATTACHMENT = 'mybb-attachment';

    public const SOURCE_MYBB_AVATAR = 'mybb-avatar';

    public const SOURCE_REMOTE_IMAGE = 'remote-image';

    /** The WordPress media library (the old wiki and site). */
    public const SOURCE_WORDPRESS = 'wordpress';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    /**
     * The file's own address (served straight from storage).
     */
    public function url(): string
    {
        // Site-relative, so posts keep working on any domain.
        return '/storage/'.ltrim($this->path, '/');
    }

    /**
     * The address [attachment=N] and download links use.
     */
    public function pageUrl(): string
    {
        return "/files/{$this->id}/".(Str::slug(pathinfo($this->original_name, PATHINFO_FILENAME)) ?: 'file');
    }

    public function humanSize(): string
    {
        return match (true) {
            $this->size >= 1_048_576 => round($this->size / 1_048_576, 1).' MB',
            $this->size >= 1024 => round($this->size / 1024).' KB',
            default => $this->size.' bytes',
        };
    }

    /**
     * @return array{id: int, name: string, url: string, pageUrl: string, isImage: bool, width: int|null, height: int|null, size: string, bbcode: string}
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'url' => $this->url(),
            'pageUrl' => $this->pageUrl(),
            'isImage' => $this->isImage(),
            'width' => $this->width,
            'height' => $this->height,
            'size' => $this->humanSize(),
            'bbcode' => "[attachment={$this->id}]",
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
