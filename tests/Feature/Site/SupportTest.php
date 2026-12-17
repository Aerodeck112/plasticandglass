<?php

namespace Tests\Feature\Site;

use App\View\Site\Html;
use App\View\Site\SiteData;

class SupportTest extends SiteTestCase
{
    public function test_html_clean_strips_scripts_handlers_inline_styles_and_unsafe_urls(): void
    {
        $clean = (string) Html::clean('<p style="color:red" onclick="x()">Text <a href="javascript:alert(1)">link</a></p><script>bad()</script><iframe src="https://x.test"></iframe>');

        $this->assertStringContainsString('Text', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
    }

    public function test_items_accept_description_or_text_keys_and_drop_empty_rows(): void
    {
        $items = Html::items([
            ['title' => 'Unu', 'description' => 'A'],
            ['title' => 'Doi', 'text' => 'B'],
            ['title' => ''],
            'Doar titlu',
            42,
        ]);

        $this->assertCount(3, $items);
        $this->assertSame('A', $items[0]['text']);
        $this->assertSame('B', $items[1]['text']);
        $this->assertNull($items[2]['text']);
        $this->assertSame('Unu', $items[0]['title']);
    }

    public function test_safe_url_rejects_script_schemes(): void
    {
        $this->assertNull(Html::safeUrl('javascript:alert(1)'));
        $this->assertNull(Html::safeUrl('data:text/html,x'));
        $this->assertSame('/contact', Html::safeUrl('/contact'));
        $this->assertSame('https://example.test/a', Html::safeUrl('https://example.test/a'));
    }

    public function test_schedule_merges_consecutive_days_with_same_hours(): void
    {
        $days = [];
        foreach (['monday' => 'Luni', 'tuesday' => 'Marți', 'wednesday' => 'Miercuri', 'thursday' => 'Joi', 'friday' => 'Vineri'] as $key => $label) {
            $days[$key] = ['label' => $label, 'open' => '08:00', 'close' => '17:00', 'closed' => false];
        }
        $days['saturday'] = ['label' => 'Sâmbătă', 'open' => null, 'close' => null, 'closed' => true];
        $this->company(['schedule' => $days]);

        $rows = app(SiteData::class)->schedule();

        $this->assertSame('08:00–17:00', $rows[0]['hours']);
        $this->assertStringContainsString('Luni', $rows[0]['days']);
        $this->assertStringContainsString('Vineri', $rows[0]['days']);
        $this->assertCount(2, $rows);
    }

    public function test_phone_and_whatsapp_links_are_absent_without_settings(): void
    {
        $site = app(SiteData::class);

        $this->assertNull($site->telHref());
        $this->assertNull($site->whatsappHref());
        $this->assertNull($site->mailHref());
        $this->assertSame([], $site->schedule());
        $this->assertNull($site->founded());
    }
}
