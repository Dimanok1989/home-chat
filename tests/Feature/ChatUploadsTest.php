<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\ChatRoom;
use App\Models\ChatUpload;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;

class ChatUploadsTest extends TestCase
{
    use UsesDatabaseTransactions;

    public function test_chunked_file_and_photos_can_be_sent_together_and_downloaded_by_chat_members(): void
    {
        $disk = Storage::fake('local');
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();
        $room = ChatRoom::findOrCreateDirect($sender->id, $recipient->id);
        $firstPart = str_repeat('a', ChatUpload::CHUNK_SIZE);
        $lastPart = 'the end';
        $name = 'Акт №11 100%.txt';
        $this->actingAs($sender);
        $file = $this->startUpload($name, strlen($firstPart.$lastPart));
        $payload = ['room_id' => $room->id, 'upload_ids' => [$file]];

        $this->actingAs($outsider);
        $this->sendPart($file, 0, $firstPart)->assertNotFound();
        $this->postJson('/api/messages', ['user_id' => $recipient->id, 'upload_ids' => [$file]])
            ->assertUnprocessable();
        $this->actingAs($sender);

        $this->sendPart($file, ChatUpload::CHUNK_SIZE, $lastPart)->assertConflict();
        $this->sendPart($file, 0, $firstPart)->assertOk()->assertJsonPath('offset', ChatUpload::CHUNK_SIZE);
        $this->sendPart($file, 0, $firstPart)->assertOk()->assertJsonPath('offset', ChatUpload::CHUNK_SIZE);
        $this->postJson('/api/messages', $payload)->assertUnprocessable();
        $this->sendPart($file, ChatUpload::CHUNK_SIZE, $lastPart)->assertOk();

        $photo = UploadedFile::fake()->image('photo.png');
        $photoBytes = file_get_contents($photo->getPathname());

        foreach (['photo-1.png', 'photo-2.png'] as $photoName) {
            $id = $this->startUpload($photoName, strlen($photoBytes));
            $this->sendPart($id, 0, $photoBytes)->assertOk();
            $payload['upload_ids'][] = $id;
        }

        $message = $this->postJson('/api/messages', $payload)->assertCreated()
            ->assertJsonCount(3, 'message.attachments')
            ->assertJsonPath('message.attachments.0.original_name', $name)
            ->assertJsonPath('message.attachments.0.is_image', false)
            ->assertJsonPath('message.attachments.0.size', strlen($firstPart.$lastPart))
            ->assertJsonPath('message.attachments.1.is_image', true)
            ->assertJsonPath('message.attachments.2.is_image', true)
            ->json('message');

        $this->postJson('/api/messages', $payload)->assertUnprocessable();
        $this->assertDatabaseMissing('chat_uploads', ['id' => $file]);
        $this->assertSame($firstPart.$lastPart, $disk->get('chat/uploads/'.$file));

        $broadcast = new MessageSent(Message::findOrFail($message['id']));
        $this->assertSame($message['attachments'], $broadcast->broadcastWith()['attachments']);

        $fileUrl = $message['attachments'][0]['download_url'];
        $photoUrl = $message['attachments'][1]['url'];
        $this->actingAs($outsider)->get($fileUrl)->assertNotFound();
        $this->get($photoUrl)->assertNotFound();

        $download = $this->actingAs($recipient)->get($fileUrl)->assertOk()->assertDownload();
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode($name), $download->headers->get('Content-Disposition'));
        $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->postJson('/api/messages', [
            'room_id' => $room->id,
            'reply_to_id' => $message['id'],
            'body' => 'Получено',
        ])->assertCreated()
            ->assertJsonPath('message.reply_to.id', $message['id'])
            ->assertJsonPath('message.reply_to.preview', 'Вложения · 3');

