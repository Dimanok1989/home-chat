<?php

namespace Tests\Feature;

use App\Jobs\FetchLinkPreview;
use App\Models\ChatRoom;
use App\Models\LinkPreview;
use App\Models\User;
use App\Support\LinkPreviewFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class MessageEditTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_only_the_author_can_edit_within_one_hour_and_each_change_is_recorded(): void
    {
        $this->freezeSecond();
        $author = User::factory()->create();
        $reader = User::factory()->create();
        $room = ChatRoom::findOrCreateDirect($author->id, $reader->id);
        $message = $room->messages()->create(['user_id' => $author->id, 'body' => 'Исходный текст']);
        $url = "/api/messages/{$message->id}";

        $this->actingAs($reader)->patchJson($url, ['body' => 'Чужая правка'])->assertForbidden();

        $this->actingAs($author)->patchJson($url, ['body' => ' '])->assertUnprocessable();
        $this->patchJson($url, ['body' => 'Первая правка'])->assertOk()
            ->assertJsonPath('message.body', 'Первая правка')
            ->assertJsonPath('message.edited_at', now()->toIso8601String());

        $this->travel(59)->minutes();
        $this->patchJson($url, ['body' => 'Вторая правка'])->assertOk();
        $this->patchJson($url, ['body' => 'Вторая правка'])->assertOk();

        $this->travel(1)->minute();
        $this->patchJson($url, ['body' => 'Поздняя правка'])->assertForbidden();

        $this->assertSame('Вторая правка', $message->fresh()->body);
        $this->assertSame(['Исходный текст', 'Первая правка'], DB::table('message_edits')
            ->where('message_id', $message->id)->orderBy('id')->pluck('previous_body')->all());

        $this->actingAs($reader)->getJson("/api/messages?room_id={$room->id}")->assertOk()
            ->assertJsonPath('messages.0.body', 'Вторая правка');
    }

    public function test_a_preview_fetched_for_an_old_revision_is_not_attached(): void
    {
        Queue::fake();
        $author = User::factory()->create();
        $reader = User::factory()->create();
        $room = ChatRoom::findOrCreateDirect($author->id, $reader->id);
        $oldUrl = 'https://example.com/old';
        $newUrl = 'https://example.org/new';
        $message = $room->messages()->create(['user_id' => $author->id, 'body' => $oldUrl]);
        $preview = LinkPreview::query()->create(['url' => $oldUrl]);

        $fetcher = $this->mock(LinkPreviewFetcher::class);
        $fetcher->shouldReceive('resolveForUrl')->once()->with($oldUrl, false, $message->id)
            ->andReturnUsing(function () use ($author, $message, $newUrl, $preview) {
                $this->actingAs($author)->patchJson("/api/messages/{$message->id}", ['body' => $newUrl])
                    ->assertOk()->assertJsonPath('message.link_preview', null);

                return $preview;
            });

        (new FetchLinkPreview($message->id))->handle($fetcher);

        $this->assertNull($message->fresh()->link_preview_id);
        Queue::assertPushed(FetchLinkPreview::class, fn ($job) => $job->messageId === $message->id);
    }
}
