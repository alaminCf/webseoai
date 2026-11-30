import { TechCwvAudit } from '../tech-onpage/types';

export interface SpeedOptimizationTask {
  id: number;
  speed_test_run_id: number;
  issue_key: string;
  category: string;
  device: 'both' | 'mobile' | 'desktop';
  severity: 'critical' | 'high' | 'medium' | 'low';
  priority: 'P1' | 'P2' | 'P3';
  title: string;
  summary: string;
  savings_ms: number;
  savings_kb: number;
  affected_resources: Array<Record<string, unknown>> | null;
  fix_steps: string[] | null;
  fix_code_snippet: string | null;
  fix_code_language: string | null;
  status: 'open' | 'applied' | 'verified' | 'dismissed';
  saved_recommendation_id: number | null;
}

export interface SpeedOffendingAssets {
  lcp_element?: {
    selector?: string;
    snippet?: string;
    label?: string;
    image_url?: string | null;
  } | null;
  cls_elements?: Array<{ selector: string; snippet: string; score: number }>;
  render_blocking?: Array<{ url: string; kb: number; wasted_ms: number }>;
  heavy_images?: Array<{ url: string; total_kb: number; wasted_kb: number; wasted_ms: number; issue: string }>;
  unused_js?: Array<{ url: string; total_kb: number; wasted_kb: number }>;
  unused_css?: Array<{ url: string; total_kb: number; wasted_kb: number }>;
  third_parties?: Array<{ entity: string; transfer_kb: number; blocking_ms: number; main_thread_ms: number }>;
}

export interface SpeedOptimizationKit {
  detected_platform: string;
  head_preload_snippet: string;
  wordpress_mu_plugin: string;
  apache_htaccess: string;
  nginx_config: string;
  nextjs_config: string;
  shopify_liquid: string;
  cloudflare_checklist: string[];
}

export interface SpeedTestRun {
  id: number;
  url: string;
  domain: string;
  platform_detected: string;
  mobile_score: number | null;
  desktop_score: number | null;
  overall_speed_grade: string;
  cwv_mobile_status: string;
  cwv_desktop_status: string;
  resource_breakdown: Record<string, { label: string; requests: number; kb: number }> | null;
  offending_assets: SpeedOffendingAssets | null;
  optimization_kit: SpeedOptimizationKit | null;
  issues_count: number;
  potential_savings_ms: number;
  potential_savings_kb: number;
  tested_at: string;
  mobile_audit?: TechCwvAudit | null;
  desktop_audit?: TechCwvAudit | null;
  tasks?: SpeedOptimizationTask[];
}

export interface SpeedOverviewData {
  psi_configured: boolean;
  total_runs: number;
  resolved_tasks_count: number;
  progress_delta: {
    runs_compared: number;
    baseline_date: string | null;
    latest_date: string | null;
    mobile_score_delta: number | null;
    desktop_score_delta: number | null;
    mobile_lcp_delta_ms: number | null;
  } | null;
  latest_run: SpeedTestRun | null;
}
