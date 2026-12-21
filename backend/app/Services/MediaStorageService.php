<?php

namespace App\Services;

use App\Exceptions\IntegrationUnavailableException;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaStorageService
{
    /** @var array<string, string> */
    private array $imagePrefixes = [
        'profile_image' => 'profiles/freelancers',
        'studio_logo' => 'profiles/studios',
        'cover_image' => 'profiles/studios',
        'portfolio_image' => 'portfolio/images',
        'project_reference' => 'projects/references',
        'service_thumbnail' => 'services/thumbnails',
    ];

    public function storeImage(User $user, UploadedFile $file, string $category, ?MediaAsset $replace = null): MediaAsset
    {
        if (! isset($this->imagePrefixes[$category])) {
            throw ValidationException::withMessages([
                'category' => ['This image category is not supported.'],
            ]);
        }

        $mime = $this->imageMime($file);
        if ($mime === null) {
            throw ValidationException::withMessages([
                'file' => ['Upload a JPEG, PNG, or WebP image.'],
            ]);
        }

        $max = (int) config('marketplace.image_max_kb', 5120) * 1024;
        if ((int) $file->getSize() > $max) {
            throw ValidationException::withMessages([
                'file' => ['The image exceeds the upload limit.'],
            ]);
        }

        $hash = hash_file('sha256', $file->getRealPath());
        $duplicate = MediaAsset::query()
            ->where('owner_user_id', $user->id)
            ->where('content_hash', $hash)
            ->where('category', $category)
            ->when($replace, fn ($query) => $query->where('id', '!=', $replace->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'file' => ['This image has already been uploaded.'],
            ]);
        }

        $disk = $this->imageDisk();
        if (! app()->environment('testing')) {
            $this->assertImageDisk($disk);
        }

        $prefix = $this->prefixFor($user, $category);
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $key = $prefix.'/'.Str::uuid()->toString().'.'.$extension;

        try {
            $stored = Storage::disk($disk)->putFileAs(dirname($key), $file, basename($key));
        } catch (\Throwable) {
            $stored = false;
        }

        if ($stored === false) {
            throw new IntegrationUnavailableException('The image could not be stored.');
        }

        $visibility = $category === 'project_reference' ? 'private' : 'public';
        $attributes = [
            'owner_user_id' => $user->id,
            'organization_id' => $user->organizations()->value('organizations.id'),
            'owner_type' => $user->account_type->value,
            'disk' => $disk,
            'path' => $key,
            'original_filename' => $file->getClientOriginalName(),
            'storage_provider' => $disk === 'wasabi' ? 'wasabi' : 'local',
            'kind' => 'image',
            'source_type' => 'image',
            'category' => $category,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'visibility' => $visibility,
            'upload_status' => 'stored',
            'content_hash' => $hash,
            'review_status' => 'approved',
        ];

        if ($replace) {
            $this->deleteStoredFile($replace);
            $replace->update($attributes);

            return $replace->refresh();
        }

        return MediaAsset::query()->create($attributes);
    }

    public function storeVideo(User $user, UploadedFile $file): array
    {
        $mime = $this->videoMime($file);
        if ($mime === null) {
            throw ValidationException::withMessages([
                'file' => ['Upload an MP4 or MOV video.'],
            ]);
        }

        $max = (int) config('marketplace.video_max_kb', 512000) * 1024;
        if ((int) $file->getSize() > $max) {
            throw ValidationException::withMessages([
                'file' => ['The video exceeds the upload limit.'],
            ]);
        }

        $name = Str::uuid()->toString().($mime === 'video/quicktime' ? '.mov' : '.mp4');
        $path = $file->storeAs('video-submissions', $name, 'local');
        if ($path === false) {
            throw new IntegrationUnavailableException('The video could not be stored.');
        }

        return [
            'disk' => 'local',
            'path' => $path,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'original_filename' => $file->getClientOriginalName(),
            'storage_provider' => 'local',
        ];
    }

    public function deleteStoredFile(MediaAsset $media): void
    {
        if ($media->disk === '' || $media->path === '' || $media->source_type === 'external_youtube') {
            return;
        }

        if (Storage::disk($media->disk)->exists($media->path)) {
            Storage::disk($media->disk)->delete($media->path);
        }
    }

    public function imageDisk(): string
    {
        if (app()->environment('testing')) {
            return 'wasabi';
        }

        return filled(config('filesystems.disks.wasabi.key')) ? 'wasabi' : 'local';
    }

    private function prefixFor(User $user, string $category): string
    {
        if ($category === 'profile_image' && $user->account_type->value === 'independent_team') {
            return 'profiles/teams';
        }

        if ($category === 'profile_image' && $user->account_type->value === 'vfx_studio') {
            return 'profiles/studios';
        }

        return $this->imagePrefixes[$category];
    }

    private function imageMime(UploadedFile $file): ?string
    {
        $header = $this->header($file, 16);
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($header, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }
        if (str_starts_with($header, 'RIFF') && str_contains($header, 'WEBP')) {
            return 'image/webp';
        }

        return null;
    }

    private function videoMime(UploadedFile $file): ?string
    {
        $header = $this->header($file, 12);
        if (strlen($header) >= 8 && substr($header, 4, 4) === 'ftyp') {
            $brand = substr($header, 8, 4);

            return str_starts_with($brand, 'qt') ? 'video/quicktime' : 'video/mp4';
        }

        return null;
    }

    private function header(UploadedFile $file, int $length): string
    {
        $path = $file->getRealPath();
        if (! is_string($path) || ! is_readable($path)) {
            return '';
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }
        $header = (string) fread($handle, $length);
        fclose($handle);

        return $header;
    }

    private function assertImageDisk(string $disk): void
    {
        if ($disk !== 'wasabi') {
            return;
        }

        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $key) {
            if (blank(config('filesystems.disks.wasabi.'.$key))) {
                throw new IntegrationUnavailableException('Wasabi image storage is not configured.');
            }
        }
    }
}
