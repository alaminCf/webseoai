<?php

namespace App\Domain\ContentStudio;

use App\Models\PlatformApiKey;
use App\Models\Website;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Generates bespoke, topic-specific editorial hero artwork for blog banners (1200x630)
 * using Gemini Image Generation when an active Gemini key is configured, and returns
 * topic-matched palettes & fine-grained scene themes as instant fallback.
 */
class BannerArtworkService
{
    public function generateTopicArtwork(
        Website $website,
        string $title,
        string $keyword = '',
        string $category = ''
    ): array {
        $strategist = new ContentStrategist($website);
        $combined = trim("{$title} {$keyword} {$category}");
        $theme = $strategist->detectGraphicTheme($combined);
        $palette = $this->resolveTopicPalette($theme);

        $artworkDataUri = null;
        $source = 'vector_scene';
        $modelUsed = null;

        $apiKey = $this->resolveGeminiApiKey();
        if ($apiKey !== '' && !app()->runningUnitTests()) {
            $prompt = $this->buildArtDirectorPrompt($title, $keyword, $category, $theme, $website->name);
            [$artworkDataUri, $modelUsed] = $this->callGeminiImageApi($apiKey, $prompt);
            if ($artworkDataUri !== null) {
                $source = 'gemini_ai';
            }
        }

        return [
            'artwork_data_uri' => $artworkDataUri,
            'source' => $source,
            'model' => $modelUsed,
            'graphic_theme' => $theme,
            'palette' => $palette,
        ];
    }

    private function resolveGeminiApiKey(): string
    {
        try {
            $row = PlatformApiKey::where('provider', 'gemini')
                ->where('status', PlatformApiKey::STATUS_ACTIVE)
                ->orderBy('priority')
                ->first();
            if ($row && trim((string) $row->getDecryptedKey()) !== '') {
                return trim((string) $row->getDecryptedKey());
            }
        } catch (Throwable) {
            // Fall through to env/config
        }
        return trim((string) config('ai.gemini.api_key', env('GEMINI_API_KEY', '')));
    }

