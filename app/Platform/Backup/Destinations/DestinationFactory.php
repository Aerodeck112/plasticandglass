<?php

namespace App\Platform\Backup\Destinations;

use App\Support\Settings;
use RuntimeException;

/**
 * Builds the destination configured in settings (group `backup`):
 *   backup.remote_driver = ftp | s3 | (empty = none)
 *   FTP/FTPS: ftp_host, ftp_port, ftp_username, ftp_password (encrypted), ftp_path, ftp_ssl, ftp_passive
 *   S3-compatible: s3_endpoint, s3_region, s3_bucket, s3_access_key, s3_secret_key (encrypted), s3_prefix, s3_path_style
 *
 * SFTP is not available: PHP on shared hosting ships neither ext-ssh2 nor an SSH library, and no
 * new Composer dependency may be added. Use FTPS (FTP over TLS) or S3 instead.
 */
class DestinationFactory
{
    public const DRIVERS = ['ftp' => 'FTP / FTPS', 's3' => 'Stocare compatibilă S3'];

    public static function configured(Settings $settings): bool
    {
        return in_array($settings->get('backup.remote_driver'), array_keys(self::DRIVERS), true);
    }

    public static function make(Settings $settings): Destination
    {
        return match ($settings->get('backup.remote_driver')) {
            'ftp' => new FtpDestination(
                host: (string) $settings->get('backup.ftp_host', ''),
                port: (int) $settings->get('backup.ftp_port', 21),
                username: (string) $settings->get('backup.ftp_username', ''),
                password: (string) $settings->get('backup.ftp_password', ''),
                path: (string) $settings->get('backup.ftp_path', '/'),
                ssl: (bool) $settings->get('backup.ftp_ssl', true),
                passive: (bool) $settings->get('backup.ftp_passive', true),
            ),
            's3' => new S3Destination(
                endpoint: (string) $settings->get('backup.s3_endpoint', ''),
                region: (string) $settings->get('backup.s3_region', 'us-east-1'),
                bucket: (string) $settings->get('backup.s3_bucket', ''),
                accessKey: (string) $settings->get('backup.s3_access_key', ''),
                secretKey: (string) $settings->get('backup.s3_secret_key', ''),
                prefix: (string) $settings->get('backup.s3_prefix', ''),
                pathStyle: (bool) $settings->get('backup.s3_path_style', true),
                multipartThreshold: (int) config('platform.backup.s3_multipart_threshold', 16 * 1048576),
                partSize: (int) config('platform.backup.s3_part_size', 8 * 1048576),
            ),
            default => throw new RuntimeException('Nu este configurată nicio destinație externă pentru copii de siguranță.'),
        };
    }
}
