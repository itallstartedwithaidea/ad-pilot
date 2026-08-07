<?php

namespace Tests\Feature\Domain;

use App\Domain\Ads\Services\CreativeAdapterService;
use App\Domain\AI\Contracts\AIManagerInterface;
use Mockery;
use Tests\TestCase;

class CreativeAdapterTest extends TestCase
{
    public function test_google_ads_clips_headlines_and_descriptions_with_mb_substr(): void
    {
        $ai = Mockery::mock(AIManagerInterface::class);
        $ai->shouldReceive('generateSocialContent')->andThrow(new \RuntimeException('skip ai'));

        $adapter = new CreativeAdapterService($ai);
        $result = $adapter->adaptForGoogleAds(str_repeat('漢', 80));

        $this->assertLessThanOrEqual(30, mb_strlen($result['headlines'][0]));
        $this->assertLessThanOrEqual(90, mb_strlen($result['descriptions'][0]));
        $this->assertTrue($result['ready_for_publish']);
    }

    public function test_tiktok_requires_video_media_before_ready_for_publish(): void
    {
        $ai = Mockery::mock(AIManagerInterface::class);
        $adapter = new CreativeAdapterService($ai);

        $withoutMedia = $adapter->adaptForTikTokAds('Great hook');
        $this->assertFalse($withoutMedia['ready_for_publish']);
        $this->assertNotEmpty($withoutMedia['validation_notes']);

        $withVideo = $adapter->adaptForTikTokAds('Great hook', 'https://cdn.example.com/clip.mp4');
        $this->assertTrue($withVideo['ready_for_publish']);
        $this->assertSame('9:16', $withVideo['media']['aspect_ratio']);
    }

    public function test_snapchat_ready_for_publish_false_when_media_missing(): void
    {
        $ai = Mockery::mock(AIManagerInterface::class);
        $adapter = new CreativeAdapterService($ai);

        $result = $adapter->adaptForSnapchatAds('Snap copy');
        $this->assertFalse($result['ready_for_publish']);
        $this->assertNotEmpty($result['validation_notes']);
    }
}
