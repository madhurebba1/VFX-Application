<?php

namespace Tests\Unit;

use App\Exceptions\IntegrationUnavailableException;
use App\Models\User;
use App\Services\BunnyStreamService;
use App\Services\LiveKitTokenService;
use App\Services\PrivateMediaStore;
use Tests\TestCase;

class IntegrationServiceTest extends TestCase
{
    public function test_livekit_reports_missing_credentials(): void
    {
        $service = new LiveKitTokenService;

        $this->expectException(IntegrationUnavailableException::class);
        $service->issue(new User, 'room-1');
    }

    public function test_bunny_reports_missing_credentials(): void
    {
        $service = new BunnyStreamService;

        $this->expectException(IntegrationUnavailableException::class);
        $service->authorizePlayback(new User, 'video-1');
    }

    public function test_s3_storage_reports_missing_credentials(): void
    {
        $service = new PrivateMediaStore;

        $this->expectException(IntegrationUnavailableException::class);
        $service->assertDiskReady('s3');
    }
}
