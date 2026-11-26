<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\BaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\AI\app\Models\MediaAsset;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaAssetService extends BaseService
{
    public const PRIVATE_DISK = 'local';

    public const ALLOWED_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const PRIVATE_DIRECTORY = 'ai-jobs/';

    public const PUBLIC_DIRECTORY = 'product/';

    public const THUMBNAIL_DIRECTORY = 'product/thumbnail/';

    public function __construct(MediaAsset $mediaAsset)
    {
        parent::__construct($mediaAsset);
    }

    public function findForSeller(int $assetId, int $sellerId): ?Model
    {
        return $this->query()->where('id', $assetId)->where('seller_id', $sellerId)->first();
    }

    public function find(mixed $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function storeUpload(int $sellerId, UploadedFile $file, string $kind, ?int $jobId = null): ?Model
    {
        $contents = $file->get();

        return $this->storeBinary($sellerId, $contents, $kind, $jobId);
    }

    public function storeBinary(int $sellerId, string $contents, string $kind, ?int $jobId = null): ?Model
    {
        $mime = $this->detectMime($contents);

        if ($mime === null) {
            return null;
        }

        $path = self::PRIVATE_DIRECTORY.$sellerId.'/'.Str::uuid().'.'.self::ALLOWED_MIMES[$mime];
        Storage::disk(self::PRIVATE_DISK)->put($path, $contents);

        return $this->query()->create([
            'seller_id' => $sellerId,
            'job_id' => $jobId,
            'kind' => $kind,
            'disk' => self::PRIVATE_DISK,
            'path' => $path,
            'mime' => $mime,
            'size_bytes' => strlen($contents),
            'checksum' => hash('sha256', $contents),
        ]);
    }

    public function attachToJob(int $assetId, int $jobId): int
    {
        return $this->query()->where('id', $assetId)->update(['job_id' => $jobId]);
    }

    public function read(MediaAsset $asset): ?string
    {
        $disk = Storage::disk($asset->disk);

        return $disk->exists($asset->path) ? $disk->get($asset->path) : null;
    }

    public function stream(MediaAsset $asset): ?StreamedResponse
    {
        $disk = Storage::disk($asset->disk);

        if (! $disk->exists($asset->path)) {
            return null;
        }

        return $disk->response($asset->path, basename($asset->path), [
            'Content-Type' => $asset->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function publish(MediaAsset $asset, string $directory = self::PUBLIC_DIRECTORY): ?Model
    {
        $contents = $this->read($asset);

        if ($contents === null) {
            return null;
        }

        $name = now()->toDateString().'-'.Str::uuid().'.'.self::ALLOWED_MIMES[$asset->mime];
        Storage::disk($this->storageDisk())->put($directory.$name, $contents);

        return $this->query()->create([
            'seller_id' => $asset->seller_id,
            'job_id' => $asset->job_id,
            'kind' => MediaAsset::KIND_PUBLISHED,
            'disk' => $this->storageDisk(),
            'path' => $directory.$name,
            'mime' => $asset->mime,
            'size_bytes' => $asset->size_bytes,
            'checksum' => $asset->checksum,
        ]);
    }

    public function publicName(MediaAsset $published): string
    {
        return basename($published->path);
    }

    private function detectMime(string $contents): ?string
    {
        $info = @getimagesizefromstring($contents);
        $mime = $info['mime'] ?? null;

        return isset(self::ALLOWED_MIMES[$mime]) ? $mime : null;
    }
}