    /**
     * Call Gemini native image generation models (v1beta generateContent with IMAGE modality).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function callGeminiImageApi(string $apiKey, string $prompt): array
    {
        $models = [
            'gemini-2.5-flash-image',
            'gemini-2.0-flash-exp-image-generation',
        ];

        foreach ($models as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $res = Http::timeout(45)->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseModalities' => ['IMAGE', 'TEXT'],
                    ],
                ]);

                if (!$res->successful()) {
                    continue;
                }

                $parts = $res->json('candidates.0.content.parts') ?? [];
                foreach ($parts as $part) {
                    $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                    if (is_array($inline) && !empty($inline['data'])) {
                        $mime = (string) ($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png');
                        if (str_starts_with($mime, 'image/')) {
                            return ["data:{$mime};base64,{$inline['data']}", $model];
                        }
                    }
                }
            } catch (Throwable) {
                continue;
            }
        }

        return [null, null];
    }

    private function buildArtDirectorPrompt(
        string $title,
        string $keyword,
        string $category,
        string $theme,
        string $brandName
    ): string {
        $sceneCue = match ($theme) {
            'elderly_care' => 'A warm, dignified editorial scene of a kind, professionally dressed South Asian home caregiver assisting a smiling elderly parent in a bright, sunlit modern living room with indoor plants and soft teal and emerald accents',
            'baby_nanny' => 'A gentle, heartwarming modern editorial scene of a caring trained nanny tending to a happy toddler in a cozy, sunlit contemporary nursery with soft coral, warm cream, and pastel mint accents',
            'home_nursing' => 'A trustworthy, calm clinical home-care editorial scene showing a qualified registered nurse checking vitals with a modern stethoscope beside a comfortable home recovery bed, crisp teal and soft blue ambient light',
            'medical_transport' => 'A clean modern healthcare mobility editorial scene showing a safe assisted patient transfer and modern medical escort service outside a sleek urban hospital entrance, emerald and sky-blue tones',
            'physiotherapy' => 'An uplifting modern home physiotherapy and rehabilitation editorial scene of a specialist guiding gentle mobility recovery exercises in a sunlit room, vibrant teal and indigo accents',
            'pricing_guide' => 'A crisp modern editorial graphic scene representing transparent service value, clear planning cards, calm emerald and warm gold lighting, architectural minimalist depth',
            'home_service' => 'A clean modern editorial scene of a skilled home maintenance specialist working cleanly in a contemporary sunlit home interior, warm amber and crisp slate tones',
            'real_estate' => 'A refined modern architectural interior and urban skyline editorial scene with warm golden-hour sunlight and sleek glass surfaces',
            'seo_growth' => 'A sleek futuristic editorial 3D abstract scene showing luminous rising growth curves, glass geometric prisms, and search light beams on a deep obsidian emerald-cyan backdrop',
            'ecommerce' => 'A stylish studio product editorial composition with floating modern minimalist packaging, soft rim lighting, and vibrant violet-magenta studio gradients',
            'finance' => 'An executive minimalist editorial composition with sleek glass geometric wealth-planning bars and warm gold-emerald light reflections',
            'tech_ai' => 'A high-craft dark editorial tech illustration of glowing cyan and violet neural light pathways, sleek glass layers, and soft volumetric depth',
            default => "A modern, high-craft magazine editorial visual specifically representing the topic: {$title}",
        };

        return "Create a wide 16:9 horizontal blog hero cover visual for an article titled \"{$title}\" (topic keyword: \"{$keyword}\", category: \"{$category}\", brand context: {$brandName}). "
            . "Visual direction: {$sceneCue}. "
            . "CRITICAL COMPOSITION RULES: "
            . "1. Place the main visual subject cleanly on the RIGHT HALF of the frame, and keep the LEFT HALF darker, calm, and uncluttered (negative space) so a blog headline and logo can be overlaid cleanly on the left. "
            . "2. STRICTLY ZERO TEXT, ZERO LETTERS, ZERO NUMBERS, ZERO WATERMARKS, ZERO LOGOS anywhere inside the generated image. "
            . "3. Ultra-clean, photorealistic editorial photography or premium Stripe/Airbnb-grade modern illustration, rich lighting, crisp focus, high contrast.";
    }

    public function resolveTopicPalette(string $theme): array
    {
        return match ($theme) {
            'elderly_care' => ['primary' => '#0d9488', 'accent' => '#10b981', 'background' => '#061a23'],
            'baby_nanny' => ['primary' => '#f43f5e', 'accent' => '#f59e0b', 'background' => '#1c1018'],
            'home_nursing' => ['primary' => '#0284c7', 'accent' => '#06b6d4', 'background' => '#071829'],
            'medical_transport' => ['primary' => '#10b981', 'accent' => '#0ea5e9', 'background' => '#061922'],
            'physiotherapy' => ['primary' => '#8b5cf6', 'accent' => '#14b8a6', 'background' => '#111026'],
            'healthcare' => ['primary' => '#10b981', 'accent' => '#0ea5e9', 'background' => '#071a20'],
            'pricing_guide' => ['primary' => '#10b981', 'accent' => '#eab308', 'background' => '#0b1915'],
            'home_service' => ['primary' => '#f59e0b', 'accent' => '#3b82f6', 'background' => '#141210'],
            'real_estate' => ['primary' => '#0d9488', 'accent' => '#f59e0b', 'background' => '#0c181d'],
            'seo_growth' => ['primary' => '#10b981', 'accent' => '#06b6d4', 'background' => '#06141a'],
            'ecommerce' => ['primary' => '#a855f7', 'accent' => '#ec4899', 'background' => '#160d24'],
            'finance' => ['primary' => '#eab308', 'accent' => '#10b981', 'background' => '#12150e'],
            'tech_ai' => ['primary' => '#06b6d4', 'accent' => '#6366f1', 'background' => '#080c1f'],
            default => ['primary' => '#10b981', 'accent' => '#3b82f6', 'background' => '#09090b'],
        };
    }
}
