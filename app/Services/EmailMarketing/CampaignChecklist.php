<?php

namespace App\Services\EmailMarketing;

use App\Models\EmailCampaign;
use App\Models\EmailContact;
use Throwable;

/**
 * Pre-send checklist of a campaign. `blocker` items stop scheduling / sending; `warning` items are shown to the
 * person who approves and sends.
 */
class CampaignChecklist
{
    public const DNS_CHECKER = 'App\\Services\\System\\DnsChecker';

    public function __construct(
        protected RecipientEligibility $eligibility,
        protected CampaignContentBuilder $content,
        protected EmailMarketingSettings $settings,
    ) {}

    /**
     * @return array<int, array{key: string, label: string, status: 'ok'|'warning'|'blocker', message: string}>
     */
    public function run(EmailCampaign $campaign, bool $withDns = false, bool $withRecipients = true): array
    {
        $items = [];
        $add = function (string $key, string $status, string $message) use (&$items): void {
            $items[] = ['key' => $key, 'label' => (string) __('growth.checklist.'.$key.'.label'), 'status' => $status, 'message' => $message];
        };
        $msg = fn (string $key, string $variant, array $replace = []): string => (string) __('growth.checklist.'.$key.'.'.$variant, $replace);

        $add('content', filled($campaign->subject) && filled($campaign->html) ? 'ok' : 'blocker',
            $msg('content', filled($campaign->subject) && filled($campaign->html) ? 'ok' : 'fail'));

        // Unsubscribe link: rendered for a sample contact and verified in the FINAL html (layout footer included).
        $unsubscribeOk = false;

        try {
            $sample = new EmailContact(['email' => 'verificare@example.com', 'name' => 'Verificare']);
            $sample->unsubscribe_token = str_repeat('0', 64);
            $rendered = $this->content->build($campaign, $sample, null);
            $unsubscribeOk = str_contains($rendered['html'], $rendered['unsubscribe_url'])
                && str_contains($rendered['text'], $rendered['unsubscribe_url'])
                && isset($rendered['headers']['List-Unsubscribe'], $rendered['headers']['List-Unsubscribe-Post']);
        } catch (Throwable $e) {
            report($e);
        }

        $add('unsubscribe', $unsubscribeOk ? 'ok' : 'blocker', $msg('unsubscribe', $unsubscribeOk ? 'ok' : 'fail'));

        $identity = $this->settings->senderIdentity();

        if (blank($identity['name'])) {
            $add('identity', 'blocker', $msg('identity', 'no_name'));
        } elseif (blank($identity['address'])) {
            $add('identity', 'warning', $msg('identity', 'no_address'));
        } else {
            $add('identity', 'ok', $msg('identity', 'ok', ['identity' => $identity['name'].', '.$identity['address']]));
        }

        $from = $this->settings->fromAddress($campaign->from_email);
        $add('from', $from ? 'ok' : 'blocker', $msg('from', $from ? 'ok' : 'fail', ['from' => (string) $from]));

        $transport = config('mail.mailers.'.MarketingMailer::NAME.'.transport');

        if (blank($transport)) {
            $add('mailer', 'blocker', $msg('mailer', 'missing'));
        } elseif (in_array($transport, ['log', 'array'], true)) {
            $add('mailer', 'warning', $msg('mailer', 'not_real', ['transport' => $transport]));
        } else {
            $add('mailer', 'ok', $msg('mailer', 'ok', ['transport' => $transport]));
        }

        if ($withDns && $from && class_exists(self::DNS_CHECKER)) {
            $items = array_merge($items, $this->dnsItems($from));
        }

        $add('approval', $campaign->isApproved() ? 'ok' : 'blocker', $campaign->isApproved()
            ? $msg('approval', 'ok', ['user' => (string) $campaign->approver?->name, 'date' => (string) $campaign->approved_at?->format('d.m.Y H:i')])
            : $msg('approval', 'fail'));

        if ($campaign->list_id === null) {
            $add('recipients', 'blocker', $msg('recipients', 'no_list'));
        } elseif ($withRecipients) {
            $report = $this->eligibility->report($campaign);
            $skipped = [];

            foreach ($report['skipped'] as $reason => $count) {
                if ($count > 0) {
                    $skipped[] = RecipientEligibility::reasonLabel($reason).': '.$count;
                }
            }

            $add('recipients', $report['eligible'] > 0 ? 'ok' : 'blocker', $msg('recipients', $report['eligible'] > 0 ? 'ok' : 'none', [
                'eligible' => $report['eligible'],
                'total' => $report['total'],
                'skipped' => $skipped !== [] ? implode('; ', $skipped) : '0',
            ]));
        }

        return $items;
    }

    /**
     * @return array<int, array{key: string, label: string, status: string, message: string}>
     */
    public function blockers(EmailCampaign $campaign): array
    {
        return array_values(array_filter($this->run($campaign), fn (array $item) => $item['status'] === 'blocker'));
    }

    /**
     * SPF / DKIM / DMARC of the sending domain via the System team's checker (informational – DNS may be unavailable).
     *
     * @return array<int, array{key: string, label: string, status: string, message: string}>
     */
    protected function dnsItems(string $from): array
    {
        try {
            $checker = app(self::DNS_CHECKER);
            $domain = $checker::domainOf($from);

            if ($domain === null) {
                return [];
            }

            $result = $checker->check($domain, settings('mail.dkim_selector'));
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        if (! ($result['available'] ?? false)) {
            return [['key' => 'dns', 'label' => (string) __('growth.checklist.dns.label'), 'status' => 'warning', 'message' => (string) __('growth.checklist.dns.unavailable', ['domain' => $domain])]];
        }

        $items = [];

        foreach (['spf' => 'SPF', 'dkim' => 'DKIM', 'dmarc' => 'DMARC'] as $key => $label) {
            $ok = ($result[$key]['status'] ?? '') === 'ok';
            $items[] = [
                'key' => 'dns_'.$key,
                'label' => $label,
                'status' => $ok ? 'ok' : 'warning',
                'message' => (string) __('growth.checklist.dns.'.($ok ? 'ok' : 'problem'), ['record' => $label, 'domain' => $domain, 'status' => (string) ($result[$key]['status'] ?? '?')]),
            ];
        }

        return $items;
    }
}
