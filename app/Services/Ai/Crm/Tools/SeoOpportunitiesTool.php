<?php

namespace App\Services\Ai\Crm\Tools;

use App\Models\User;
use App\Services\Ai\Crm\SeoGapAnalyzer;
use App\Services\Ai\Crm\ToolResult;

class SeoOpportunitiesTool extends Tool
{
    public function __construct(protected SeoGapAnalyzer $analyzer) {}

    public function name(): string
    {
        return 'seo_opportunities';
    }

    public function description(): string
    {
        return 'Get the SEO gaps of the published services, pages and articles computed by the system (missing/too long/duplicate meta tags, thin content, services without FAQ). Never promise rankings.';
    }

    public function label(): string
    {
        return __('ai.crm.tools.seo_opportunities');
    }

    public function schema(): array
    {
        return $this->objectSchema();
    }

    public function permissions(): array
    {
        return ['seo.view'];
    }

    public function quick(): bool
    {
        return true;
    }

    protected function handle(User $user, array $args): ToolResult
    {
        $result = $this->analyzer->analyze($user);

        if ($result['checked'] === 0) {
            return new ToolResult(__('ai.crm.seo_nothing_checked'), $result);
        }

        $lines = [__('ai.crm.seo_heading', ['checked' => $result['checked'], 'issues' => count($result['issues'])])];

        foreach ($result['totals'] as $problem => $count) {
            $lines[] = '- '.__('ai.crm.seo.'.$problem).': '.$count;
        }

        if ($result['issues'] !== []) {
            $lines[] = '';
            $lines[] = __('ai.crm.seo_details').':';

            foreach (array_slice($result['issues'], 0, 15) as $issue) {
                $lines[] = '- ['.__('ai.crm.seo_types.'.$issue['type']).'] '.$issue['title'].': '
                    .implode(', ', array_map(fn (string $p): string => __('ai.crm.seo.'.$p), $issue['problems']));
            }
        }

        $result['issues'] = array_slice($result['issues'], 0, 30);

        return new ToolResult(implode("\n", $lines), $result);
    }
}
