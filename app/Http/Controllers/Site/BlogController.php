<?php

namespace App\Http\Controllers\Site;

use App\Models\Post;
use App\Services\Seo\InternalLinks;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use App\Models\PostCategory;
use App\View\Site\Html;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BlogController extends SiteController
{
    public function index(Request $request): View
    {
        $slug = $request->query('categorie');
        $category = is_string($slug) && $slug !== '' ? PostCategory::query()->where('slug', $slug)->first() : null;

        $posts = Post::query()->published()->with(['coverMedia', 'category'])
            ->when($category, fn ($q) => $q->where('category_id', $category->id))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(9)->withQueryString();

        return view('site.blog.index', [
            'posts' => $posts,
            'category' => $category,
            'categories' => PostCategory::query()->ordered()->whereHas('posts', fn ($q) => $q->published())->get(),
        ]);
    }

    public function show(Request $request, string $slug, InternalLinks $links): View
    {
        $post = Post::query()->where('slug', $slug)->with(['coverMedia', 'category', 'author'])->firstOrFail();
        abort_unless($post->isPublished() || $this->isPreview($request), 404);
        $this->markPreview(! $post->isPublished());

        // Internal linking: articles on the same topic / in the same category first, newest articles as fallback.
        $related = EloquentCollection::make($links->relatedPosts($post, 3))->load('coverMedia');

        return view('site.blog.show', [
            'post' => $post,
            'minutes' => Html::readingMinutes($post->body),
            // Services are only suggested when the article is about a recognisable topic (never a random list).
            'services' => $links->topicsOf($post) === [] ? collect() : $links->relatedServices($post, 3),
            'related' => $related->isNotEmpty() ? $related : Post::query()->published()->whereKeyNot($post->getKey())->with('coverMedia')
                ->when($post->category_id, fn ($q) => $q->orderByRaw('category_id = ? desc', [$post->category_id]))
                ->orderByDesc('published_at')->limit(3)->get(),
        ]);
    }
}
