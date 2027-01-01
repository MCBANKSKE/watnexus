<?php

namespace App\Services\WhatsApp\Templates;

use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Concerns\InteractsWithWhatsAppApi;
use Closure;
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
            [$body, $type] = $this->download((string) $url);
            $mime = strtok($type, ';') ?: match ($format) {
                'IMAGE' => 'image/jpeg', 'VIDEO' => 'video/mp4', default => 'application/pdf',
            };

            return [$body, trim($mime), basename((string) parse_url($url, PHP_URL_PATH)) ?: 'sample'];
        }

        if ($format === 'DOCUMENT') {
            return [static::samplePdf(), 'application/pdf', 'sample.pdf'];
        }

        throw new RuntimeException("A template with an {$format} header needs a sample file link (header url).");
    }

    /**
     * Looks a host up in DNS. Tests replace it.
     *
     * @var (Closure(string): array<int, string>)|null
     */
    public static ?Closure $resolver = null;

    /**
     * Download a caller's sample link safely: https only, to a public
     * address (no loopback, private, link-local or other reserved range,
     * checked after DNS and pinned for the request so DNS can't change in
     * between), no redirects, and never more than 16 MB read into memory.
     *
     * @return array{0: string, 1: string} [content, Content-Type]
     */
    protected function download(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('The header sample link must be a plain https:// link.');
        }
        $port = (int) ($parts['port'] ?? 443);
        $ip = $this->publicAddress($host);

        $response = Http::timeout(30)->withOptions([
            'allow_redirects' => false,
            'stream' => true,
            'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]],
        ])->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("Could not download the header sample from {$url}.");
        }
        if ((int) $response->header('Content-Length') > $this->maxFileSize) {
            throw new RuntimeException('The header sample is larger than 16 MB.');
        }

        $stream = $response->toPsrResponse()->getBody();
        $body = '';
        while (! $stream->eof()) {
            $body .= $stream->read(1024 * 1024);
            if (strlen($body) > $this->maxFileSize) {
                $stream->close();
                throw new RuntimeException('The header sample is larger than 16 MB.');
            }
        }
        if ($body === '') {
            throw new RuntimeException("The header sample at {$url} is empty.");
        }

        return [$body, (string) $response->header('Content-Type')];
    }

    /** The host's address, if every address it resolves to is public. */
    protected function publicAddress(string $host): string
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP)
            ? [$host]
            : (static::$resolver ? (static::$resolver)($host) : static::lookup($host));

        if (! $addresses) {
            throw new RuntimeException("Could not find the server for the header sample link ({$host}).");
        }
        foreach ($addresses as $address) {
            if (! static::isPublic($address)) {
                throw new RuntimeException('The header sample link must point to a public server.');
            }
        }

        return $addresses[0];
    }

    /** @return array<int, string> */
    protected static function lookup(string $host): array
    {
        $v4 = gethostbynamel($host) ?: [];
        $v6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_merge($v4, $v6));
    }

    public static function isPublic(string $ip): bool
    {
        // An IPv4 address written as IPv6 (::ffff:10.0.0.1) is checked as IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $long = ip2long($ip);
        if ($long !== false) {
            // Carrier-grade NAT (100.64.0.0/10), not covered by the flags above.
            return ($long & 0xFFC00000) !== (ip2long('100.64.0.0') & 0xFFC00000);
        }

        // IPv6: only global unicast (2000::/3), and not the ranges in it that
        // carry or translate an IPv4 address (6to4, Teredo) or are reserved.
        $bin = inet_pton($ip);
        if ($bin === false || strlen($bin) !== 16 || (ord($bin[0]) & 0xE0) !== 0x20) {
            return false;
        }
        $hex = bin2hex($bin);
        foreach ([
            '2002' => 4,      // 2002::/16 6to4
            '20010000' => 8,  // 2001::/32 Teredo
            '20010db8' => 8,  // 2001:db8::/32 documentation
            '2001001' => 7,   // 2001:10::/28 ORCHID
            '2001002' => 7,   // 2001:20::/28 ORCHIDv2
            '3fff' => 4,      // 3fff::/16, holding the 3fff::/20 documentation range
        ] as $prefix => $length) {
            if (strncmp($hex, $prefix, $length) === 0) {
                return false;
            }
        }

        return true;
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
        $stream = 'BT /F1 24 Tf 72 760 Td (Sample document) Tj ET';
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
