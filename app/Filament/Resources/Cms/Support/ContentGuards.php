<?php

namespace App\Filament\Resources\Cms\Support;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\Testimonial;
use App\Services\Media\HtmlSanitizer;
use Illuminate\Validation\ValidationException;

/**
 * Business rules enforced when CMS records are saved, whoever writes them (see CmsServiceProvider).
 */
class ContentGuards
{
    /**
     * Blog workflow: draft → review → published. An AI generated post needs a human reviewer before publishing.
     */
    public static function post(Post $post): void
    {
        if ($post->status !== PostStatus::Published) {
            return;
        }

        if ($post->ai_generated && blank($post->reviewed_by)) {
            throw ValidationException::withMessages([
                'status' => __('cms.posts.ai_review_required'),
            ]);
        }

        if ($post->published_at === null) {
            $post->published_at = now();
        }
    }

    /**
     * "Verified" means the company can point to the public source of the testimonial.
     */
    public static function testimonial(Testimonial $testimonial): void
    {
        if ($testimonial->is_verified && (blank($testimonial->source) || blank($testimonial->source_url))) {
            throw ValidationException::withMessages([
                'is_verified' => __('cms.testimonials.source_required'),
            ]);
        }
    }

    /**
     * Sanitise the rich text values ("html" keys) of page blocks, recursively.
     *
     * @param  array<int|string, mixed>  $blocks
     * @return array<int|string, mixed>
     */
    public static function sanitizeBlocks(array $blocks): array
    {
        $sanitizer = app(HtmlSanitizer::class);

        $walk = function (array $items) use (&$walk, $sanitizer): array {
            foreach ($items as $key => $value) {
                if (is_array($value)) {
                    $items[$key] = $walk($value);
                } elseif ($key === 'html' && is_string($value)) {
                    $items[$key] = $sanitizer->sanitize($value);
                }
            }

            return $items;
        };

        return $walk($blocks);
    }
}
