export interface LocalAuditCheck {
  key: string;
  label: string;
  passed: boolean;
  weight: number;
  guidance: string;
}

export interface LiveLocalHtmlAudit {
  fetched?: boolean;
  http_status?: number | null;
  has_local_business_schema?: boolean;
  detected_schema_types?: string[];
  schema_missing_fields?: string[];
  has_embedded_google_map?: boolean;
  has_tel_link?: boolean;
  phone_visible_on_page?: boolean;
  city_in_title?: boolean;
  city_in_h1?: boolean;
  address_visible_on_page?: boolean;
  page_title?: string | null;
  h1_text?: string | null;
  error?: string | null;
}

export interface LocalBusinessProfile {
  id: number;
  website_id: number;
  business_name: string;
  schema_type: string;
  primary_category: string | null;
  secondary_categories: string[] | null;
  street_address: string | null;
  city: string | null;
  state_region: string | null;
  postal_code: string | null;
  country: string;
  phone: string | null;
  email: string | null;
  website_url: string | null;
  latitude: number | null;
  longitude: number | null;
  service_areas: string[] | null;
  opening_hours: Array<{ day: string; opens: string; closes: string }> | null;
  services_offered: string[] | null;
  price_range: string | null;
  description: string | null;
  gbp_place_id: string | null;
  gbp_maps_url: string | null;
  gbp_rating: number | null;
  gbp_review_count: number | null;
  gbp_verified: boolean;
  same_as_urls: string[] | null;
  local_health_score: number | null;
  audit_checklist: LocalAuditCheck[] | null;
  live_schema_audit: LiveLocalHtmlAudit | null;
  last_audited_at: string | null;
  last_gbp_sync_at: string | null;
}

export interface LocalCompetitor {
  id: number;
  business_name: string;
  domain: string | null;
  website_url: string | null;
  primary_category: string | null;
  address: string | null;
  city: string | null;
  phone: string | null;
  gbp_maps_url: string | null;
  rating: number | null;
  review_count: number | null;
  local_pack_appearances: number;
  avg_map_position: number | null;
  has_local_schema: boolean | null;
  has_embedded_map: boolean | null;
  has_nap_on_site: boolean | null;
  strengths: string[] | null;
  weaknesses: string[] | null;
  data_source: string;
  last_analyzed_at: string | null;
}

export interface LocalSeoGap {
  id: number;
  gap_key: string;
  gap_category: string;
  severity: 'critical' | 'high' | 'medium' | 'low';
  priority: string;
  title: string;
  your_current_state: string;
  competitor_benchmark: string;
  evidence: Record<string, unknown> | null;
  how_to_solve: string;
  step_by_step_plan: string[] | null;
  expected_impact: string | null;
  effort: 'low' | 'medium' | 'high';
  status: 'open' | 'in_progress' | 'resolved' | 'dismissed';
  saved_recommendation_id: number | null;
  saved_brief_id: number | null;
  detected_at: string | null;
}

export interface LocalCitation {
  id: number;
  directory_name: string;
  directory_url: string | null;
  directory_tier: 'tier1' | 'tier2' | 'industry' | 'local';
  country: string;
  status: 'listed' | 'missing' | 'mismatch' | 'pending';
  listing_url: string | null;
  found_name: string | null;
  found_address: string | null;
  found_phone: string | null;
  nap_match_score: number | null;
  mismatch_fields: string[] | null;
  notes: string | null;
  last_checked_at: string | null;
}

export interface LocalGeogridPoint {
  area: string;
  query: string;
  location: string;
  map_rank: number | null;
  in_local_pack: boolean;
  status: 'top3' | 'mid' | 'low' | 'not_ranked' | 'unavailable';
  top_competitors: Array<{
    position: number;
    title: string;
    rating: number | null;
    reviews: number | null;
    is_target?: boolean;
  }>;
  error?: string | null;
}

export interface LocalGeogridScan {
  id: number;
  keyword: string;
  country: string;
  language: string;
  center_city: string | null;
  grid_points: LocalGeogridPoint[];
  solv_pct: number;
  avg_map_rank: number | null;
  top3_count: number;
  total_points: number;
  data_source: string;
  scanned_at: string;
}

export interface LocalReview {
  id: number;
  source: string;
  reviewer_name: string;
  rating: number;
  review_text: string | null;
  review_date: string | null;
  sentiment: 'positive' | 'neutral' | 'negative';
  topics: string[] | null;
  ai_suggested_reply: string | null;
  reply_status: 'pending' | 'drafted' | 'replied';
  replied_at: string | null;
}

export interface LocalLandingPage {
  id: number;
  service_name: string;
  target_area: string;
  target_keyword: string;
  suggested_slug: string;
  suggested_title: string;
  existing_page_url: string | null;
  coverage_status: 'missing' | 'weak' | 'covered';
  priority: string;
  local_angle_notes: string | null;
  saved_brief_id: number | null;
}

export interface LocalSeoOverviewData {
  profile: LocalBusinessProfile;
  provider_status: {
    places_configured: boolean;
    schema_subtypes: string[];
  };
  metrics: {
    local_health_score: number | null;
    gbp_rating: number | null;
    gbp_review_count: number | null;
    gbp_verified: boolean;
    open_gaps_count: number;
    critical_gaps_count: number;
    gaps_in_action_plan: number;
    local_competitors_count: number;
    nap_consistency_pct: number | null;
    citations_listed: number;
    citations_mismatch: number;
    citations_total: number;
    latest_solv_pct: number | null;
    latest_avg_map_rank: number | null;
    reviews_logged: number;
    reviews_pending_reply: number;
    local_pages_missing: number;
    local_pages_covered: number;
  };
  top_gaps: LocalSeoGap[];
  latest_geogrid: LocalGeogridScan | null;
}

export interface LocalCategoryAdvice {
  recommended_primary_category: string;
  recommended_secondary_categories: string[];
  recommended_service_keyword: string;
  recommended_schema_type: string;
  recommendation_reason: string;
  recommendation_source: string;
  competitor_category_breakdown: Array<{
    business_name: string;
    domain: string | null;
    primary_category: string | null;
    rating: number | null;
    review_count: number | null;
    map_position: number | null;
    has_local_schema: boolean | null;
    gbp_maps_url: string | null;
    data_source: string;
  }>;
  competitor_top_categories: Array<{
    category: string;
    competitors_using: number;
  }>;
}

export const SEVERITY_STYLES: Record<string, string> = {
  critical: 'bg-rose-500/15 text-rose-400 border-rose-500/40',
  high: 'bg-amber-500/15 text-amber-400 border-amber-500/40',
  medium: 'bg-sky-500/15 text-sky-400 border-sky-500/40',
  low: 'bg-zinc-800 text-zinc-400 border-zinc-700',
};
