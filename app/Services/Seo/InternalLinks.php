<?php

namespace App\Services\Seo;

use App\Models\Post;
use App\Models\Service;
use Illuminate\Support\Collection;

/**
 * Internal-linking helper: related services / articles for a page, chosen by explicit relations first
 * (same category), then by shared topic words in the slug/title. Only published records are returned.
 */
class InternalLinks
{
    /** Topic groups used to relate content that has no explicit relation. */
    public const TOPICS = [
        'parbriz' => ['parbriz', 'parbrize', 'geam'],
        'caroserie' => ['tinichigerie', 'caroserie', 'vopsitorie', 'vopsit', 'bara', 'bare', 'plastic'],
        'dauna' => ['dauna', 'daune', 'asigurare', 'rca', 'casco', 'constatare', 'dosar', 'accident'],
        'mecanica' => ['mecanica', 'diagnosticare', 'diagnoza', 'electrica', 'climatizare', 'flote', 'flota', 'intretinere'],
    ];

    /**
     * @return Collection<int, Service>
     */
    public function relatedServices(Service|Post $subject, int $limit = 3): Collection
    {
        $topics = $this->topicsOf($subject);

        $candidates = Service::query()->published()->ordered()
            ->when($subject instanceof Service, fn ($query) => $query->whereKeyNot($subject->getKey()))
            ->get();

        return $candidates
            ->map(fn (Service $service): array => [
                'model' => $service,
                'score' => count(array_intersect($topics, $this->topicsOf($service)))
                    + ($subject instanceof Service && filled($subject->category) && $subject->category === $service->category ? 2 : 0),
            ])
            ->sortByDesc('score')
            ->take($limit)
            ->pluck('model')
            ->values();
    }

    /**
     * @return Collection<int, Post>
     */
    public function relatedPosts(Service|Post $subject, int $limit = 3): Collection
    {
        $topics = $this->topicsOf($subject);

        $candidates = Post::query()->published()->orderByDesc('published_at')
            ->when($subject instanceof Post, fn ($query) => $query->whereKeyNot($subject->getKey()))
            ->limit(100)
            ->get();

        return $candidates
            ->map(fn (Post $post): array => [
                'model' => $post,
                'score' => count(array_intersect($topics, $this->topicsOf($post)))
                    + ($subject instanceof Post && $subject->category_id && $subject->category_id === $post->category_id ? 1 : 0),
            ])
            ->filter(fn (array $row): bool => $row['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->pluck('model')
            ->values();
    }

    /**
     * [label, url] pairs ready for a "Vezi și" block.
     *
     * @return array<int, array{label: string, url: string}>
     */
    public function links(Service|Post $subject, int $limit = 4): array
    {
        return $this->relatedServices($subject, $limit)->concat($this->relatedPosts($subject, $limit))
            ->take($limit)
            ->map(fn ($model): array => ['label' => (string) $model->title, 'url' => (string) SeoUrls::pathFor($model)])
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function topicsOf(Service|Post $model): array
    {
        $haystack = str_replace('-', ' ', (string) $model->slug).' '.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $model->title));
        $words = preg_split('/\s+/', $haystack) ?: [];
        $topics = [];

        foreach (self::TOPICS as $topic => $keywords) {
            if (array_intersect($keywords, $words) !== []) {
                $topics[] = $topic;
            }
        }

        return $topics;
    }
}
