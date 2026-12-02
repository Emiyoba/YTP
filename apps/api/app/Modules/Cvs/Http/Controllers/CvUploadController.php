<?php

namespace App\Modules\Cvs\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cvs\Http\Resources\CvResource;
use App\Modules\Cvs\Services\CvService;
use App\Modules\Cvs\Services\CvUploads;
use App\Modules\Documents\Support\FileInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Uploading a CV file (PDF or DOCX) as a new series or as the next version of an uploaded series
 * (M2 Stage 7, D-041, D-094). The file is checked for viruses first; only a clean file becomes a version.
 */
class CvUploadController extends Controller
{
    public function __construct(
        private readonly CvUploads $uploads,
        private readonly CvService $cvs,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate(['title' => ['required', 'string', 'max:80', 'regex:/\S/']] + $this->fileRules(), $this->messages());
        $type = $this->inspect($request);

        return $this->guard(fn () => (new CvResource($this->uploads->uploadNew($request->user(), trim((string) $request->input('title')), $request->file('file'), $type)->load('versions', 'pendingDocument')))
            ->response()->setStatusCode(201));
    }

    public function storeVersion(Request $request, string $cv): JsonResponse
    {
        $model = $this->cvs->findOwned($request->user(), $cv);
        $request->validate($this->fileRules(), $this->messages());
        $type = $this->inspect($request);

        return $this->guard(fn () => (new CvResource($this->uploads->uploadVersion($request->user(), $model, $request->file('file'), $type)->load('versions', 'pendingDocument')))
            ->response()->setStatusCode(202));
    }

    /** @return array<string, mixed> */
    private function fileRules(): array
    {
        return ['file' => ['required', 'file', 'max:'.intdiv((int) config('documents.max_file_bytes'), 1024)]];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['file.max' => 'The file must be 5 MB or smaller.', 'title.regex' => 'Give the CV a title.'];
    }

    /** @return array{extension: string, mime: string} */
    private function inspect(Request $request): array
    {
        $file = $request->file('file');
        if ((int) $file->getSize() < 1) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        $type = FileInspector::detect($file, 'cv_types');
        if ($type === null) {
            throw ValidationException::withMessages([
                'file' => 'Choose a PDF or Word (DOCX) file without macros. The file\'s contents must match its type.',
            ]);
        }

        return $type;
    }

    /** Validation and HTTP errors pass through; anything else (storage down) is reported and shown simply. */
    private function guard(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            abort(503, 'The CV could not be stored. Please try again.');
        }
    }
}
