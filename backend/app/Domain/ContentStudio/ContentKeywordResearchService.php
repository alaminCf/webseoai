<?php

namespace App\Domain\ContentStudio;

use App\Models\CompetitorContentGap;
use App\Models\CompetitorKeyword;
use App\Models\ContentArticle;
use App\Models\ContentBrief;
use App\Models\KiKeyword;
use App\Models\SearchPerformanceRecord;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates real researched SEO keywords from Competitor Analysis, Keyword Intelligence,
 * and GSC Content Refresh Signals — and converts them into ready-to-write Blog Post Topics
 * and 1-Click Full Natural Blog Posts (Brief + Natural Article + Branded Banner + JSON-LD).
 */
class ContentKeywordResearchService
{
    /**
     * Gather real researched keyword opportunities for blog writing across all platform modules.
     */
    public function getBlogKeywordOpportunities(Website $website, int $limit = 40): array
    {
        $existingBriefKeywords = ContentBrief::where('website_id', $website->id)
            ->pluck('target_keyword')
            ->map(fn ($k) => strtolower(trim((string) $k)))
            ->filter()
            ->flip()
            ->all();

        $opportunities = [];
        $seen = [];

        // 1. Competitor Content Gaps (highest editorial relevance)
        $contentGaps = CompetitorContentGap::where('website_id', $website->id)
            ->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        foreach ($contentGaps as $gap) {
            $kw = trim((string) ($gap->primary_keyword ?: $gap->topic));
            $norm = strtolower($kw);
            if ($kw === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $opportunities[] = [
                'id' => "comp_content_{$gap->id}",
                'keyword' => $kw,
                'suggested_blog_title' => $gap->suggested_title ?: $this->buildNaturalBlogHeadline($kw, $gap->search_intent ?: 'informational', $website),
                'source' => 'competitor_content_gap',
                'source_label' => 'Competitor Content Gap',
                'search_intent' => $gap->search_intent ?: 'informational',
                'search_volume' => null,
                'keyword_difficulty' => null,
                'opportunity_score' => $gap->priority === 'high' ? 92 : ($gap->priority === 'medium' ? 76 : 60),
                'competitor_context' => !empty($gap->competitor_reference_urls)
                    ? count($gap->competitor_reference_urls) . ' competitor page(s) cover this topic'
                    : ($gap->rationale ?: 'Competitor topic gap identified'),
                'recommended_word_count' => 1500,
                'already_in_studio' => isset($existingBriefKeywords[$norm]),
                'metadata' => [
                    'gap_id' => $gap->id,
                    'secondary_keywords' => $gap->secondary_keywords ?? [],
                    'competitor_urls' => $gap->competitor_reference_urls ?? [],
                ],
            ];
        }

        // 2. Competitor Keyword Gaps (missing / weak / untapped keywords where rivals rank!)
        $compKeywords = CompetitorKeyword::where('website_id', $website->id)
            ->whereIn('gap_type', [
                CompetitorKeyword::GAP_MISSING,
                CompetitorKeyword::GAP_WEAK,
                CompetitorKeyword::GAP_UNTAPPED,
            ])
            ->orderByDesc('opportunity_score')
            ->orderByDesc('search_volume')
            ->limit(20)
            ->get();

        foreach ($compKeywords as $ck) {
            $kw = trim((string) $ck->keyword);
            $norm = strtolower($kw);
            if ($kw === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $rivals = is_array($ck->competitor_positions) ? array_keys($ck->competitor_positions) : [];
            $intent = $ck->search_intent ?: 'informational';

            $opportunities[] = [
                'id' => "comp_kw_{$ck->id}",
                'keyword' => $kw,
                'suggested_blog_title' => $this->buildNaturalBlogHeadline($kw, $intent, $website),
                'source' => 'competitor_keyword',
                'source_label' => 'Competitor Keyword (' . strtoupper((string) $ck->gap_type) . ')',
                'search_intent' => $intent,
                'search_volume' => $ck->search_volume,
                'keyword_difficulty' => $ck->keyword_difficulty,
                'opportunity_score' => round((float) ($ck->opportunity_score ?? 70), 1),
                'competitor_context' => !empty($rivals)
                    ? 'Ranked by ' . implode(', ', array_slice($rivals, 0, 3))
                    : 'Competitor keyword gap (' . $ck->gap_type . ')',
                'recommended_word_count' => ($ck->keyword_difficulty ?? 30) >= 50 ? 1800 : 1400,
                'already_in_studio' => isset($existingBriefKeywords[$norm]),
                'metadata' => [
                    'competitor_keyword_id' => $ck->id,
                    'gap_type' => $ck->gap_type,
                    'competitor_positions' => $ck->competitor_positions,
                    'search_volume' => $ck->search_volume,
                    'keyword_difficulty' => $ck->keyword_difficulty,
                ],
            ];
        }

        // 3. Keyword Intelligence Research Pool
        $kiKeywords = KiKeyword::where('website_id', $website->id)
            ->orderByDesc('opportunity_score')
            ->orderByDesc('search_volume')
            ->limit(20)
            ->get();

        foreach ($kiKeywords as $ki) {
            $kw = trim((string) $ki->keyword);
            $norm = strtolower($kw);
            if ($kw === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $intent = $ki->search_intent ?: 'informational';

            $opportunities[] = [
                'id' => "ki_kw_{$ki->id}",
                'keyword' => $kw,
                'suggested_blog_title' => $this->buildNaturalBlogHeadline($kw, $intent, $website),
                'source' => 'keyword_intelligence',
                'source_label' => 'Keyword Intelligence',
                'search_intent' => $intent,
                'search_volume' => $ki->search_volume,
                'keyword_difficulty' => $ki->keyword_difficulty !== null ? (int) round((float) $ki->keyword_difficulty) : null,
                'opportunity_score' => round((float) ($ki->opportunity_score ?? 65), 1),
                'competitor_context' => $ki->opportunity_reason ?: ($ki->current_position ? "Currently pos #{$ki->current_position}" : 'Researched SEO keyword opportunity'),
                'recommended_word_count' => $ki->is_long_tail ? 1300 : 1600,
                'already_in_studio' => isset($existingBriefKeywords[$norm]),
                'metadata' => [
                    'ki_keyword_id' => $ki->id,
                    'search_volume' => $ki->search_volume,
                    'keyword_difficulty' => $ki->keyword_difficulty,
                    'current_position' => $ki->current_position,
                ],
            ];
        }

        // 4. GSC Striking-Distance / Content Refresh Opportunities (position 5-22 with real impressions)
        $gscRows = SearchPerformanceRecord::where('website_id', $website->id)
            ->whereNotNull('query')
            ->where('query', '!=', '')
            ->select(
                'query',
                DB::raw('SUM(impressions) as total_impressions'),
                DB::raw('SUM(clicks) as total_clicks'),
                DB::raw('AVG(position) as avg_position')
            )
            ->groupBy('query')
            ->havingRaw('SUM(impressions) >= 10')
            ->orderByDesc('total_impressions')
            ->limit(12)
            ->get();

        foreach ($gscRows as $row) {
            $kw = trim((string) $row->query);
            $norm = strtolower($kw);
            $pos = round((float) $row->avg_position, 1);
            if ($kw === '' || isset($seen[$norm]) || $pos <= 3.0) {
                continue;
            }
            $seen[$norm] = true;
            $impr = (int) $row->total_impressions;
            $clicks = (int) $row->total_clicks;
            $ctr = $impr > 0 ? round(($clicks / $impr) * 100, 1) : 0.0;

            $opportunities[] = [
                'id' => 'gsc_' . substr(md5($norm), 0, 10),
                'keyword' => $kw,
                'suggested_blog_title' => $this->buildNaturalBlogHeadline($kw, 'informational', $website),
                'source' => 'gsc_refresh',
                'source_label' => 'GSC Striking Distance / Refresh',
                'search_intent' => 'informational',
                'search_volume' => null,
                'keyword_difficulty' => null,
                'opportunity_score' => min(95, round(55 + min(30, $impr / 20) + ($pos <= 15 ? 10 : 0), 1)),
                'competitor_context' => "{$impr} GSC impressions • Pos #{$pos} • {$ctr}% CTR",
                'recommended_word_count' => 1500,
                'already_in_studio' => isset($existingBriefKeywords[$norm]),
                'metadata' => [
                    'gsc_impressions' => $impr,
                    'gsc_clicks' => $clicks,
                    'gsc_position' => $pos,
                ],
            ];
        }

        usort($opportunities, fn ($a, $b) => ($b['opportunity_score'] <=> $a['opportunity_score']));
        $sliced = array_slice($opportunities, 0, $limit);

        return [
            'total_opportunities' => count($sliced),
            'counts_by_source' => [
                'competitor_content_gap' => count(array_filter($sliced, fn ($o) => $o['source'] === 'competitor_content_gap')),
                'competitor_keyword' => count(array_filter($sliced, fn ($o) => $o['source'] === 'competitor_keyword')),
                'keyword_intelligence' => count(array_filter($sliced, fn ($o) => $o['source'] === 'keyword_intelligence')),
                'gsc_refresh' => count(array_filter($sliced, fn ($o) => $o['source'] === 'gsc_refresh')),
            ],
            'items' => $sliced,
        ];
    }

    /**
     * 1-Click End-to-End Natural SEO Blog Post Generator from a Researched Keyword:
     * Generates SERP-grounded Brief → Natural Human Blog Draft → Branded Banner Config → JSON-LD Schema.
     */
    public function generateFullBlogFromKeyword(
        Website $website,
        string $keyword,
        ?string $searchIntent = null,
        int $targetWordCount = 1400,
        ?int $userId = null,
        string $sourceType = 'competitor_keyword',
        ?array $sourceMetadata = null,
        array $options = []
    ): array {
        $strategist = new ContentStrategist($website);

        $brief = $strategist->generateBrief(
            $keyword,
            $searchIntent,
            $targetWordCount,
            $userId,
            $sourceType,
            $sourceMetadata,
            !($options['skip_live_serp'] ?? false)
        );

        $article = $strategist->draftArticle($brief, $userId, $options);

        // Link back to CompetitorContentGap or KiKeyword if provided
        if (!empty($sourceMetadata['gap_id'])) {
            CompetitorContentGap::where('website_id', $website->id)
                ->where('id', (int) $sourceMetadata['gap_id'])
                ->update(['content_brief_id' => $brief->id, 'status' => 'brief_created']);
        }
        if (!empty($sourceMetadata['ki_keyword_id'])) {
            KiKeyword::where('website_id', $website->id)
                ->where('id', (int) $sourceMetadata['ki_keyword_id'])
                ->update(['saved_brief_id' => $brief->id]);
        }

        return [
            'brief' => $brief->fresh(),
            'article' => $article->load('brief', 'revisions.editor:id,name', 'author:id,name'),
        ];
    }

    private function buildNaturalBlogHeadline(string $keyword, string $intent, Website $website): string
    {
        $clean = ucwords(trim($keyword));
        $year = date('Y');
        $lower = strtolower($keyword);

        if (str_starts_with($lower, 'how to ') || str_starts_with($lower, 'what is ') || str_starts_with($lower, 'why ')) {
            return "{$clean}: A Practical Step-by-Step Guide";
        }
        if (str_contains($lower, 'cost') || str_contains($lower, 'price')) {
            return "{$clean} in {$year}: What to Expect & How to Budget Smartly";
        }
        if (str_contains($lower, 'best ') || $intent === 'commercial') {
            return "How to Choose the Right {$clean} (Honest Buyer's Checklist)";
        }
        if ($intent === 'transactional') {
            return "{$clean}: Everything You Should Know Before Booking";
        }
        return "{$clean}: Complete Practical Guide & Expert Tips ({$year})";
    }
}
