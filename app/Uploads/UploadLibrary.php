<?php

namespace App\Uploads;

use App\Models\Upload;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Puts files into the shared library. Identical files share one stored
 * copy; each upload still gets its own row (who added it, its name).
 */
class UploadLibrary
{
    public const DEFAULT_MAX_KB = 10_240;

    public const DEFAULT_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'docx'];

    public function __construct(private SiteSettings $settings) {}

    public function maxKilobytes(): int
    {
        $value = filter_var($this->settings->get('upload_max_kb'), FILTER_VALIDATE_INT);

        return $value !== false && $value > 0 ? $value : self::DEFAULT_MAX_KB;
    }

    /**
     * @return list<string> allowed file extensions
     */
    public function allowedTypes(): array
    {
        $value = $this->settings->get('upload_types');

        return is_array($value) && $value !== [] ? array_values(array_map('strval', $value)) : self::DEFAULT_TYPES;
    }

    public function storeUploaded(User $user, UploadedFile $file): Upload
    {
        return $this->storeBytes(
            (string) file_get_contents($file->getRealPath()),
            $file->getClientOriginalName(),
            $file->getMimeType() ?: 'application/octet-stream',
            ['user_id' => $user->id, 'source' => Upload::SOURCE_UPLOAD],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes  extra columns (id, user_id, source, source_url, created_at…)
     */
    public function storeBytes(string $bytes, string $originalName, string $mime, array $attributes = []): Upload
    {
        $hash = hash('sha256', $bytes);
        $existing = Upload::query()->where('sha256', $hash)->first();
        $path = $existing?->path;

        if ($path === null || ! Storage::disk('public')->exists($path)) {
            $extension = $this->extension($originalName, $mime);
            $path = 'uploads/'.now()->format('Y/m').'/'.substr($hash, 0, 16).'-'.(Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'file').($extension ? ".{$extension}" : '');
            Storage::disk('public')->put($path, $bytes);
        }

        [$width, $height] = $this->dimensions($bytes, $mime);

        $upload = new Upload;
        $upload->forceFill([
            'disk' => 'public',
            'path' => $path,
            'original_name' => mb_substr($originalName, 0, 250) ?: 'file',
            'mime' => $mime,
            'size' => strlen($bytes),
            'width' => $width,
            'height' => $height,
            'sha256' => $hash,
            ...$attributes,
        ])->save();

        return $upload;
    }

    /**
     * Removes an upload; its stored file goes once nothing else uses it.
     */
    public function delete(Upload $upload): void
    {
        $shared = Upload::query()->where('path', $upload->path)->whereKeyNot($upload->id)->exists();
        $upload->delete();

        if (! $shared) {
            Storage::disk($upload->disk)->delete($upload->path);
        }
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function dimensions(string $bytes, string $mime): array
    {
        if (! str_starts_with($mime, 'image/')) {
            return [null, null];
        }

        $size = @getimagesizefromstring($bytes);

        return $size ? [(int) $size[0], (int) $size[1]] : [null, null];
    }

    private function extension(string $name, string $mime): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($extension !== '' && preg_match('/^[a-z0-9]{1,8}$/', $extension)) {
            return $extension;
        }

        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => '',
        };
    }
}
