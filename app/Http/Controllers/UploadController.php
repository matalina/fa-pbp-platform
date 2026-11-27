<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Uploads\UploadLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\File;

/**
 * Adding files to the shared library from the editor, reusing your own
 * uploads, and the /files/{id} address attachments link to.
 */
class UploadController extends Controller
{
    /** Never allowed, whatever staff choose: they could run script on this site. */
    public const FORBIDDEN_TYPES = ['svg', 'svgz', 'html', 'htm', 'xhtml', 'xml', 'js', 'mjs', 'php', 'phtml', 'exe'];

    public function store(Request $request, UploadLibrary $library): JsonResponse
    {
        $types = array_values(array_diff($library->allowedTypes(), self::FORBIDDEN_TYPES));

        $request->validate([
            'file' => ['required', File::types($types)->max($library->maxKilobytes())],
        ], [
            'file.max' => 'That file is too big: the limit is '.round($library->maxKilobytes() / 1024, 1).' MB.',
            'file.mimes' => 'That kind of file can’t be uploaded. Allowed: '.implode(', ', $types).'.',
        ]);

        $upload = $library->storeUploaded($request->user(), $request->file('file'));

        return response()->json($upload->toCard(), 201);
    }

    /**
     * Your own recent uploads, to reuse one.
     */
    public function mine(Request $request): JsonResponse
    {
        $uploads = Upload::query()->where('user_id', $request->user()->id)
            ->latest('id')->limit(48)->get();

        return response()->json($uploads->map(fn (Upload $upload) => $upload->toCard())->values());
    }

    public function show(int $upload): RedirectResponse
    {
        $model = Upload::query()->findOrFail($upload);
        Upload::query()->whereKey($model->id)->toBase()->increment('downloads');

        return redirect($model->url());
    }
}
