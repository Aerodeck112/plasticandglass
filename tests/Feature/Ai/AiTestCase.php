<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Base for the AI module tests. No test ever reaches the network: stray requests fail the test.
 */
abstract class AiTestCase extends TestCase
{
    use RefreshDatabase;

    public const KEY = 'sk-test-SECRET-KEY-0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('private');
        Storage::fake('public');

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * Fully configured Anthropic provider with every feature switched on.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function configureAi(array $overrides = []): void
    {
        settings()->setEncrypted('ai.api_key', self::KEY);

        foreach ($overrides + [
            'ai.enabled' => true,
            'ai.provider' => 'anthropic',
            'ai.model' => 'claude-opus-5-5',
            'ai.public_assistant_enabled' => true,
            'ai.admin_assistant_enabled' => true,
            'ai.photo_analysis_enabled' => true,
            'ai.price_input_per_million' => 4,
            'ai.price_output_per_million' => 20,
        ] as $key => $value) {
            settings()->set($key, $value);
        }
    }

    /**
     * @param  array<int, string>  $permissions
     */
    protected function userWith(array $permissions, bool $panel = true): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo(array_merge($panel ? ['admin.access'] : [], $permissions));

        return $user;
    }

    /**
     * Anthropic Messages API response body.
     *
     * @param  array<int, array<string, mixed>>|string  $content
     * @return array<string, mixed>
     */
    protected function anthropicBody(array|string $content, string $stop = 'end_turn', int $in = 1000, int $out = 500): array
    {
        return [
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => is_string($content) ? [['type' => 'text', 'text' => $content]] : $content,
            'stop_reason' => $stop,
            'usage' => ['input_tokens' => $in, 'output_tokens' => $out],
        ];
    }

    /**
     * Structured public reply as the model would return it.
     */
    protected function reply(string $text, string $action = 'none', ?string $formKey = null): string
    {
        return (string) json_encode(['reply' => $text, 'suggested_action' => $action, 'form_key' => $formKey], JSON_UNESCAPED_UNICODE);
    }

    protected function fakeAnthropic(array|string ...$bodies): void
    {
        $sequence = Http::sequence();

        foreach ($bodies as $body) {
            $sequence->push(is_string($body) ? $this->anthropicBody($body) : $body);
        }

        Http::fake(['api.anthropic.com/*' => $sequence]);
    }

    protected function jpeg(int $width = 800, int $height = 600): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 180, 180, 190));
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
