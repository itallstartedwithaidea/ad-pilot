<?php

namespace App\Domain\Ads\Services;

use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\AI\Support\JsonResponseCleaner;
use Throwable;

/**
 * Adapts organic social creative into platform-compliant paid ad assets.
 */
class CreativeAdapterService
{
    public function __construct(
        protected AIManagerInterface $aiManager
    ) {}

    /**
     * @return array{
     *   platform:string,
     *   headlines:list<string>,
     *   descriptions:list<string>,
     *   primary_text:?string,
     *   media:array{type:string,url:?string,aspect_ratio:?string,requirements:list<string>},
     *   validation_notes:list<string>,
     *   ready_for_publish:bool
     * }
     */
    public function adapt(string $adPlatform, string $socialText, ?string $mediaUrl = null): array
    {
        $platform = strtolower(trim($adPlatform));

        return match ($platform) {
            'google', 'google_ads' => $this->adaptForGoogleAds($socialText, $mediaUrl),
            'tiktok', 'tiktok_ads' => $this->adaptForTikTokAds($socialText, $mediaUrl),
            'snapchat', 'snapchat_ads' => $this->adaptForSnapchatAds($socialText, $mediaUrl),
            default => $this->adaptGeneric($platform, $socialText, $mediaUrl),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function adaptForGoogleAds(string $socialText, ?string $mediaUrl = null): array
    {
        $adapted = $this->tryAiAdapt('google_ads', $socialText) ?? [
            'headlines' => [$this->clip($socialText, 30)],
            'descriptions' => [$this->clip($socialText, 90)],
        ];

        $headlines = array_values(array_filter(array_map(
            fn ($h) => $this->clip((string) $h, 30),
            $adapted['headlines'] ?? [$this->clip($socialText, 30)]
        )));
        $descriptions = array_values(array_filter(array_map(
            fn ($d) => $this->clip((string) $d, 90),
            $adapted['descriptions'] ?? [$this->clip($socialText, 90)]
        )));

        $notes = [];
        foreach ($headlines as $i => $h) {
            if (mb_strlen($h) > 30) {
                $notes[] = "Headline #{$i} exceeds 30 chars.";
            }
        }
        foreach ($descriptions as $i => $d) {
            if (mb_strlen($d) > 90) {
                $notes[] = "Description #{$i} exceeds 90 chars.";
            }
        }

        return [
            'platform' => 'google',
            'headlines' => $headlines !== [] ? $headlines : [$this->clip($socialText, 30)],
            'descriptions' => $descriptions !== [] ? $descriptions : [$this->clip($socialText, 90)],
            'primary_text' => null,
            'media' => [
                'type' => 'optional_image',
                'url' => $mediaUrl,
                'aspect_ratio' => '1.91:1',
                'requirements' => ['Optional RSA image; Search ads are text-first.'],
            ],
            'validation_notes' => $notes,
            'ready_for_publish' => $notes === [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adaptForTikTokAds(string $socialText, ?string $mediaUrl = null): array
    {
        $isVideo = $this->looksLikeVideo($mediaUrl);
        $notes = [];

        if (! $mediaUrl) {
            $notes[] = 'TikTok Ads require a vertical 9:16 video creative. Draft created in PAUSED state until video is attached.';
        } elseif (! $isVideo) {
            $notes[] = 'Provided media_url does not look like a video. TikTok requires vertical video (9:16).';
        }

        return [
            'platform' => 'tiktok',
            'headlines' => [$this->clip($socialText, 100)],
            'descriptions' => [],
            'primary_text' => $this->clip($socialText, 100),
            'media' => [
                'type' => 'video_required',
                'url' => $mediaUrl,
                'aspect_ratio' => '9:16',
                'requirements' => [
                    'Vertical video 9:16',
                    'Recommended duration 5–60 seconds',
                    'Resumable upload / Spark Ads asset required for live publish',
                ],
            ],
            'validation_notes' => $notes,
            'ready_for_publish' => $notes === [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adaptForSnapchatAds(string $socialText, ?string $mediaUrl = null): array
    {
        $notes = [];
        if (! $mediaUrl) {
            $notes[] = 'Snapchat Ads prefer vertical full-bleed media (9:16). Attach media before activating.';
        }

        return [
            'platform' => 'snapchat',
            'headlines' => [$this->clip($socialText, 34)],
            'descriptions' => [$this->clip($socialText, 80)],
            'primary_text' => $this->clip($socialText, 80),
            'media' => [
                'type' => 'vertical_media',
                'url' => $mediaUrl,
                'aspect_ratio' => '9:16',
                'requirements' => ['Full-bleed vertical creative recommended.'],
            ],
            'validation_notes' => $notes,
            'ready_for_publish' => $notes === [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adaptGeneric(string $platform, string $socialText, ?string $mediaUrl): array
    {
        return [
            'platform' => $platform,
            'headlines' => [$this->clip($socialText, 40)],
            'descriptions' => [$this->clip($socialText, 120)],
            'primary_text' => $socialText,
            'media' => [
                'type' => 'generic',
                'url' => $mediaUrl,
                'aspect_ratio' => null,
                'requirements' => [],
            ],
            'validation_notes' => [],
            'ready_for_publish' => true,
        ];
    }

    /**
     * @return array{headlines?:list<string>,descriptions?:list<string>}|null
     */
    private function tryAiAdapt(string $platform, string $socialText): ?array
    {
        try {
            $raw = $this->aiManager->generateSocialContent(
                platform: 'linkedin',
                prompt: "Rewrite this organic social post into {$platform} paid creative JSON only. "
                    ."Schema: {\"headlines\":[\"max 30 chars\"],\"descriptions\":[\"max 90 chars\"]}. "
                    .'Produce 3 headlines and 2 descriptions. Source text: '.$socialText,
                tone: 'growth',
            );

            return JsonResponseCleaner::decode($raw);
        } catch (Throwable) {
            return null;
        }
    }

    private function clip(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $max - 1)).'…';
    }

    private function looksLikeVideo(?string $url): bool
    {
        if (! $url) {
            return false;
        }

        return (bool) preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $url)
            || str_contains(strtolower($url), 'video');
    }
}
