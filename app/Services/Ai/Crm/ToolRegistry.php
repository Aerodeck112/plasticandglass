<?php

namespace App\Services\Ai\Crm;

use App\Models\User;
use App\Services\Ai\Crm\Tools\CommercialInsightsTool;
use App\Services\Ai\Crm\Tools\KpiReportTool;
use App\Services\Ai\Crm\Tools\LeadSummaryTool;
use App\Services\Ai\Crm\Tools\PrioritizeLeadsTool;
use App\Services\Ai\Crm\Tools\ProposeBlogPostTool;
use App\Services\Ai\Crm\Tools\ProposeEmailCampaignTool;
use App\Services\Ai\Crm\Tools\ProposeQuoteDraftTool;
use App\Services\Ai\Crm\Tools\ProspectAnalysisTool;
use App\Services\Ai\Crm\Tools\SeoOpportunitiesTool;
use App\Services\Ai\Crm\Tools\Tool;
use App\Services\Ai\Crm\Tools\UncontactedLeadsTool;

class ToolRegistry
{
    public const TOOLS = [
        LeadSummaryTool::class,
        PrioritizeLeadsTool::class,
        UncontactedLeadsTool::class,
        ProposeQuoteDraftTool::class,
        ProspectAnalysisTool::class,
        ProposeEmailCampaignTool::class,
        KpiReportTool::class,
        CommercialInsightsTool::class,
        ProposeBlogPostTool::class,
        SeoOpportunitiesTool::class,
    ];

    /**
     * Tools the user is allowed to use, keyed by name.
     *
     * @return array<string, Tool>
     */
    public function for(User $user): array
    {
        $tools = [];

        foreach (self::TOOLS as $class) {
            /** @var Tool $tool */
            $tool = app($class);

            if ($tool->allowed($user)) {
                $tools[$tool->name()] = $tool;
            }
        }

        return $tools;
    }

    public function get(string $name): ?Tool
    {
        foreach (self::TOOLS as $class) {
            $tool = app($class);

            if ($tool->name() === $name) {
                return $tool;
            }
        }

        return null;
    }
}
