<?php

namespace Tests\Unit\Growth;

use App\Services\Prospecting\Http\RobotsTxt;
use PHPUnit\Framework\TestCase;

class RobotsTxtTest extends TestCase
{
    public function test_empty_file_allows_everything(): void
    {
        $this->assertTrue((new RobotsTxt(''))->isAllowed('/orice', 'plasticandglassbot'));
    }

    public function test_wildcard_group_and_longest_match(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow: /privat\nAllow: /privat/public\nCrawl-delay: 7\n");

        $this->assertFalse($robots->isAllowed('/privat/x', 'plasticandglassbot'));
        $this->assertTrue($robots->isAllowed('/privat/public/pagina', 'plasticandglassbot'));
        $this->assertTrue($robots->isAllowed('/contact', 'plasticandglassbot'));
        $this->assertSame(7.0, $robots->crawlDelay('plasticandglassbot'));
    }

    public function test_specific_group_overrides_wildcard(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow:\n\nUser-agent: PlasticAndGlassBot\nDisallow: /\n");

        $this->assertFalse($robots->isAllowed('/', 'plasticandglassbot'));
        $this->assertTrue($robots->isAllowed('/', 'altbot'));
    }

    public function test_disallow_all_wildcards_and_end_anchor(): void
    {
        $this->assertFalse((new RobotsTxt("User-agent: *\nDisallow: /"))->isAllowed('/contact', 'plasticandglassbot'));

        $robots = new RobotsTxt("# comentariu\nUser-agent: *\nDisallow: /*.pdf$\nDisallow: /cauta*rezultate\n");

        $this->assertFalse($robots->isAllowed('/doc/oferta.pdf', 'plasticandglassbot'));
        $this->assertTrue($robots->isAllowed('/doc/oferta.pdf?x=1', 'plasticandglassbot'));
        $this->assertFalse($robots->isAllowed('/cauta/x/rezultate', 'plasticandglassbot'));
    }

    public function test_multiple_agents_share_a_group(): void
    {
        $robots = new RobotsTxt("User-agent: a\nUser-agent: plasticandglassbot\nDisallow: /x\n");

        $this->assertFalse($robots->isAllowed('/x/1', 'plasticandglassbot'));
    }
}
