<?php

namespace App\Platform\Backup\Destinations;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * S3-compatible object storage over plain HTTPS with AWS Signature Version 4 (no SDK).
 * Small files: single PUT. Large files: multipart upload (resumable per part across time slices).
 * Works with AWS S3, Backblaze B2 (S3 API), Wasabi, Cloudflare R2, MinIO …
 */
class S3Destination implements Destination
{
    public function __construct(
        protected string $endpoint,
        protected string $region,
        protected string $bucket,
        protected string $accessKey,
        protected string $secretKey,
        protected string $prefix = '',
        protected bool $pathStyle = true,
        protected int $multipartThreshold = 16777216,
        protected int $partSize = 8388608,
    ) {
        $this->partSize = max(5 * 1048576, $this->partSize); // S3 minimum part size
    }

    public function label(): string
    {
        return 'S3 '.$this->bucket;
    }

    public function test(): string
    {
        $key = $this->key('.pg-backup-test-'.bin2hex(random_bytes(4)).'.txt');
        $this->expect($this->request('PUT', $key, [], 'plasticandglass backup test'), 'scriere de test');
        $this->request('DELETE', $key);

        return 'Conexiune S3 reușită; scrierea în bucket-ul „'.$this->bucket.'” funcționează.';
    }

    public function upload(string $localPath, string $remoteName, array &$state, ?float $deadline = null): bool
    {
        $key = $this->key(basename($remoteName));
        $size = (int) filesize($localPath);

        if ($size <= $this->multipartThreshold) {
            $this->expect($this->request('PUT', $key, [], (string) file_get_contents($localPath)), 'încărcare');

            return true;
        }

        if (empty($state['upload_id'])) {
            $response = $this->expect($this->request('POST', $key, ['uploads' => '']), 'inițiere încărcare multipart');

            if (! preg_match('#<UploadId>([^<]+)</UploadId>#', $response->body(), $m)) {
                throw new RuntimeException('Serverul S3 nu a returnat un UploadId.');
            }

            $state['upload_id'] = html_entity_decode($m[1]);
            $state['parts'] = [];
        }

        $handle = fopen($localPath, 'rb');
        $total = (int) ceil($size / $this->partSize);

        try {
            for ($part = count($state['parts']) + 1; $part <= $total; $part++) {
                if ($deadline !== null && microtime(true) >= $deadline && $part > count($state['parts']) + 1) {
                    return false;
                }

                fseek($handle, ($part - 1) * $this->partSize);
                $data = (string) fread($handle, $this->partSize);
                $response = $this->expect($this->request('PUT', $key, ['partNumber' => (string) $part, 'uploadId' => $state['upload_id']], $data), "încărcare parte {$part}/{$total}");
                $etag = $response->header('ETag');

                if ($etag === '') {
                    throw new RuntimeException("Serverul S3 nu a confirmat partea {$part}.");
                }

                $state['parts'][] = $etag;

                if ($deadline !== null && microtime(true) >= $deadline && $part < $total) {
                    return false;
                }
            }
        } finally {
            fclose($handle);
        }

        $xml = '<CompleteMultipartUpload>';

        foreach ($state['parts'] as $index => $etag) {
            $xml .= '<Part><PartNumber>'.($index + 1).'</PartNumber><ETag>'.htmlspecialchars($etag, ENT_XML1).'</ETag></Part>';
        }

        $xml .= '</CompleteMultipartUpload>';

        $response = $this->expect($this->request('POST', $key, ['uploadId' => $state['upload_id']], $xml), 'finalizare încărcare multipart');

        if (str_contains($response->body(), '<Error>')) {
            throw new RuntimeException('Serverul S3 a refuzat finalizarea încărcării: '.strip_tags($response->body()));
        }

        return true;
    }

