<?php

namespace Tests\Feature\Core;

use App\Providers\Filament\AdminPanelProvider;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;
use Filament\Support\View\Components\LinkComponent;
use Tests\TestCase;

class AdminPanelBrandColorTest extends TestCase
{
    public function test_panel_primary_colour_is_the_brand_red_from_the_design_tokens(): void
    {
        $tokens = (string) file_get_contents(resource_path('css/tokens.css'));

        foreach ([400 => '--pg-red-300', 600 => '--pg-red-600', 700 => '--pg-red-700'] as $shade => $token) {
            $this->assertSame(1, preg_match('/'.preg_quote($token, '/').':\s*(#[0-9a-f]{6})/i', $tokens, $m), $token);
            $this->assertSame(strtolower($m[1]), AdminPanelProvider::BRAND_RED[$shade], $token);
        }

        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $panel->boot();

        $this->assertSame(Color::convertToOklch('#d40708'), FilamentColor::getColor('primary')[600]);
    }

    public function test_primary_buttons_and_links_keep_wcag_aa_contrast(): void
    {
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $panel->boot();

        $primary = FilamentColor::getColor('primary');
        $gray = FilamentColor::getColor('gray');
        $shade = fn (int $shade): string => $shade === 0 ? '#ffffff' : $primary[$shade];

        // Solid buttons: text on background, normal and hover, light and dark mode.
        $button = (new ButtonComponent(isOutlined: false))->getColorMap($primary);
        foreach ([['text', 'bg'], ['hover:text', 'hover:bg'], ['dark:text', 'dark:bg'], ['dark:hover:text', 'dark:hover:bg']] as [$text, $bg]) {
            $ratio = Color::calculateContrastRatio($shade($button[$text]), $shade($button[$bg]));
            $this->assertGreaterThanOrEqual(4.5, $ratio, "button {$text} on {$bg}: {$ratio}");
        }

        // Links / outlined buttons: red text on the light and dark page surfaces.
        $link = (new LinkComponent)->getColorMap($primary);
        $this->assertGreaterThanOrEqual(4.5, Color::calculateContrastRatio($primary[$link['text']], '#ffffff'));
        $this->assertGreaterThanOrEqual(4.5, Color::calculateContrastRatio($primary[$link['dark:text']], $gray[900]));
    }
}
