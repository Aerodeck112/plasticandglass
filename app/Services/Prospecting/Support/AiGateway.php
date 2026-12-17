<?php

namespace App\Services\Prospecting\Support;

use Throwable;

/**
 * Thin adapter over the AI team's `App\Services\Ai\AiManager` contract
 * (`isConfigured(): bool`, `generate(feature, system, user, options): AiResult{ok, text, error}`).
 * Keeps the Growth module working (deterministic templates) when the AI module is absent or not configured.
 */
class AiGateway
{
    public const MANAGER = 'App\\Services\\Ai\\AiManager';

    public function isConfigured(): bool
    {
        try {
            $manager = $this->manager();

            return $manager !== null && (bool) $manager->isConfigured();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, text: ?string, error: ?string, cost: float}
     */
    public function generate(string $feature, string $system, string $user, array $options = []): array
    {
        try {
            $manager = $this->manager();

            if ($manager === null || ! $manager->isConfigured()) {
                return ['ok' => false, 'text' => null, 'error' => 'AI neconfigurat', 'cost' => 0.0];
            }

            $result = $manager->generate($feature, $system, $user, $options);

            return [
                'ok' => (bool) ($result->ok ?? false),
                'text' => isset($result->text) ? (string) $result->text : null,
                'error' => isset($result->error) ? (string) $result->error : null,
                'cost' => isset($result->cost) && is_numeric($result->cost) ? (float) $result->cost : 0.0,
            ];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'text' => null, 'error' => class_basename($e), 'cost' => 0.0];
        }
    }

    protected function manager(): ?object
    {
        return class_exists(self::MANAGER) ? app(self::MANAGER) : null;
    }
}