    /**
     * Signed request.
     *
     * @param  array<string, string>  $query
     */
    public function request(string $method, string $key, array $query = [], string $body = ''): Response
    {
        [$url, $headers] = $this->sign($method, $key, $query, $body, gmdate('Ymd\THis\Z'));

        return Http::withHeaders($headers)->timeout(120)->connectTimeout(15)
            ->withBody($body, 'application/octet-stream')
            ->send($method, $url);
    }

    /**
     * Build the URL and SigV4 headers.
     *
     * @param  array<string, string>  $query
     * @param  array<string, string>  $extraHeaders  additional headers to sign (lower-case names)
     * @return array{0: string, 1: array<string, string>}
     */
    public function sign(string $method, string $key, array $query, string $body, string $amzDate, array $extraHeaders = []): array
    {
        if ($this->bucket === '' || $this->accessKey === '' || $this->secretKey === '') {
            throw new RuntimeException('Configurația S3 este incompletă (bucket, cheie de acces, cheie secretă).');
        }

        $endpoint = rtrim($this->endpoint !== '' ? $this->endpoint : 'https://s3.'.$this->region.'.amazonaws.com', '/');
        $parts = parse_url($endpoint);

        if (! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)) {
            throw new RuntimeException('Adresa endpoint-ului S3 este invalidă.');
        }

        $host = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $basePath = rtrim($parts['path'] ?? '', '/');
        $encodedKey = implode('/', array_map('rawurlencode', explode('/', ltrim($key, '/'))));

        if ($this->pathStyle) {
            $canonicalUri = $basePath.'/'.rawurlencode($this->bucket).'/'.$encodedKey;
        } else {
            $host = $this->bucket.'.'.$host;
            $canonicalUri = $basePath.'/'.$encodedKey;
        }

        ksort($query);
        $canonicalQuery = implode('&', array_map(
            fn (string $k, string $v): string => rawurlencode($k).'='.rawurlencode($v),
            array_keys($query), array_values($query),
        ));

        $payloadHash = hash('sha256', $body);
        $headers = ['host' => $host, 'x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $amzDate] + $extraHeaders;
        ksort($headers);

        $canonicalHeaders = '';

        foreach ($headers as $name => $value) {
            $canonicalHeaders .= $name.':'.trim((string) preg_replace('/\s+/', ' ', $value))."\n";
        }

        $signedHeaders = implode(';', array_keys($headers));
        $canonicalRequest = implode("\n", [$method, $canonicalUri, $canonicalQuery, $canonicalHeaders, $signedHeaders, $payloadHash]);

        $date = substr($amzDate, 0, 8);
        $scope = $date.'/'.$this->region.'/s3/aws4_request';
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);

        $signingKey = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $this->region, hash_hmac('sha256', $date, 'AWS4'.$this->secretKey, true), true), true), true);
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        unset($headers['host']);
        $headers['Authorization'] = 'AWS4-HMAC-SHA256 Credential='.$this->accessKey.'/'.$scope.', SignedHeaders='.$signedHeaders.', Signature='.$signature;

        $url = ($parts['scheme']).'://'.$host.$canonicalUri.($canonicalQuery !== '' ? '?'.$canonicalQuery : '');

        return [$url, $headers];
    }

    protected function key(string $name): string
    {
        $prefix = trim($this->prefix, '/');

        return ($prefix !== '' ? $prefix.'/' : '').$name;
    }

    protected function expect(Response $response, string $what): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $code = preg_match('#<Code>([^<]+)</Code>#', $response->body(), $m) ? $m[1] : 'HTTP '.$response->status();

        throw new RuntimeException(match ($code) {
            'InvalidAccessKeyId', 'SignatureDoesNotMatch' => "S3 ({$what}): cheia de acces sau cheia secretă sunt greșite.",
            'NoSuchBucket' => "S3 ({$what}): bucket-ul „{$this->bucket}” nu există.",
            'AccessDenied' => "S3 ({$what}): acces refuzat – verificați drepturile cheii asupra bucket-ului.",
            default => "S3 ({$what}) a eșuat: {$code}.",
        });
    }
}
