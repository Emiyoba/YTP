<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Services\CertificatePdf;
use App\Modules\Learning\Services\Certificates;
use App\Modules\Learning\Services\Enrolments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * M8.8 (D-253): the holder's certificates and the public verification. Only the holder reaches their certificate;
 * anyone else gets 404. The public view shows only the L6 fields.
 */
class CertificateController extends Controller
{
    public function __construct(private readonly Certificates $certificates) {}

    /** L1, L3: issue the enrolment's certificate or record with the confirmed name. */
    public function issue(Request $request, string $enrolment): JsonResponse
    {
        app(Enrolments::class)->own($request->user(), $enrolment); // 404 before validation
        $data = $request->validate(['name' => ['required', 'string', 'max:200']]);
        $certificate = $this->certificates->issue($request->user(), $enrolment, $data['name']);

        return response()->json(['data' => $this->certificates->brief($certificate)], $certificate->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->certificates->mine($request->user())->map(fn (Certificate $c) => $this->certificates->brief($c))->values()->all()]);
    }

    public function show(Request $request, string $certificate): JsonResponse
    {
        return response()->json(['data' => $this->certificates->brief($this->certificates->own($request->user(), $certificate))]);
    }

    /** L7: the PDF, for the holder, while the certificate is valid. */
    public function pdf(Request $request, string $certificate): Response
    {
        $model = $this->certificates->own($request->user(), $certificate);
        abort_unless($model->status === Certificate::VALID, 409, 'This certificate is no longer valid, so it can\'t be downloaded.');

        return response(app(CertificatePdf::class)->render($model), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.($model->kind === Certificate::CERTIFICATE ? 'ytp-certificate-' : 'ytp-record-').strtolower(substr($model->reference, 4, 4)).'.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** L8: add it to the talent profile. */
    public function profile(Request $request, string $certificate): JsonResponse
    {
        $this->certificates->own($request->user(), $certificate);
        $this->certificates->addToProfile($request->user(), $certificate);

        return response()->json(['data' => $this->certificates->brief($this->certificates->own($request->user(), $certificate))]);
    }

    /** L11: one appeal against a revocation. */
    public function appeal(Request $request, string $certificate): JsonResponse
    {
        $this->certificates->own($request->user(), $certificate);
        $data = $request->validate(['text' => ['required', 'string', 'min:10', 'max:1000']]);

        return response()->json(['data' => $this->certificates->brief($this->certificates->appeal($request->user(), $certificate, $data['text']))]);
    }

    /** L6: public. Unknown references answer 404 with no detail; the web page words it like a refusal. */
    public function verify(string $reference): JsonResponse
    {
        $view = strlen($reference) <= 40 ? $this->certificates->verify($reference) : null;
        abort_if($view === null, 404, 'We can\'t confirm this reference.');

        return response()->json(['data' => $view])->header('X-Robots-Tag', 'noindex');
    }
}
