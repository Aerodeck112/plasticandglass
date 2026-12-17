<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms\HomeSectionResource\Pages\EditHomeSection;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Models\HomeSection;
use Livewire\Livewire;

class IconFieldTest extends CmsTestCase
{
    public function test_icon_options_follow_the_site_sprite_without_interface_controls(): void
    {
        $options = CmsFields::iconOptions();

        $this->assertArrayHasKey('windshield', $options);
        $this->assertSame('Parbriz', $options['windshield']);
        $this->assertArrayNotHasKey('close', $options);
        $this->assertArrayNotHasKey('facebook', $options);

        if (is_file(public_path('img/site/icons.svg'))) {
            $this->assertArrayHasKey('handshake', $options);
        }
    }

    public function test_a_section_with_sprite_icons_and_a_retired_icon_can_still_be_saved(): void
    {
        $items = [
            ['title' => 'Unu', 'text' => 'Text', 'icon' => 'handshake'],
            ['title' => 'Doi', 'text' => 'Text', 'icon' => 'pictograma-veche'],
            ['title' => 'Trei', 'text' => 'Text', 'icon' => null],
        ];
        $section = HomeSection::factory()->create(['key' => 'advantages', 'content' => ['items' => $items]]);
        $this->asEditor();

        Livewire::test(EditHomeSection::class, ['record' => $section->getRouteKey()])
            ->fillForm(['title' => 'Avantaje'])
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = $section->refresh()->content['items'];
        $this->assertSame(['handshake', 'pictograma-veche'], [$saved[0]['icon'], $saved[1]['icon']]);
        $this->assertSame('Avantaje', $section->title);

        // Anything that is not a plain icon name is refused.
        $items[0]['icon'] = '"><script>alert(1)</script>';
        $section->update(['content' => ['items' => $items]]);

        Livewire::test(EditHomeSection::class, ['record' => $section->getRouteKey()])
            ->call('save')
            ->assertHasFormErrors();
    }
}
