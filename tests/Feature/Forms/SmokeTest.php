<?php

namespace Tests\Feature\Forms;

use App\Models\Lead;
use App\Services\Forms\FormCatalog;

class SmokeTest extends FormsTestCase
{
    public function test_pages_render(): void
    {
        $this->withoutExceptionHandling();
        foreach (['forms.quote', 'forms.claim', 'forms.appointment'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_quote_submit(): void
    {
        $this->withoutExceptionHandling();
        $r = $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $this->quotePayload(['car_doc' => [$this->jpeg('talon.jpg')]]));
        $r->assertSessionHasNoErrors();
        $r->assertRedirect(route('forms.thanks'));
        $this->assertSame(1, Lead::count());
        $this->get(route('forms.thanks'))->assertOk()->assertSee(Lead::first()->formSubmissions()->first()->reference);
    }
}
