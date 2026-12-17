<?php

namespace App\Services\EmailMarketing;

use Throwable;

/**
 * Optional: reads delivery status notifications from a dedicated bounce mailbox over IMAP.
 * Only works where PHP's imap extension is installed (often missing on shared hosting); otherwise bounces are
 * handled via the SMTP error at send time, the CSV / manual import and the provider webhook.
 *
 * Settings: email_marketing.imap_host, imap_port (993), imap_username, imap_password (encrypted), imap_folder (INBOX).
 */
class ImapBounceChecker
{
    public function __construct(protected SubscriptionManager $subscriptions) {}

    public function isSupported(): bool
    {
        return function_exists('imap_open');
    }

    public function isConfigured(): bool
    {
        return filled(settings('email_marketing.imap_host')) && filled(settings('email_marketing.imap_username')) && filled(settings('email_marketing.imap_password'));
    }

    /**
     * @return array{ok: bool, message: string, processed: int}
     */
    public function check(int $limit = 50): array
    {
        if (! $this->isSupported()) {
            return ['ok' => false, 'message' => (string) __('growth.bounces.imap.unsupported'), 'processed' => 0];
        }

        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => (string) __('growth.bounces.imap.not_configured'), 'processed' => 0];
        }

        $mailbox = sprintf('{%s:%d/imap/ssl}%s', settings('email_marketing.imap_host'), (int) settings('email_marketing.imap_port', 993), settings('email_marketing.imap_folder', 'INBOX'));
        $processed = 0;

        try {
            $connection = @\imap_open($mailbox, (string) settings('email_marketing.imap_username'), (string) settings('email_marketing.imap_password'), 0, 1);

            if ($connection === false) {
                return ['ok' => false, 'message' => (string) __('growth.bounces.imap.connect_failed'), 'processed' => 0];
            }

            foreach (array_slice(\imap_search($connection, 'UNSEEN') ?: [], 0, $limit) as $number) {
                $parsed = self::parseDsn((string) \imap_body($connection, $number, FT_PEEK));

                if ($parsed !== null) {
                    $this->subscriptions->recordBounce($parsed['email'], $parsed['hard'], $parsed['status'], null, 'imap');
                    $processed++;
                }

                \imap_setflag_full($connection, (string) $number, '\\Seen');
            }

            \imap_close($connection);
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => $e->getMessage(), 'processed' => $processed];
        }

        return ['ok' => true, 'message' => (string) __('growth.bounces.imap.done', ['count' => $processed]), 'processed' => $processed];
    }

    /**
     * Extract the failed recipient and status class from a delivery status notification (RFC 3464).
     *
     * @return array{email: string, hard: bool, status: string}|null
     */
    public static function parseDsn(string $body): ?array
    {
        if (! preg_match('/^Final-Recipient:\s*rfc822;\s*<?([^\s<>]+@[^\s<>]+)>?/mi', $body, $recipient)) {
            return null;
        }

        preg_match('/^Status:\s*([245]\.\d{1,3}\.\d{1,3})/mi', $body, $status);
        preg_match('/^Action:\s*(\w+)/mi', $body, $action);

        $code = $status[1] ?? '';

        if (strtolower($action[1] ?? 'failed') !== 'failed' && ! str_starts_with($code, '5')) {
            return null;
        }

        return ['email' => mb_strtolower($recipient[1]), 'hard' => str_starts_with($code, '5') || $code === '', 'status' => $code];
    }
}
