<?php

namespace Tests\Unit\Platform;

use App\Platform\Backup\Destinations\S3Destination;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class S3SignatureTest extends TestCase
{
    /** Test vector from the AWS documentation ("Example: GET Object", Signature Version 4). */
    public function test_signature_matches_the_aws_documented_get_object_example(): void
    {
        $s3 = new S3Destination('https://s3.amazonaws.com', 'us-east-1', 'examplebucket', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', '', false);

        [$url, $headers] = $s3->sign('GET', 'test.txt', [], '', '20130524T000000Z', ['range' => 'bytes=0-9']);

        $this->assertSame('https://examplebucket.s3.amazonaws.com/test.txt', $url);
        $this->assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41',
            $headers['Authorization'],
        );
        $this->assertArrayNotHasKey('host', $headers);
    }

    /** AWS documentation example "GET Bucket (List Objects)" – exercises query-string canonicalisation. */
    public function test_signature_matches_the_aws_documented_list_objects_example(): void
    {
        $s3 = new S3Destination('https://s3.amazonaws.com', 'us-east-1', 'examplebucket', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', '', false);

        [$url, $headers] = $s3->sign('GET', '', ['prefix' => 'J', 'max-keys' => '2'], '', '20130524T000000Z');

        $this->assertSame('https://examplebucket.s3.amazonaws.com/?max-keys=2&prefix=J', $url);
        $this->assertStringEndsWith('Signature=34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7', $headers['Authorization']);
    }

    public function test_path_style_urls_encode_bucket_and_key(): void
    {
        $s3 = new S3Destination('https://minio.example.test:9000/base', 'eu-central-1', 'my bucket', 'k', 's');

        [$url] = $s3->sign('PUT', 'backups/a b+c.zip', ['partNumber' => '1'], 'x', '20270101T000000Z');

        $this->assertSame('https://minio.example.test:9000/base/my%20bucket/backups/a%20b%2Bc.zip?partNumber=1', $url);
    }

    public function test_incomplete_configuration_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        (new S3Destination('', 'us-east-1', '', '', ''))->sign('GET', 'x', [], '', '20270101T000000Z');
    }
}
