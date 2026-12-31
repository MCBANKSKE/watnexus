<?php

namespace App\Services\WhatsApp\Templates;

use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Meta needs a sample file for a template with a DOCUMENT, IMAGE or VIDEO
 * header, uploaded through the Resumable Upload API; the handle it returns
 * goes in the header's example.header_handle.
 *
 *   1. POST /{app-id}/uploads?file_name=&file_length=&file_type=  -> {"id": "upload:…"}
 *   2. POST /{upload-id}  (Authorization: OAuth <token>, file_offset: 0, raw bytes) -> {"h": "…"}
 */
class UploadTemplateSampleService
{
    use InteractsWithWhatsAppApi;

    protected int $maxFileSize = 16 * 1024 * 1024;

    /** @return string The header handle for example.header_handle. */
    public function handle(WhatsAppAccount $account, string $content, string $mimeType, string $filename): string
    {
        $appId = config('services.whatsapp.app_id');
        if (! $appId) {
            throw new RuntimeException('Meta App ID is not configured (WHATSAPP_APP_ID); it is needed to upload the template sample.');
        }
        if ($content === '' || strlen($content) > $this->maxFileSize) {
            throw new RuntimeException('The template sample file is empty or larger than 16 MB.');
        }
        $token = (string) $account->access_token;

        $session = $this->authenticatedHttp($token)->post($this->apiBaseUrl().'/'.$appId.'/uploads?'.http_build_query([
            'file_name' => $filename,
            'file_length' => strlen($content),
            'file_type' => $mimeType,
        ]));
        $this->ensureSuccessful($session, 'Meta refused the sample upload');
        $uploadId = (string) $session->json('id');
        if ($uploadId === '') {
            throw new RuntimeException('Meta did not return an upload session for the template sample.');
        }

        $upload = Http::acceptJson()->timeout(60)
            ->withHeaders(['Authorization' => 'OAuth '.$token, 'file_offset' => '0'])
            ->withBody($content, $mimeType)
            ->post($this->apiBaseUrl().'/'.$uploadId);
        $this->ensureSuccessful($upload, 'Meta refused the sample file');

        $handle = (string) $upload->json('h');
        if ($handle === '') {
            throw new RuntimeException('Meta did not return a handle for the template sample.');
        }

        return $handle;
    }

    /**
     * The sample for a header: the template's own sample link (header.url)
     * if it has one, else, for a document, a one-page "Sample document" PDF.
     *
     * @return array{0: string, 1: string, 2: string} [content, mime type, file name]
     */
    public function sampleFor(string $format, ?string $url): array
    {
        if (filled($url)) {
            if (! str_starts_with((string) $url, 'https://')) {
                throw new RuntimeException('The header sample link must start with https://.');
            }
            $response = Http::timeout(30)->withOptions(['allow_redirects' => false])->get($url);
            if (! $response->successful() || $response->body() === '') {
                throw new RuntimeException("Could not download the header sample from {$url}.");
            }
            $mime = strtok((string) $response->header('Content-Type'), ';') ?: match ($format) {
                'IMAGE' => 'image/jpeg', 'VIDEO' => 'video/mp4', default => 'application/pdf',
            };

            return [$response->body(), trim($mime), basename((string) parse_url($url, PHP_URL_PATH)) ?: 'sample'];
        }

        if ($format === 'DOCUMENT') {
            return [static::samplePdf(), 'application/pdf', 'sample.pdf'];
        }

        throw new RuntimeException("A template with an {$format} header needs a sample file link (header url).");
    }

    /** A minimal, valid one-page PDF. */
    public static function samplePdf(): string
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            null, // content stream, below
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $stream = "BT /F1 24 Tf 72 760 Td (Sample document) Tj ET";
        $objects[3] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
