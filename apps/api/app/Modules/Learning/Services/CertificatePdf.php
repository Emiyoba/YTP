<?php

namespace App\Modules\Learning\Services;

use App\Modules\Cvs\Services\CvPdfRenderer;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;

/** M8.8 (L5, L7): the certificate PDF, made on request from the stored record, with a QR code for verification. */
class CertificatePdf
{
    /** X16: fixed wording until legal advice (M8_8_PLAN §8). */
    public const STATEMENT = 'This is not an accreditation, licence or recognised qualification.';

    public function __construct(private readonly CvPdfRenderer $renderer) {}

    public function render(Certificate $certificate): string
    {
        $url = Certificates::verifyUrl($certificate->reference);
        $qr = (new QRCode(new QROptions(['outputBase64' => true, 'svgAddXmlHeader' => true, 'eccLevel' => EccLevel::M])))->render($url);
        $options = $this->renderer->options();
        $options->setAllowedProtocols(['file://' => ['rules' => []], 'data://' => ['rules' => []]]);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('learning.certificate', ['c' => [
            'title' => $certificate->kind === Certificate::CERTIFICATE ? 'Certificate of completion' : 'Record of completion',
            'kind' => $certificate->kind, 'holder_name' => $certificate->holder_name, 'course_title' => $certificate->course_title,
            'version_no' => $certificate->version_no, 'provider_name' => $certificate->provider_name,
            'issued_on' => $certificate->issued_at->copy()->setTimezone('Africa/Lusaka')->format('j F Y'),
            'reference' => Certificate::display($certificate->reference), 'verify_url' => $url, 'qr' => $qr, 'statement' => self::STATEMENT,
        ]])->render(), 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
