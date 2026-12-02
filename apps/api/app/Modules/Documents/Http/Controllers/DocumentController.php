<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Http\Resources\DocumentResource;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\MalwareScanner;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Documents\Support\FileInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The owner's private documents (M2 Stage 6, D-088). Every route acts only on
 * the signed-in user's own documents; anyone else's is 404.
 */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $documents) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = Document::visibleTo($user->id)->with('evidenceLinks')->orderByDesc('created_at')->get();

        return response()->json([
            'data' => DocumentResource::collection($rows),
            'meta' => $this->documents->quota($user) + ['scanner_available' => $this->scannerAvailable()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.intdiv((int) config('documents.max_file_bytes'), 1024)]], [
            'file.max' => 'The file must be 5 MB or smaller.',
        ]);
        $file = $request->file('file');
        if ((int) $file->getSize() < 1) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        $type = FileInspector::detect($file);
        if ($type === null) {
            throw ValidationException::withMessages([
                'file' => 'Choose a PDF, JPG or PNG file. The file\'s contents must match its type.',
            ]);
        }

        try {
            $document = $this->documents->upload($request->user(), $file, $type);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            abort(503, 'The document could not be stored. Please try again.');
        }

        return (new DocumentResource($document))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, string $document): Response
    {
        $this->documents->delete($request->user(), $this->documents->findOwned($request->user(), $document));

        return response()->noContent();
    }

    public function download(Request $request, string $document): JsonResponse
    {
        $model = $this->documents->findOwned($request->user(), $document);
        if (! $model->isUsable()) {
            return response()->json(['message' => $this->notReady($model)], $model->scan_status === Document::INFECTED ? 404 : 409);
        }

        return response()->json(['data' => $this->documents->issueDownload($request->user(), $model)]);
    }

    public function retry(Request $request, string $document): JsonResponse
    {
        $model = $this->documents->findOwned($request->user(), $document);
        $key = 'document-retry:'.$model->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('documents.manual_retries_per_day'))) {
            return response()->json(['message' => 'This document has been checked again three times today. Try again tomorrow.'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }
        $this->documents->retry($request->user(), $model);
        RateLimiter::hit($key, 86400);

        return response()->json(['data' => new DocumentResource($model->fresh())], 202);
    }

    /**
     * Streams a clean document to its owner. Reached only through a signed link
     * (5 minutes) and with the owner's session; re-checks everything at stream time.
     */
    public function content(Request $request, string $document): StreamedResponse
    {
        $model = Document::whereKey($document)->where('user_id', $request->user()->id)->first();
        abort_if($model === null || ! $model->isUsable(), 404);

        $stream = Storage::disk(config('documents.disk'))->readStream((string) $model->storage_key);
        abort_unless(is_resource($stream), 404);

        $name = (string) $model->original_name;
        $fallback = 'document.'.$model->extension;

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $model->mime_type,
            'Content-Length' => (string) $model->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function notReady(Document $document): string
    {
        return match ($document->scan_status) {
            Document::PENDING => 'This file is still being checked for security.',
            Document::FAILED => 'This file could not be checked, so it cannot be downloaded.',
            default => 'This file failed the security check and was removed.',
        };
    }

    /** Reported to the owner so the Documents tab can explain delays (cached briefly). */
    private function scannerAvailable(): bool
    {
        return Cache::remember('documents.scanner_available', 30, function (): bool {
            try {
                app(MalwareScanner::class)->ping();

                return true;
            } catch (Throwable) {
                return false;
            }
        });
    }
}
