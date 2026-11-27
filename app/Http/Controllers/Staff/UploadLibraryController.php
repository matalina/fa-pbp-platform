<?php

namespace App\Http\Controllers\Staff;

use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Http\Controllers\UploadController;
use App\Models\Upload;
use App\Support\SiteSettings;
use App\Uploads\UploadLibrary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The shared uploads library for staff: browse, find and remove files, and
 * set the maximum file size and the allowed file types.
 */
class UploadLibraryController extends Controller
{
    public function index(Request $request, UploadLibrary $library): Response
    {
        $search = trim((string) $request->query('q', ''));
        $source = (string) $request->query('source', '');

        $uploads = Upload::query()->with('user')
            ->when($search !== '', fn (Builder $query) => $query->where('original_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->when($source !== '', fn (Builder $query) => $query->where('source', $source))
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        return Inertia::render('staff/Uploads', [
            'uploads' => $uploads->getCollection()->map(fn (Upload $upload) => [
                ...$upload->toCard(),
                'by' => $upload->user_id ? Identity::accountName($upload->user) : 'Imported',
                'source' => $upload->source,
                'addedAt' => $upload->created_at?->toIso8601String(),
                'downloads' => $upload->downloads,
            ])->values()->all(),
            'pagination' => ['current' => $uploads->currentPage(), 'last' => $uploads->lastPage(), 'total' => $uploads->total()],
            'filters' => ['q' => $search, 'source' => $source],
            'limits' => ['maxKb' => $library->maxKilobytes(), 'types' => implode(', ', $library->allowedTypes())],
            'totalSize' => (int) Upload::query()->sum('size'),
        ]);
    }

    public function destroy(Upload $upload, UploadLibrary $library): RedirectResponse
    {
        $library->delete($upload);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Removed {$upload->original_name}."]);

        return back();
    }

    public function limits(Request $request, SiteSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'max_kb' => ['required', 'integer', 'between:100,102400'],
            'types' => ['required', 'string', 'max:500'],
        ], [], ['max_kb' => 'maximum size']);

        $types = collect(preg_split('/[\s,]+/', strtolower($data['types'])) ?: [])
            ->map(fn (string $type) => ltrim(trim($type), '.'))
            ->filter(fn (string $type) => preg_match('/^[a-z0-9]{1,8}$/', $type) && ! in_array($type, UploadController::FORBIDDEN_TYPES, true))
            ->unique()->values()->all();

        if ($types === []) {
            return back()->withErrors(['types' => 'List at least one file type, such as jpg or png.']);
        }

        $settings->set('upload_max_kb', (int) $data['max_kb']);
        $settings->set('upload_types', $types);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Upload limits saved.']);

        return back();
    }
}
