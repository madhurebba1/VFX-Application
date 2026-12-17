<?php

namespace App\Services;

use App\Exceptions\IntegrationUnavailableException;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateMediaStore
{
    /** @var list<string> */
    private array $extensions = [
        'zip', 'pdf', 'png', 'jpg', 'jpeg', 'txt', 'mp4', 'mov', 'exr', 'fbx', 'obj', 'abc',
    ];

    public function put(UploadedFile $file, string $directory): StoredObject
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $this->extensions, true)) {
            throw ValidationException::withMessages([
                'file' => ['This file type is not allowed.'],
            ]);
        }

        $max = (int) config('marketplace.upload_max_kb', 51200) * 1024;
        if ($file->getSize() !== false && $file->getSize() > $max) {
            throw ValidationException::withMessages([
                'file' => ['The file exceeds the upload limit.'],
            ]);
        }

        $disk = (string) config('marketplace.media_disk', 'local');
        $this->assertDiskReady($disk);

        $name = Str::uuid()->toString().'.'.$extension;
        $path = $file->storeAs(trim($directory, '/'), $name, $disk);

        if ($path === false) {
            throw new IntegrationUnavailableException('The file could not be stored.');
        }

        return new StoredObject(
            disk: $disk,
            path: $path,
            originalName: $file->getClientOriginalName(),
            mime: $file->getClientMimeType(),
            size: (int) $file->getSize(),
        );
    }

    public function temporaryUrl(string $disk, string $path, DateTimeInterface $expires): ?string
    {
        if ($disk !== 's3') {
            return null;
        }

        $this->assertDiskReady('s3');

        return Storage::disk('s3')->temporaryUrl($path, $expires);
    }

    public function download(string $disk, string $path, string $name): StreamedResponse
    {
        $this->assertDiskReady($disk);

        return Storage::disk($disk)->download($path, $name);
    }

    public function assertDiskReady(string $disk): void
    {
        if ($disk !== 's3') {
            return;
        }

        $required = ['key', 'secret', 'region', 'bucket'];
        foreach ($required as $key) {
            if (blank(config('filesystems.disks.s3.'.$key))) {
                throw new IntegrationUnavailableException(
                    'S3 or Wasabi storage is not configured. Set AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION, and AWS_BUCKET. For Wasabi, also set AWS_ENDPOINT.'
                );
            }
        }
    }
}
