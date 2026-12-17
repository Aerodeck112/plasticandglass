<?php

namespace App\Services\Ai\PublicChat;

use App\Enums\AttachmentCategory;
use App\Enums\UploadedVia;
use App\Models\AiConversation;
use App\Models\Attachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Re-encodes a visitor photo with GD (drops EXIF/GPS and anything that is not pixel data), scales it down and
 * stores it on the private disk as an Attachment of the conversation.
 */
class PhotoStore
{
    public const MAX_SIDE = 1568;

    public const MAX_PIXELS = 40_000_000;

    public const JPEG_QUALITY = 82;

    /**
     * @return array{0: Attachment, 1: string} attachment + JPEG bytes (for the vision call)
     */
    public function store(AiConversation $conversation, UploadedFile $file): array
    {
        $info = @getimagesize($file->getRealPath());

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('invalid_image');
        }

        [$width, $height] = $info;

        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new RuntimeException('invalid_dimensions');
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            throw new RuntimeException('invalid_image');
        }

        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        // White background: transparent PNG/WebP areas must not turn black in the JPEG.
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($canvas, null, self::JPEG_QUALITY);
        $bytes = (string) ob_get_clean();

        if ($bytes === '') {
            throw new RuntimeException('encode_failed');
        }

        $path = 'ai-chat/'.$conversation->uuid.'/'.Str::uuid()->toString().'.jpg';
        Storage::disk('private')->put($path, $bytes);

        $attachment = Attachment::query()->create([
            'attachable_type' => $conversation->getMorphClass(),
            'attachable_id' => $conversation->getKey(),
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'fotografie-chat-'.now()->format('Ymd-His').'.jpg',
            'mime' => 'image/jpeg',
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'category' => AttachmentCategory::PhotoDamage->value,
            'uploaded_via' => UploadedVia::Form,
        ]);

        return [$attachment, $bytes];
    }

    public function count(AiConversation $conversation): int
    {
        return Attachment::query()
            ->where('attachable_type', $conversation->getMorphClass())
            ->where('attachable_id', $conversation->getKey())
            ->count();
    }
}
