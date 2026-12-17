<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\Cms;
use App\Models\Banner;
use App\Models\BeforeAfter;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\Media;
use App\Models\PortfolioItem;
use App\Models\Service;
use App\Models\Slide;
use App\Models\Testimonial;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Happy-path create / edit for the simpler content resources.
 */
class ContentResourcesTest extends CmsTestCase
{
    public function test_service_create_and_edit_with_repeaters_matching_the_site_contract(): void
    {
        $hero = Media::factory()->create();
        $this->asEditor();

        Livewire::test(Cms\ServiceResource\Pages\CreateService::class)
            ->fillForm([
                'title' => 'Înlocuire parbriz',
                'short_title' => 'Parbrize',
                'category' => 'parbrize',
                'excerpt' => 'Rezumat',
                'body' => '<p>Descriere</p><script>x()</script>',
                'hero_media_id' => $hero->id,
                'animation' => 'windshield',
                'icon' => 'windshield',
                'process_steps' => [['title' => 'Constatare', 'text' => 'Verificăm dauna']],
                'benefits' => [['title' => 'Programare rapidă', 'text' => 'Detalii', 'icon' => 'calendar']],
                'faqs' => [['question' => 'Cât durează?', 'answer' => 'Depinde de lucrare.']],
                'show_on_home' => true,
                'is_published' => true,
                'sort_order' => 3,
                'meta_description' => 'Descriere SEO',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $service = Service::query()->where('slug', 'inlocuire-parbriz')->firstOrFail();

        $this->assertSame($hero->id, $service->hero_media_id);
        $this->assertSame('windshield', $service->animation->value);
        $this->assertSame([['title' => 'Constatare', 'text' => 'Verificăm dauna']], $service->process_steps);
        $this->assertSame([['title' => 'Programare rapidă', 'text' => 'Detalii', 'icon' => 'calendar']], $service->benefits);
        $this->assertSame([['question' => 'Cât durează?', 'answer' => 'Depinde de lucrare.']], $service->faqs);
        $this->assertTrue($service->show_on_home);
        $this->assertSame(3, $service->sort_order);
        $this->assertSame('<p>Descriere</p>', $service->body);

        Livewire::test(Cms\ServiceResource\Pages\EditService::class, ['record' => $service->getRouteKey()])
            ->assertFormSet(['title' => 'Înlocuire parbriz', 'hero_media_id' => $hero->id])
            ->fillForm(['title' => 'Înlocuire parbriz auto', 'is_published' => false, 'process_steps' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $service->refresh();
        $this->assertSame('Înlocuire parbriz auto', $service->title);
        $this->assertSame('inlocuire-parbriz', $service->slug);
        $this->assertFalse($service->is_published);
        $this->assertEmpty($service->process_steps);

        Livewire::test(Cms\ServiceResource\Pages\CreateService::class)
            ->fillForm(['title' => '', 'sort_order' => 0])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required']);
    }

    public function test_services_can_be_reordered(): void
    {
        $a = Service::factory()->create(['sort_order' => 1]);
        $b = Service::factory()->create(['sort_order' => 2]);

        $this->asEditor();

        Livewire::test(Cms\ServiceResource\Pages\ListServices::class)
            ->call('reorderTable', [(string) $b->id, (string) $a->id]);

        $this->assertLessThan($a->refresh()->sort_order, $b->refresh()->sort_order);
    }

    public function test_slide_create_and_edit(): void
    {
        $desktop = Media::factory()->create();
        $mobile = Media::factory()->create();
        $service = Service::factory()->create();
        $this->asEditor();

        Livewire::test(Cms\SlideResource\Pages\CreateSlide::class)
            ->fillForm([
                'title' => 'Reparații caroserie',
                'subtitle' => 'Subtitlu',
                'media_id' => $desktop->id,
                'mobile_media_id' => $mobile->id,
                'cta_label' => 'Cere ofertă',
                'cta_url' => '/cerere-oferta',
                'secondary_cta_label' => 'Sună',
                'secondary_cta_url' => 'tel:+40123',
                'service_id' => $service->id,
                'is_active' => true,
                'sort_order' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $slide = Slide::query()->where('title', 'Reparații caroserie')->firstOrFail();
        $this->assertSame([$desktop->id, $mobile->id, $service->id], [$slide->media_id, $slide->mobile_media_id, $slide->service_id]);
        $this->assertSame('tel:+40123', $slide->secondary_cta_url);

        Livewire::test(Cms\SlideResource\Pages\EditSlide::class, ['record' => $slide->getRouteKey()])
            ->fillForm(['cta_url' => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors(['cta_url']);

        Livewire::test(Cms\SlideResource\Pages\EditSlide::class, ['record' => $slide->getRouteKey()])
            ->fillForm(['cta_label' => 'Fără link', 'cta_url' => null])
            ->call('save')
            ->assertHasFormErrors(['cta_url']);

        Livewire::test(Cms\SlideResource\Pages\EditSlide::class, ['record' => $slide->getRouteKey()])
            ->fillForm(['is_active' => false, 'title' => 'Titlu nou'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($slide->refresh()->is_active);
        $this->assertSame('Titlu nou', $slide->title);

        Livewire::test(Cms\SlideResource\Pages\ListSlides::class)->callTableBulkAction('enable_is_active', [$slide]);
        $this->assertTrue($slide->refresh()->is_active);
    }

    public function test_banner_create_and_edit(): void
    {
        $this->asEditor();

        Livewire::test(Cms\BannerResource\Pages\CreateBanner::class)
            ->fillForm([
                'placement' => 'home-top',
                'title' => 'Anunț',
                'text' => 'Text',
                'starts_at' => '2027-01-10 08:00',
                'ends_at' => '2027-01-01 08:00',
                'sort_order' => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['ends_at']);

        Livewire::test(Cms\BannerResource\Pages\CreateBanner::class)
            ->fillForm(['placement' => 'Home Top!', 'sort_order' => 0])
            ->call('create')
            ->assertHasFormErrors(['placement']);

        Livewire::test(Cms\BannerResource\Pages\CreateBanner::class)
            ->fillForm(['placement' => 'home-top', 'title' => 'Anunț', 'starts_at' => '2027-01-01 08:00', 'ends_at' => '2027-01-10 08:00', 'sort_order' => 2, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $banner = Banner::query()->where('title', 'Anunț')->firstOrFail();
        $this->assertSame('home-top', $banner->placement);
        $this->assertSame('2027-01-10', $banner->ends_at->format('Y-m-d'));

        Livewire::test(Cms\BannerResource\Pages\EditBanner::class, ['record' => $banner->getRouteKey()])
            ->fillForm(['title' => 'Anunț actualizat', 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Anunț actualizat', $banner->refresh()->title);
        $this->assertFalse($banner->is_active);
    }

    public function test_faq_create_and_edit_sanitises_the_answer(): void
    {
        $service = Service::factory()->create();
        $this->asEditor();

        Livewire::test(Cms\FaqResource\Pages\CreateFaq::class)
            ->fillForm([
                'question' => 'Lucrați cu programare?',
                'answer' => '<p>Da, <a href="/programare" onclick="x()">aici</a>.</p><img src=x onerror=alert(1)>',
                'category' => 'general',
                'service_id' => $service->id,
                'sort_order' => 1,
                'is_published' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $faq = Faq::query()->where('question', 'Lucrați cu programare?')->firstOrFail();
        $this->assertStringContainsString('<a href="/programare">aici</a>', $faq->answer);
        $this->assertStringNotContainsString('onerror', $faq->answer);
        $this->assertSame($service->id, $faq->service_id);

        Livewire::test(Cms\FaqResource\Pages\EditFaq::class, ['record' => $faq->getRouteKey()])
            ->fillForm(['question' => 'Este nevoie de programare?', 'service_id' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Este nevoie de programare?', $faq->refresh()->question);
        $this->assertNull($faq->service_id);
    }

    public function test_home_section_structured_content_for_known_keys(): void
    {
        $photos = Media::factory()->count(2)->create();
        $this->asEditor();

        Livewire::test(Cms\HomeSectionResource\Pages\CreateHomeSection::class)
            ->fillForm([
                'key' => 'insurance',
                'title' => 'Ai o daună auto?',
                'subtitle' => 'Subtitlu',
                'is_visible' => true,
                'sort_order' => 2,
                'content' => [
                    'text' => 'Trimite-ne fotografiile.',
                    'items' => [['title' => 'Trimiți fotografii', 'text' => 'Din formular', 'icon' => 'camera']],
                    'cta_label' => 'Trimite fotografiile',
                    'cta_url' => '/dauna-auto',
                    'note' => 'În condițiile aplicabile fiecărui dosar de daună.',
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $section = HomeSection::query()->where('key', 'insurance')->firstOrFail();
        $this->assertSame('Trimite-ne fotografiile.', $section->content['text']);
        $this->assertSame([['title' => 'Trimiți fotografii', 'text' => 'Din formular', 'icon' => 'camera']], array_values($section->content['items']));
        $this->assertSame('/dauna-auto', $section->content['cta_url']);
        $this->assertArrayHasKey('note', $section->content);
        $this->assertArrayNotHasKey('limit', $section->content);
        $this->assertArrayNotHasKey('media_ids', $section->content);

        // Edit: the key is locked, the structured fields of that key are loaded and saved back.
        Livewire::test(Cms\HomeSectionResource\Pages\EditHomeSection::class, ['record' => $section->getRouteKey()])
            ->assertFormSet(['key' => 'insurance', 'content.cta_label' => 'Trimite fotografiile'])
            ->fillForm(['is_visible' => false, 'content.cta_url' => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors(['content.cta_url']);

        Livewire::test(Cms\HomeSectionResource\Pages\EditHomeSection::class, ['record' => $section->getRouteKey()])
            ->fillForm(['is_visible' => false, 'content.cta_url' => '/reparatii-prin-asigurare'])
            ->call('save')
            ->assertHasNoFormErrors();

        $section->refresh();
        $this->assertFalse($section->is_visible);
        $this->assertSame('insurance', $section->key);
        $this->assertSame('/reparatii-prin-asigurare', $section->content['cta_url']);

        // Other shapes: list of animations, limits, media ids.
        Livewire::test(Cms\HomeSectionResource\Pages\CreateHomeSection::class)
            ->fillForm(['key' => 'interactive', 'sort_order' => 3, 'content' => ['items' => ['windshield', 'bumper']]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(['windshield', 'bumper'], HomeSection::query()->where('key', 'interactive')->firstOrFail()->content['items']);

        Livewire::test(Cms\HomeSectionResource\Pages\CreateHomeSection::class)
            ->fillForm(['key' => 'reviews', 'sort_order' => 4, 'content' => ['limit' => 4]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertEquals(4, HomeSection::query()->where('key', 'reviews')->firstOrFail()->content['limit']);

        Livewire::test(Cms\HomeSectionResource\Pages\CreateHomeSection::class)
            ->fillForm(['key' => 'workshop', 'sort_order' => 5, 'content' => ['text' => 'Atelier', 'media_ids' => $photos->pluck('id')->all()]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame($photos->pluck('id')->all(), HomeSection::query()->where('key', 'workshop')->firstOrFail()->content['media_ids']);

        // Duplicate key is refused.
        Livewire::test(Cms\HomeSectionResource\Pages\CreateHomeSection::class)
            ->fillForm(['key' => 'reviews', 'sort_order' => 1])
            ->call('create')->assertHasFormErrors(['key']);
    }

    public function test_every_known_home_section_key_has_a_structured_form(): void
    {
        $expected = ['services', 'insurance', 'interactive', 'before_after', 'workshop', 'process', 'advantages', 'portfolio', 'fleets', 'reviews', 'faq', 'quick_quote', 'contact_map'];

        $this->assertSame($expected, array_keys(Cms\HomeSectionResource::KEYS));

        foreach ($expected as $key) {
            $this->assertNotEmpty(Cms\HomeSectionResource::contentFields($key), $key);
        }
    }

    public function test_home_section_with_unknown_key_uses_the_key_value_editor(): void
    {
        $this->asEditor();

        Livewire::test(Cms\HomeSectionResource\Pages\CreateHomeSection::class)
            ->fillForm(['key' => 'promo_iarna', 'title' => 'Promo', 'sort_order' => 9, 'content' => ['mesaj' => 'Salut', 'link' => '/contact']])
            ->call('create')
            ->assertHasNoFormErrors();

        $section = HomeSection::query()->where('key', 'promo_iarna')->firstOrFail();
        $this->assertSame(['mesaj' => 'Salut', 'link' => '/contact'], $section->content);

        Livewire::test(Cms\HomeSectionResource\Pages\ListHomeSections::class)
            ->assertCanSeeTableRecords([$section])
            ->callTableBulkAction('disable_is_visible', [$section]);

        $this->assertFalse($section->refresh()->is_visible);
    }

    public function test_portfolio_create_and_edit_keeps_gallery_order_as_integers(): void
    {
        [$a, $b, $c] = Media::factory()->count(3)->create()->all();
        $service = Service::factory()->create();
        $this->asEditor();

        Livewire::test(Cms\PortfolioItemResource\Pages\CreatePortfolioItem::class)
            ->fillForm([
                'title' => 'Reparație aripă față',
                'summary' => 'Rezumat',
                'body' => '<p>Detalii</p>',
                'service_id' => $service->id,
                'vehicle_label' => 'Dacia Logan',
                'cover_media_id' => $a->id,
                'gallery' => [$c->id, $a->id, $b->id],
                'completed_on' => '2026-11-20',
                'is_published' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = PortfolioItem::query()->where('slug', 'reparatie-aripa-fata')->firstOrFail();
        $this->assertSame([$c->id, $a->id, $b->id], $item->gallery);
        $this->assertSame([$c->id, $a->id, $b->id], $item->galleryMedia()->pluck('id')->all());
        $this->assertSame('2026-11-20', $item->completed_on->format('Y-m-d'));

        Livewire::test(Cms\PortfolioItemResource\Pages\EditPortfolioItem::class, ['record' => $item->getRouteKey()])
            ->fillForm(['gallery' => [$b->id], 'is_published' => false, 'meta_title' => 'SEO portofoliu'])
            ->call('save')
            ->assertHasNoFormErrors();

        $item->refresh();
        $this->assertSame([$b->id], $item->gallery);
        $this->assertSame('SEO portofoliu', $item->meta_title);

        Livewire::test(Cms\PortfolioItemResource\Pages\EditPortfolioItem::class, ['record' => $item->getRouteKey()])
            ->fillForm(['cover_media_id' => 999999])
            ->call('save')
            ->assertHasFormErrors(['cover_media_id']);
    }

    public function test_before_after_requires_both_images_and_keeps_the_illustrative_flag(): void
    {
        [$before, $after] = Media::factory()->count(2)->create()->all();
        $this->asEditor();

        Livewire::test(Cms\BeforeAfterResource\Pages\CreateBeforeAfter::class)
            ->fillForm(['title' => 'Bară față', 'before_media_id' => $before->id, 'sort_order' => 0])
            ->call('create')
            ->assertHasFormErrors(['after_media_id']);

        Livewire::test(Cms\BeforeAfterResource\Pages\CreateBeforeAfter::class)
            ->fillForm(['title' => 'Bară față', 'before_media_id' => $before->id, 'after_media_id' => $before->id, 'sort_order' => 0])
            ->call('create')
            ->assertHasFormErrors(['after_media_id']);

        Livewire::test(Cms\BeforeAfterResource\Pages\CreateBeforeAfter::class)
            ->fillForm(['title' => 'Bară față', 'before_media_id' => $before->id, 'after_media_id' => $after->id, 'is_illustrative' => true, 'is_published' => true, 'sort_order' => 0])
            ->call('create')
            ->assertHasNoFormErrors();

        $record = BeforeAfter::query()->where('title', 'Bară față')->firstOrFail();
        $this->assertTrue($record->is_illustrative);

        Livewire::test(Cms\BeforeAfterResource\Pages\ListBeforeAfters::class)
            ->assertCanSeeTableRecords([$record])
            ->assertSee('Imagine ilustrativă');

        Livewire::test(Cms\BeforeAfterResource\Pages\EditBeforeAfter::class, ['record' => $record->getRouteKey()])
            ->fillForm(['is_illustrative' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($record->refresh()->is_illustrative);
    }

    public function test_testimonial_needs_source_and_url_to_be_verified(): void
    {
        $this->assertSame(0, Testimonial::query()->count(), 'Testimonials must never be seeded.');
        $this->asEditor();

        Livewire::test(Cms\TestimonialResource\Pages\CreateTestimonial::class)
            ->fillForm(['author_name' => 'Ion P.', 'content' => 'Text', 'rating' => 5, 'is_verified' => true])
            ->call('create')
            ->assertHasFormErrors(['source', 'source_url', 'is_verified']);

        Livewire::test(Cms\TestimonialResource\Pages\CreateTestimonial::class)
            ->fillForm(['author_name' => 'Ion P.', 'content' => 'Text', 'source' => 'Google', 'source_url' => 'nu-e-url', 'is_verified' => true])
            ->call('create')
            ->assertHasFormErrors(['source_url']);

        $this->assertSame(0, Testimonial::query()->count());

        Livewire::test(Cms\TestimonialResource\Pages\CreateTestimonial::class)
            ->fillForm(['author_name' => 'Ion P.', 'content' => 'Text', 'rating' => 5, 'is_verified' => false, 'is_published' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $testimonial = Testimonial::query()->firstOrFail();
        $this->assertFalse($testimonial->is_verified);

        Livewire::test(Cms\TestimonialResource\Pages\EditTestimonial::class, ['record' => $testimonial->getRouteKey()])
            ->fillForm(['source' => 'Google', 'source_url' => 'https://maps.google.com/?cid=1', 'is_verified' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($testimonial->refresh()->is_verified);

        // The rule also holds outside the admin form.
        $this->expectException(ValidationException::class);
        $testimonial->update(['source_url' => null]);
    }
}
