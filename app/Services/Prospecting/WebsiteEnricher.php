<?php

namespace App\Services\Prospecting;

use App\Enums\ContactEligibility;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\Extraction\WebsiteExtractor;
use App\Services\Prospecting\Http\BudgetExceededException;
use App\Services\Prospecting\Http\FetchException;
use App\Services\Prospecting\Http\SafeHttpFetcher;

/**
 * Verifies / enriches a prospect from its own public website (homepage + contact/about page).
 * Existing values coming from the source are never overwritten; every extracted fact is stored as evidence
 * with the page URL and the verification time.
 */
class WebsiteEnricher
{
    public function __construct(
        protected SafeHttpFetcher $fetcher,
        protected WebsiteExtractor $extractor,
        protected ProspectingSettings $settings,
        protected EmailClassifier $emails,
    ) {}

    /**
     * @return array{ok: bool, message: string, pages: int}
     *
     * @throws BudgetExceededException
     */
    public function enrich(Prospect $prospect): array
    {
        if (blank($prospect->website)) {
            return ['ok' => false, 'message' => (string) __('growth.enrich.no_website'), 'pages' => 0];
        }

        $localities = $this->settings->list('target_localities');
        $pages = [];

        try {
            $home = $this->fetcher->fetch($prospect->website);
        } catch (BudgetExceededException $e) {
            throw $e;
        } catch (FetchException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'pages' => 0];
        }

        if (! $home->ok() || ! $home->isHtml()) {
            return ['ok' => false, 'message' => (string) __('growth.enrich.unavailable', ['status' => $home->status]), 'pages' => 0];
        }

        $pages[$home->url] = $this->extractor->extract($home->body, $home->url, $localities);

        foreach ($this->extractor->contactLinks($pages[$home->url]['links'], $home->url) as $link) {
            try {
                $page = $this->fetcher->fetch($link);
            } catch (BudgetExceededException) {
                break;
            } catch (FetchException) {
                continue;
            }

            if ($page->ok() && $page->isHtml() && parse_url($page->url, PHP_URL_HOST) === parse_url($home->url, PHP_URL_HOST)) {
                $pages[$page->url] = $this->extractor->extract($page->body, $page->url, $localities);
            }
        }

        $this->apply($prospect, $pages, $home->url);

        return ['ok' => true, 'message' => (string) __('growth.enrich.ok', ['pages' => count($pages)]), 'pages' => count($pages)];
    }

    /**
     * @param  array<string, array<string, mixed>>  $pages  url => extraction
     */
    protected function apply(Prospect $prospect, array $pages, string $homeUrl): void
    {
        $now = now()->toIso8601String();
        $evidence = array_values(array_filter((array) $prospect->evidence, fn ($e) => ($e['origin'] ?? null) !== 'website'));
        $add = function (string $type, string $label, string $value, string $url) use (&$evidence, $now): void {
            $evidence[] = ['type' => $type, 'label' => $label, 'value' => mb_substr($value, 0, 400), 'source_url' => $url, 'verified_at' => $now, 'origin' => 'website'];
        };

        $home = $pages[$homeUrl];
        $rejectedEmails = 0;
        $email = null;
        $phone = null;
        $locality = null;
        $seenPhrases = [];
        $text = '';

        foreach ($pages as $url => $page) {
            $rejectedEmails += $page['rejected_emails'];
            $text .= ' '.$page['title'].' '.$page['description'];

            if ($email === null && $page['emails'] !== []) {
                $email = $page['emails'][0];
                $add('contact', (string) __('growth.evidence.generic_email'), $email, $url);
            }

            if ($phone === null && $page['phones'] !== []) {
                $phone = $page['phones'][0];
                $add('contact', (string) __('growth.evidence.phone'), $phone, $url);
            }

            if ($locality === null && $page['localities'] !== []) {
                $locality = $page['localities'][0];
                $add('locality', (string) __('growth.evidence.locality'), $locality, $url);
            }

            foreach ($page['vehicle_evidence'] as $item) {
                if (! isset($seenPhrases[$item['phrase']])) {
                    $seenPhrases[$item['phrase']] = true;
                    $add('vehicle_usage', $item['phrase'], $item['snippet'], $url);
                }
            }

            foreach ($page['industry']['matches'] as $category => $keywords) {
                $add('industry', IndustryCatalog::label($category), implode(', ', array_unique($keywords)), $url);
            }
        }

        // Company name: only replace the provisional name (= domain) set by the website connector.
        if ($home['company_name'] && ($prospect->company_name === $prospect->domain || blank($prospect->company_name))) {
            $prospect->company_name = mb_substr($home['company_name'], 0, 255);
            $add('name', (string) __('growth.evidence.name'), $prospect->company_name, $homeUrl);
        }

        if (blank($prospect->industry) && filled($home['description'])) {
            $prospect->industry = mb_substr($home['description'], 0, 255);
        }

        if (blank($prospect->industry_category)) {
            $all = [];

            foreach ($pages as $page) {
                foreach ($page['industry']['matches'] as $category => $keywords) {
                    $all[$category] = array_unique(array_merge($all[$category] ?? [], $keywords));
                }
            }

            uasort($all, fn ($a, $b) => count($b) <=> count($a));
            $prospect->industry_category = array_key_first($all);
        }

        $prospect->general_email = $prospect->general_email ?: $email;
        $prospect->phone = $prospect->phone ?: $phone;
        $prospect->locality = $prospect->locality ?: $locality;

        if ($prospect->contact_eligibility !== ContactEligibility::Blocked) {
            $prospect->contact_eligibility = match (true) {
                filled($prospect->general_email) && EmailSuppression::isSuppressed($prospect->general_email) => ContactEligibility::Blocked,
                filled($prospect->general_email) => $this->emails->eligibilityFor($prospect->general_email),
                $rejectedEmails > 0 => ContactEligibility::NeedsConsent,
                default => $prospect->contact_eligibility,
            };
        }

        $prospect->evidence = $evidence;
        $prospect->source_url = $prospect->source_url ?: $homeUrl;
        $prospect->data_verified_at = now();
        $prospect->save();
    }
}