        $this->actingAs($sender)->deleteJson('/api/messages/'.$message['id'])->assertOk();
        $this->actingAs($recipient)->get($fileUrl)->assertNotFound();
    }

    public function test_cleanup_removes_expired_staged_files(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $expired = $this->startUpload('expired.txt', 0);
        $active = $this->startUpload('active.txt', 0);
        ChatUpload::findOrFail($expired)->update(['expires_at' => now()->subMinute()]);

        $this->artisan('chat:prune-uploads')->assertSuccessful();

        $disk->assertMissing('chat/uploads/'.$expired);
        $disk->assertExists('chat/uploads/'.$active);
        $this->assertDatabaseMissing('chat_uploads', ['id' => $expired]);
    }

    public function test_audio_attachments_allow_playback_and_seeking_only_for_chat_members(): void
    {
        Storage::fake('local');
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();
        $room = ChatRoom::findOrCreateDirect($sender->id, $recipient->id);

        $samples = str_repeat(chr(128), 800);
        $wave = 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '
            .pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8)
            .'data'.pack('V', strlen($samples)).$samples;

        $this->actingAs($sender);
        $audio = $this->startUpload('Запись.wav', strlen($wave));
        $this->sendPart($audio, 0, $wave)->assertOk();
        $text = $this->startUpload('Документ.txt', 4);
        $this->sendPart($text, 0, 'test')->assertOk();

        $attachments = $this->postJson('/api/messages', [
            'room_id' => $room->id,
            'upload_ids' => [$audio, $text],
        ])->assertCreated()
            ->assertJsonPath('message.attachments.1.audio_url', null)
            ->json('message.attachments');

        $url = $attachments[0]['audio_url'];
        $this->actingAs($recipient)->get($url)->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->get($url, ['Range' => 'bytes=0-43'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-43/'.strlen($wave))
            ->assertHeader('Content-Length', '44');
        $this->get($attachments[0]['download_url'])->assertDownload();
        $this->get(route('chat.files.audio', $attachments[1]['id']))->assertNotFound();
        $this->getJson($url.'/neighbors')->assertOk()->assertExactJson(['previous' => null, 'next' => null]);

        $this->actingAs($sender);
        $secondAudio = $this->startUpload('Вторая запись.wav', strlen($wave));
        $this->sendPart($secondAudio, 0, $wave)->assertOk();
        $secondMessage = $this->postJson('/api/messages', [
            'room_id' => $room->id,
            'upload_ids' => [$secondAudio],
        ])->assertCreated()->json('message');

        $this->actingAs($recipient)->getJson($url.'/neighbors')->assertOk()
            ->assertJsonPath('previous', null)
            ->assertJsonPath('next.id', $secondMessage['attachments'][0]['id']);
        $this->getJson($secondMessage['attachments'][0]['audio_url'].'/neighbors')->assertOk()
            ->assertJsonPath('previous.id', $attachments[0]['id'])
            ->assertJsonPath('next', null);

        $this->actingAs($outsider)->get($url)->assertNotFound();
        $this->getJson($url.'/neighbors')->assertNotFound();

        $this->actingAs($sender)->deleteJson('/api/messages/'.$secondMessage['id'])->assertOk();
        $this->actingAs($recipient)->getJson($url.'/neighbors')->assertOk()
            ->assertExactJson(['previous' => null, 'next' => null]);
    }

    public function test_video_attachments_allow_playback_and_seeking_only_for_chat_members(): void
    {
        Storage::fake('local');
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();
        $room = ChatRoom::findOrCreateDirect($sender->id, $recipient->id);

        $mp4 = pack('N', 24).'ftypisom'.pack('N', 0).'isommp42';
        $this->actingAs($sender);
        $video = $this->startUpload('Видео.mp4', strlen($mp4));
        $this->sendPart($video, 0, $mp4)->assertOk();
        $text = $this->startUpload('Документ.txt', 4);
        $this->sendPart($text, 0, 'test')->assertOk();

        $attachments = $this->postJson('/api/messages', [
            'room_id' => $room->id,
            'upload_ids' => [$video, $text],
        ])->assertCreated()
            ->assertJsonPath('message.attachments.1.video_url', null)
            ->json('message.attachments');

        $url = $attachments[0]['video_url'];
        $this->actingAs($recipient)->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get($url, ['Range' => 'bytes=0-7'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-7/'.strlen($mp4));
        $this->get($attachments[0]['download_url'])->assertDownload();
        $this->get(route('chat.files.video', $attachments[1]['id']))->assertNotFound();
        $this->actingAs($outsider)->get($url)->assertNotFound();
    }

    private function startUpload(string $name, int $size): string
    {
        return $this->postJson('/api/chat/uploads', ['name' => $name, 'size' => $size])
            ->assertCreated()->assertJsonPath('chunk_size', ChatUpload::CHUNK_SIZE)->json('id');
    }

    private function sendPart(string $id, int $offset, string $bytes): TestResponse
    {
        return $this->post('/api/chat/uploads/'.$id, [
            'offset' => $offset,
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $bytes),
        ], ['Accept' => 'application/json']);
    }
}
