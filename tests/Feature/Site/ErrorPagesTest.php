<?php

namespace Tests\Feature\Site;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function codes(): array
    {
        return [
            '403' => [403, 'Acces nepermis'],
            '419' => [419, 'Pagina a expirat'],
            '429' => [429, 'Prea multe cereri'],
            '500' => [500, 'A apărut o eroare'],
        ];
    }

    #[DataProvider('codes')]
    public function test_error_pages_are_romanian_and_csp_safe(int $code, string $title): void
    {
        Route::middleware('web')->get('/_test/abort/{code}', fn (int $code) => abort($code));

        $response = $this->get('/_test/abort/'.$code);

        $response->assertStatus($code)->assertSee($title)->assertSee('Înapoi la prima pagină');

        $html = $response->getContent();
        $this->assertStringContainsString('<html lang="ro">', $html);
        $this->assertStringContainsString('noindex', $html);
        // Strict CSP: no inline style attributes and every <style> carries the nonce.
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/', $html);
        $this->assertDoesNotMatchRegularExpression('/<style(?![^>]*nonce=)/', $html);
        $this->assertStringNotContainsString('<script', $html);
    }
}
