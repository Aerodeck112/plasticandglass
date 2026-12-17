<?php

namespace App\Services\Prospecting\Http;

class FetchResult
{
    /**
     * @param  array<int, string>  $redirects
     */
    public function __construct(
        public readonly string $url,
        public readonly int $status,
        public readonly string $contentType,
        public readonly string $body,
        public readonly array $redirects = [],
    ) {}

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function isHtml(): bool
    {
        return str_contains($this->contentType, 'html');
    }

    /**
     * @return array<mixed>|null
     */
    public function json(): ?array
    {
        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : null;
    }
}
