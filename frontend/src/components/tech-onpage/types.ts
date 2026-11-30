export interface CwvOpportunity {
  id: string;
  title: string;
  score?: number;
  severity: 'critical' | 'high' | 'medium' | 'low';
  savings_ms: number;
  savings_bytes: number;
  savings_display: string | null;
  description: string;
  fix_steps: string[];
}

export interface TechCwvAudit {
  id: number;
  url: string;
  strategy: 'mobile' | 'desktop';
  data_source: string;
  performance_score: number | null;
  seo_score: number | null;
  accessibility_score: number | null;
  best_practices_score: number | null;
  lcp_ms: number | null;
  inp_ms: number | null;
  cls_score: number | null;
  fcp_ms: number | null;
  ttfb_ms: number | null;
  speed_index_ms: number | null;
  tbt_ms: number | null;
  cwv_status: 'good' | 'needs_improvement' | 'poor' | 'unavailable';
  crux_field_data: {
    overall_category?: string | null;
    lcp_ms?: number | null;
    lcp_category?: string | null;
    inp_ms?: number | null;
    inp_category?: string | null;
    cls_score?: number | null;
    cls_category?: string | null;
    fcp_ms?: number | null;
    ttfb_ms?: number | null;
  } | null;
  opportunities: CwvOpportunity[] | null;
  diagnostics: Record<string, unknown> | null;
  saved_recommendation_id: number | null;
  audited_at: string;
}

export interface OnpageCheckItem {
  key: string;
  label: string;
  passed: boolean;
  weight: number;
  guidance: string;
}

export interface OnpageSeoAudit {
  id: number;
  url: string;
  target_keyword: string;
  country: string;
  language: string;
  onpage_score: number;
  grade: string;
  current_title: string | null;
  current_meta_description: string | null;
  current_h1: string | null;
  word_count: number;
  keyword_count: number;
  keyword_density_pct: number;
  readability_score: number | null;
  internal_links_count: number;
  external_links_count: number;
  images_count: number;
  images_missing_alt: number;
  serp_benchmark: {
    serp_available?: boolean;
    competitors_analyzed?: number;
    avg_word_count?: number | null;
    avg_h2_count?: number | null;
    common_schema_types?: string[];
    competitors?: Array<{
      position: number;
      title: string;
      url: string;
      domain: string;
      word_count: number | null;
      h2_count: number | null;
      schema_types: string[];
    }>;
  } | null;
  checklist: OnpageCheckItem[] | null;
  missing_semantic_terms: Array<{
    term: string;
    used_by_rivals: number;
    total_rivals: number;
  }> | null;
  recommended_rewrites: {
    recommended_title?: string;
    recommended_meta_description?: string;
    recommended_h1?: string;
    suggested_h2s?: string[];
    step_by_step_plan?: string[];
  } | null;
  data_source: string;
  saved_recommendation_id: number | null;
  saved_brief_id: number | null;
  analyzed_at: string;
}

export interface InternalLinkSuggestion {
  id: number;
  source_url: string;
  source_title: string | null;
  target_url: string;
  target_title: string | null;
  target_in_degree: number;
  suggested_anchor: string;
  relevance_score: number;
  priority: 'P1' | 'P2' | 'P3';
  reason: string;
  insertion_guidance: string | null;
  status: 'open' | 'applied' | 'dismissed';
  saved_recommendation_id: number | null;
}

export interface SchemaMarkupTemplate {
  id: number;
  target_url: string | null;
  schema_type: string;
  name: string;
  form_payload: Record<string, unknown>;
  json_ld: string;
  validation_result: Record<string, unknown> | null;
  updated_at: string;
}

export interface TechOnPageOverviewData {
  metrics: {
    mobile_performance_score: number | null;
    mobile_cwv_status: string;
    mobile_lcp_ms: number | null;
    mobile_cls_score: number | null;
    desktop_performance_score: number | null;
    desktop_cwv_status: string;
    onpage_audits_count: number;
    avg_onpage_score: number | null;
    open_internal_links: number;
    p1_orphan_links: number;
    saved_schemas_count: number;
    crawled_pages_available: number;
  };
  latest_mobile_cwv: TechCwvAudit | null;
  latest_desktop_cwv: TechCwvAudit | null;
  recent_onpage_audits: OnpageSeoAudit[];
  supported_schema_types: string[];
}
