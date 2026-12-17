<?php

namespace App\Services\Ai\Crm;

use App\Models\Page;
use App\Models\Post;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * SEO gaps of published content, computed by code: missing / too long / duplicate meta tags, thin content.
 */
class SeoGapAnalyzer
{
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MIN = 70;

    public const DESCRIPTION_MAX = 160;

    public const THIN_WORDS = 250;

    /**
     * @return array{checked: int, issues: array<int, array{type: string, title: string, problems: array<int, string>}>, totals: array<string, int>}
     */
    public function analyze(User $user): array
    {
        $records = collect();

        if ($user->can('services.view')) {
            $records = $records->concat(Service::query()->published()->get()->map(fn (Service $m) => ['type' => 'service', 'model' => $m]));
        }

        if ($user->can('pages.view')) {
            $records = $records->concat(Page::query()->published()->where('is_legal', false)->get()->map(fn (Page $m) => ['type' => 'page', 'model' => $m]));
        }

        if ($user->can('blog.view')) {
            $records = $records->concat(Post::query()->published()->get()->map(fn (Post $m) => ['type' => 'post', 'model' => $m]));
        }

        $titles = $records->map(fn (array $r) => mb_strtolower(trim((string) $r['model']->meta_title)))->filter()->countBy();
        $issues = [];
        $totals = [];

        foreach ($records as $record) {
            /** @var Model $model */
            $model = $record['model'];
            $problems = [];

            $metaTitle = trim((string) $model->meta_title);
            $metaDescription = trim((string) $model->meta_description);
            $words = str_word_count(strip_tags((string) $model->body.' '.(string) $model->excerpt));

            if ($metaTitle === '') {
                $problems[] = 'missing_meta_title';
            } elseif (mb_strlen($metaTitle) > self::TITLE_MAX) {
                $problems[] = 'meta_title_too_long';
            }

            if ($metaTitle !== '' && ($titles[mb_strtolower($metaTitle)] ?? 0) > 1) {
                $problems[] = 'duplicate_meta_title';
            }

            if ($metaDescription === '') {
                $problems[] = 'missing_meta_description';
            } elseif (mb_strlen($metaDescription) < self::DESCRIPTION_MIN) {
                $problems[] = 'meta_description_too_short';
            } elseif (mb_strlen($metaDescription) > self::DESCRIPTION_MAX) {
                $problems[] = 'meta_description_too_long';
            }

            if ($words < self::THIN_WORDS) {
                $problems[] = 'thin_content';
            }

            if ($record['type'] === 'service' && empty($model->faqs) && ! $model->serviceFaqs()->where('is_published', true)->exists()) {
                $problems[] = 'service_without_faq';
            }

            if (trim((string) $model->excerpt) === '') {
                $problems[] = 'missing_excerpt';
            }

            foreach ($problems as $problem) {
                $totals[$problem] = ($totals[$problem] ?? 0) + 1;
            }

            if ($problems !== []) {
                $issues[] = ['type' => $record['type'], 'title' => (string) $model->title, 'problems' => $problems];
            }
        }

        usort($issues, fn (array $a, array $b): int => count($b['problems']) <=> count($a['problems']));
        arsort($totals);

        return ['checked' => $records->count(), 'issues' => $issues, 'totals' => $totals];
    }
}
