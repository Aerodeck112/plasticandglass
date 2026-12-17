<?php

namespace Tests\Feature\Cms;

use App\Enums\PostStatus;
use App\Filament\Resources\Cms\PostCategoryResource;
use App\Filament\Resources\Cms\PostResource;
use App\Filament\Resources\Cms\PostResource\Pages\CreatePost;
use App\Filament\Resources\Cms\PostResource\Pages\EditPost;
use App\Filament\Resources\Cms\PostResource\Pages\ListPosts;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class BlogWorkflowTest extends CmsTestCase
{
    public function test_category_create_and_edit(): void
    {
        $this->asEditor();

        Livewire::test(PostCategoryResource\Pages\CreatePostCategory::class)
            ->fillForm(['name' => 'Sfaturi și întreținere', 'sort_order' => 1])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = PostCategory::query()->where('slug', 'sfaturi-si-intretinere')->firstOrFail();

        Livewire::test(PostCategoryResource\Pages\EditPostCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm(['name' => 'Sfaturi', 'description' => 'Descriere'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Sfaturi', $category->refresh()->name);
        $this->assertSame('sfaturi-si-intretinere', $category->slug);
    }

    public function test_new_post_is_always_a_human_draft_with_a_sanitised_body(): void
    {
        $category = PostCategory::factory()->create();
        $this->asEditor();

        Livewire::test(CreatePost::class)
            ->fillForm([
                'title' => 'Cum îngrijești parbrizul iarna',
                'excerpt' => 'Rezumat',
                'body' => '<h2>Titlu</h2><p>Text</p><iframe src="https://evil.test"></iframe>',
                'category_id' => $category->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = Post::query()->where('slug', 'cum-ingrijesti-parbrizul-iarna')->firstOrFail();

        $this->assertSame(PostStatus::Draft, $post->status);
        $this->assertFalse($post->ai_generated);
        $this->assertNull($post->reviewed_by);
        $this->assertNull($post->published_at);
        $this->assertSame($this->editor->id, $post->author_id);
        $this->assertSame('<h2>Titlu</h2><p>Text</p>', $post->body);
    }

    public function test_workflow_draft_review_published_and_back(): void
    {
        $post = Post::factory()->create(['status' => PostStatus::Draft, 'ai_generated' => false, 'reviewed_by' => null, 'published_at' => null]);
        $this->asEditor();

        Livewire::test(ListPosts::class)
            ->assertTableActionVisible('submitForReview', $post)
            ->assertTableActionHidden('backToDraft', $post)
            ->callTableAction('submitForReview', $post);
        $this->assertSame(PostStatus::Review, $post->refresh()->status);
        $this->assertFalse($post->isPublished());

        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
            ->assertActionHidden('submitForReview')
            ->callAction('approveAndPublish');

        $post->refresh();
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame($this->editor->id, $post->reviewed_by);
        $this->assertNotNull($post->published_at);
        $this->assertTrue($post->isPublished());

        // Editing the content of a published post keeps its status.
        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['title' => 'Titlu corectat'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(PostStatus::Published, $post->refresh()->status);
        $this->assertSame('Titlu corectat', $post->title);

        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])->callAction('backToDraft');
        $this->assertSame(PostStatus::Draft, $post->refresh()->status);
    }

    public function test_ai_generated_post_cannot_be_published_without_a_recorded_human_reviewer(): void
    {
        $post = Post::factory()->create(['status' => PostStatus::Draft, 'ai_generated' => true, 'reviewed_by' => null, 'published_at' => null]);

        // Gate on every write path: direct model updates are refused …
        try {
            $post->update(['status' => PostStatus::Published]);
            $this->fail('An AI post was published without a reviewer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame('draft', DB::table('posts')->where('id', $post->id)->value('status'));

        // … and so is creating an already published AI post.
        try {
            Post::factory()->create(['status' => PostStatus::Published, 'ai_generated' => true, 'reviewed_by' => null]);
            $this->fail('An AI post was created as published without a reviewer.');
        } catch (ValidationException) {
            $this->assertSame(0, Post::query()->where('status', 'published')->count());
        }

        // Moving to review is fine and does not publish.
        $post->refresh()->update(['status' => PostStatus::Review]);
        $this->assertSame(0, Post::published()->count());

        // The form has no status / ai_generated / reviewer inputs to tamper with.
        $this->asEditor();
        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
            ->assertFormFieldDoesNotExist('status')
            ->assertFormFieldDoesNotExist('ai_generated')
            ->assertFormFieldDoesNotExist('reviewed_by')
            ->assertSee('Articol generat cu AI')
            ->fillForm(['title' => 'Titlu revizuit'])
            ->call('save')
            ->assertHasNoFormErrors();

        $post->refresh();
        $this->assertSame(PostStatus::Review, $post->status);
        $this->assertNull($post->reviewed_by);
        $this->assertTrue($post->ai_generated);

        // Approval by a person records the reviewer and publishes.
        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
            ->mountAction('approveAndPublish')
            ->assertMountedActionModalSee('generat cu AI')
            ->callMountedAction();

        $post->refresh();
        $this->assertSame(PostStatus::Published, $post->status);
        $this->assertSame($this->editor->id, $post->reviewed_by);
        $this->assertTrue($post->reviewer->is($this->editor));
        $this->assertSame(1, Post::published()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'post.approved')->exists());
    }

    public function test_user_without_update_permission_cannot_run_workflow_actions(): void
    {
        $post = Post::factory()->create(['status' => PostStatus::Review, 'ai_generated' => true, 'reviewed_by' => null]);

        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('blog.view');
        $this->actingAs($viewer);

        Livewire::test(ListPosts::class)
            ->assertCanSeeTableRecords([$post])
            ->assertTableActionHidden('approveAndPublish', $post)
            ->assertTableActionHidden('submitForReview', $post)
            ->assertTableActionHidden('backToDraft', $post);

        $this->assertSame(PostStatus::Review, $post->refresh()->status);
        $this->assertFalse(PostResource::canEdit($post));
    }
}
