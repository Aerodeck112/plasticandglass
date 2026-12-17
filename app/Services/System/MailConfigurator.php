<?php

namespace App\Services\System;

use App\Mail\System\TestMail;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Applies the e-mail settings (Sistem → Setări → E-mail) to the runtime mail configuration.
 *
 * Two mailers: "transactional" (default) and "marketing". A mailer whose SMTP host is not filled in keeps the
 * safe fall-back transport from config/mail.php ("log" unless .env says otherwise), so sending never crashes.
 */
class MailConfigurator
{
    public const MAILERS = ['transactional', 'marketing'];

    public const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /** @var array<string, array<string, mixed>>|null config/mail.php values before any runtime override */
    protected ?array $baseline = null;

    public function __construct(protected Settings $settings) {}

    /**
     * Settings key prefix of a mailer: "mail.smtp_host" (transactional) / "mail.marketing_smtp_host" (marketing).
     */
    public static function prefix(string $mailer): string
    {
        return $mailer === 'marketing' ? 'mail.marketing_' : 'mail.';
    }

    public function apply(): void
    {
        $this->baseline ??= [
            'transactional' => (array) config('mail.mailers.transactional', ['transport' => 'log']),
            'marketing' => (array) config('mail.mailers.marketing', ['transport' => 'log']),
            'from' => (array) config('mail.from', []),
        ];

        $transactional = $this->mailerConfig('transactional');
        $marketing = $this->settings->get('mail.marketing_same_as_transactional', false) && ! $this->isConfigured('marketing', strict: true)
            ? $this->withIdentity($transactional, 'marketing')
            : $this->mailerConfig('marketing');

        config([
            'mail.default' => 'transactional',
            'mail.mailers.transactional' => $transactional,
            'mail.mailers.marketing' => $marketing,
            'mail.from' => $transactional['from'] ?? $this->baseline['from'],
        ]);

        // Drop already resolved mailer instances so the new configuration is used (no-op while Mail is faked).
        try {
            $manager = Mail::getFacadeRoot();

            if (is_object($manager) && method_exists($manager, 'purge')) {
                foreach (self::MAILERS as $mailer) {
                    $manager->purge($mailer);
                }
            }
        } catch (Throwable) {
            // mail manager not resolvable yet – nothing to purge
        }
    }

    /**
     * Whether real SMTP delivery is set up for the mailer.
     * Non-strict: a marketing mailer that reuses the transactional SMTP counts as configured.
     */
    public function isConfigured(string $mailer = 'transactional', bool $strict = false): bool
    {
        if (filled($this->settings->get(self::prefix($mailer).'smtp_host'))) {
            return true;
        }

        if (! $strict && $mailer === 'marketing' && $this->settings->get('mail.marketing_same_as_transactional', false)) {
            return $this->isConfigured('transactional');
        }

        return false;
    }

    /**
     * From-address effectively used by the mailer (settings first, then the technical fall-back).
     */
    public function fromAddress(string $mailer = 'transactional'): ?string
    {
        $address = $this->settings->get(self::prefix($mailer).'from_address')
            ?: ($mailer === 'marketing' ? $this->settings->get('mail.from_address') : null);

        return $address ?: (config('mail.from.address') ?: null);
    }

    /**
     * Send a test message through the given mailer and report the real transport error (if any).
     *
     * @return array{ok: bool, error: ?string, transport: string}
     */
    public function sendTest(string $mailer, string $to): array
    {
        $this->apply();

        $transport = (string) config("mail.mailers.{$mailer}.transport", 'log');

        try {
            Mail::mailer($mailer)->to($to)->send(new TestMail($mailer));
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $this->cleanError($e), 'transport' => $transport];
        }

        return ['ok' => true, 'error' => null, 'transport' => $transport];
    }

    /**
     * @return array<string, mixed>
     */
    protected function mailerConfig(string $mailer): array
    {
        $prefix = self::prefix($mailer);
        $host = $this->settings->get($prefix.'smtp_host');

        if (blank($host)) {
            return $this->withIdentity($this->baseline[$mailer] ?? ['transport' => 'log'], $mailer);
        }

        $encryption = (string) $this->settings->get($prefix.'smtp_encryption', 'tls');
        $port = (int) ($this->settings->get($prefix.'smtp_port') ?: ($encryption === 'ssl' ? 465 : 587));

        $config = [
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => (string) $host,
            'port' => $port,
            'username' => $this->settings->get($prefix.'smtp_username') ?: null,
            'password' => $this->settings->get($prefix.'smtp_password') ?: null,
            'timeout' => (int) config('mail.smtp_timeout', 15),
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
        ];

        if ($encryption === 'none') {
            $config['auto_tls'] = false;
        } elseif ($encryption === 'tls') {
            $config['require_tls'] = true;
        }

        return $this->withIdentity($config, $mailer);
    }

    /**
     * Add per-mailer from / reply-to (Laravel reads `from` and `reply_to` from the mailer config).
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function withIdentity(array $config, string $mailer): array
    {
        $prefix = self::prefix($mailer);

        $address = $this->settings->get($prefix.'from_address') ?: $this->settings->get('mail.from_address');
        $name = $this->settings->get($prefix.'from_name') ?: $this->settings->get('mail.from_name') ?: $this->settings->get('company.name');
        $replyTo = $this->settings->get($prefix.'reply_to') ?: $this->settings->get('mail.reply_to');

        unset($config['from'], $config['reply_to']);

        if (filled($address)) {
            $config['from'] = ['address' => (string) $address, 'name' => (string) ($name ?: config('app.name'))];
        } elseif (filled($name) && filled($this->baseline['from']['address'] ?? null)) {
            $config['from'] = ['address' => $this->baseline['from']['address'], 'name' => (string) $name];
        }

        if (filled($replyTo)) {
            $config['reply_to'] = ['address' => (string) $replyTo, 'name' => (string) ($name ?: config('app.name'))];
        }

        return $config;
    }

    protected function cleanError(Throwable $e): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '');

        // Never echo credentials back, even if a server quotes them.
        foreach (self::MAILERS as $mailer) {
            $password = $this->settings->get(self::prefix($mailer).'smtp_password');

            if (is_string($password) && $password !== '') {
                $message = str_replace([$password, base64_encode($password)], '***', $message);
            }
        }

        return mb_substr($message !== '' ? $message : class_basename($e), 0, 600);
    }
}
