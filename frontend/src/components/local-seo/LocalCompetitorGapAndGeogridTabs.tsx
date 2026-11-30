'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Target,
  CheckSquare,
  FileText,
  RefreshCw,
  Star,
  MapPin,
  Sparkles,
  CheckCircle2,
  XCircle,
  Grid3X3,
  Zap,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { COUNTRIES } from '../keywords/types';
import {
  LocalBusinessProfile,
  LocalCompetitor,
  LocalGeogridScan,
  LocalSeoGap,
  SEVERITY_STYLES,
} from './types';

/* ============================================================================
 * SECTION 3: COMPETITOR LOCAL SEO GAP ANALYSIS & AUTO-FIX ACTION PLAN
 * ============================================================================ */
export function LocalCompetitorGapsTab({
  website,
  profile,
  onRefreshOverview,
  onNavigateToActionPlan,
  onNavigateToContent,
}: {
  website: Website;
  profile: LocalBusinessProfile | null;
  onRefreshOverview: () => void;
  onNavigateToActionPlan?: () => void;
  onNavigateToContent?: () => void;
}) {
  const toast = useToast();
  const [keyword, setKeyword] = useState(profile?.primary_category || profile?.services_offered?.[0] || '');
  const [city, setCity] = useState(profile?.city || '');
  const [country, setCountry] = useState(profile?.country || website.target_country || 'US');
  const [autoPush, setAutoPush] = useState(true);

  const [competitors, setCompetitors] = useState<LocalCompetitor[]>([]);
  const [gaps, setGaps] = useState<LocalSeoGap[]>([]);
  const [loading, setLoading] = useState(true);
  const [analyzing, setAnalyzing] = useState(false);
  const [pushingAll, setPushingAll] = useState(false);
  const [severityFilter, setSeverityFilter] = useState<string>('');

  const loadData = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{ competitors: LocalCompetitor[]; gaps: LocalSeoGap[] }>(
        `/websites/${website.id}/local-seo/competitor-gaps`
      );
      if (res.success && res.data) {
        setCompetitors(res.data.competitors);
        setGaps(res.data.gaps);
      }
    } finally {
      setLoading(false);
    }
  }, [website.id]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  useEffect(() => {
    if (profile) {
      if (!keyword) setKeyword(profile.primary_category || profile.services_offered?.[0] || website.name);
      if (!city && profile.city) setCity(profile.city);
      if (profile.country) setCountry(profile.country);
    }
  }, [profile, keyword, city, website.name]);

  const handleAnalyze = async (e: React.FormEvent) => {
    e.preventDefault();
    setAnalyzing(true);
    try {
      const res = await api.post<{
        competitors_analyzed: number;
        gaps_found: number;
        pushed_to_action_plan: number;
        places_error?: string | null;
      }>(`/websites/${website.id}/local-seo/competitor-gaps/analyze`, {
        keyword: keyword.trim() || undefined,
        city: city.trim() || undefined,
        country,
        auto_push_action_plan: autoPush,
      });

      if (res.success && res.data) {
        toast.success(
          `Benchmarked ${res.data.competitors_analyzed} local competitor(s), found ${res.data.gaps_found} gap(s)` +
            (res.data.pushed_to_action_plan > 0
              ? ` & auto-added ${res.data.pushed_to_action_plan} fix plan(s) to SEO Action Plan!`
              : '!')
        );
        if (res.data.places_error) {
          toast.info(`Google Places note: ${res.data.places_error}`);
        }
        loadData();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Competitor Local SEO analysis failed.');
      }
    } finally {
      setAnalyzing(false);
    }
  };

  const handlePushSingle = async (gap: LocalSeoGap) => {
    const res = await api.post(`/websites/${website.id}/local-seo/gaps/${gap.id}/push-action-plan`);
    if (res.success) {
      toast.success(`Added "${gap.title}" with full step-by-step fix plan to SEO Action Plan.`);
      loadData();
      onRefreshOverview();
      onNavigateToActionPlan?.();
    } else {
      toast.error(res.error?.message || 'Could not add to SEO Action Plan.');
    }
  };

  const handlePushAll = async () => {
    setPushingAll(true);
    try {
      const res = await api.post<{ pushed_count: number }>(
        `/websites/${website.id}/local-seo/gaps/push-all-action-plan`,
        {}
      );
      if (res.success && res.data) {
        toast.success(`Pushed ${res.data.pushed_count} Local SEO gap fix plan(s) into SEO Action Plan!`);
        loadData();
        onRefreshOverview();
        if (res.data.pushed_count > 0) {
          onNavigateToActionPlan?.();
        }
      }
    } finally {
      setPushingAll(false);
    }
  };

  const handleSendStudio = async (gap: LocalSeoGap) => {
    const res = await api.post(`/websites/${website.id}/local-seo/gaps/${gap.id}/send-content-studio`);
    if (res.success) {
      toast.success('Created draft Content Brief in Content Studio!');
      loadData();
      onNavigateToContent?.();
    }
  };

  const handleStatusChange = async (gapId: number, status: string) => {
    const res = await api.patch(`/websites/${website.id}/local-seo/gaps/${gapId}`, { status });
    if (res.success) {
      toast.info(`Gap marked as ${status}.`);
      loadData();
      onRefreshOverview();
    }
  };

  const visibleGaps = severityFilter ? gaps.filter((g) => g.severity === severityFilter) : gaps;
  const unpushedOpenCount = gaps.filter((g) => g.status === 'open' && !g.saved_recommendation_id).length;

  return (
    <div className="space-y-6">
      {/* Competitor Local SEO Analysis Launcher */}
      <form onSubmit={handleAnalyze} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-base font-bold text-zinc-100 flex items-center gap-2">
              <Target className="w-4 h-4 text-emerald-400" />
              Competitor Local SEO Gap Analysis &amp; Ready-Made Action Plan
            </h3>
            <p className="text-xs text-zinc-400 mt-0.5">
              Compares your site &amp; GBP against live Google Maps 3-Pack rivals across Reviews, Categories, LocalBusiness Schema, Citations/NAP, On-Page Geo Signals &amp; Local Pages — and generates complete step-by-step solutions.
            </p>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Primary Local Service / Keyword</label>
            <input
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              placeholder="e.g. home nursing care, dental clinic, emergency plumber"
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Target City / Area</label>
            <input
              value={city}
              onChange={(e) => setCity(e.target.value)}
              placeholder="e.g. Dhaka, Singapore, London"
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Country</label>
            <select value={country} onChange={(e) => setCountry(e.target.value)} className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100">
              {COUNTRIES.map((c) => <option key={c.code} value={c.code}>{c.label}</option>)}
            </select>
          </div>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
          <label className="inline-flex items-center gap-2 text-xs text-zinc-300 cursor-pointer">
            <input type="checkbox" checked={autoPush} onChange={(e) => setAutoPush(e.target.checked)} />
            <span>Automatically push Critical &amp; High Local SEO Gaps + Step-by-Step Fixes to <strong>SEO Action Plan</strong></span>
          </label>
          <button
            type="submit"
            disabled={analyzing}
            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold shadow"
          >
            {analyzing ? <RefreshCw className="w-4 h-4 animate-spin" /> : <Sparkles className="w-4 h-4" />}
            {analyzing ? 'Analyzing Local Competitors & Gaps...' : 'Analyze Competitors & Generate Fixes'}
          </button>
        </div>
      </form>

      {/* Head-to-Head Local Pack Competitors Table */}
      {competitors.length > 0 && (
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden">
          <div className="px-5 py-3 border-b border-zinc-800 flex items-center justify-between">
            <h4 className="text-xs font-bold text-zinc-200 uppercase">Local Google Maps Competitors Benchmarked ({competitors.length})</h4>
            <span className="text-[11px] text-zinc-500">Live Google Places + On-Page Local Signal Scan</span>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-zinc-950/70 text-zinc-400 border-b border-zinc-800">
                <tr>
                  <th className="text-left px-4 py-2.5">Map Rank</th>
                  <th className="text-left px-3 py-2.5">Competitor Business</th>
                  <th className="text-left px-3 py-2.5">Category</th>
                  <th className="text-right px-3 py-2.5">Rating</th>
                  <th className="text-right px-3 py-2.5">Reviews</th>
                  <th className="text-center px-3 py-2.5">Local Schema</th>
                  <th className="text-center px-3 py-2.5">Map Embed</th>
                  <th className="text-left px-4 py-2.5">Key Strengths / Gaps</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-zinc-800/60">
                {competitors.map((c) => (
                  <tr key={c.id} className="hover:bg-zinc-800/30">
                    <td className="px-4 py-2.5 font-mono font-bold text-emerald-400">
                      {c.avg_map_position !== null ? `#${c.avg_map_position}` : '—'}
                    </td>
                    <td className="px-3 py-2.5">
                      <div className="font-semibold text-zinc-100">{c.business_name}</div>
                      <div className="text-[10px] text-zinc-500">{c.domain || c.address || '—'}</div>
                    </td>
                    <td className="px-3 py-2.5 text-zinc-300">{c.primary_category || '—'}</td>
                    <td className="px-3 py-2.5 text-right font-mono text-amber-400">
                      {c.rating !== null ? `${c.rating}★` : '—'}
                    </td>
                    <td className="px-3 py-2.5 text-right font-mono text-zinc-200">
                      {c.review_count !== null ? c.review_count.toLocaleString() : '—'}
                    </td>
                    <td className="px-3 py-2.5 text-center">
                      {c.has_local_schema === true ? (
                        <CheckCircle2 className="w-4 h-4 text-emerald-400 inline" />
                      ) : c.has_local_schema === false ? (
                        <XCircle className="w-4 h-4 text-rose-400 inline" />
                      ) : (
                        <span className="text-zinc-600">—</span>
                      )}
                    </td>
                    <td className="px-3 py-2.5 text-center">
                      {c.has_embedded_map === true ? (
                        <CheckCircle2 className="w-4 h-4 text-emerald-400 inline" />
                      ) : c.has_embedded_map === false ? (
                        <XCircle className="w-4 h-4 text-rose-400 inline" />
                      ) : (
                        <span className="text-zinc-600">—</span>
                      )}
                    </td>
                    <td className="px-4 py-2.5 text-[11px] text-zinc-400 max-w-xs">
                      {(c.strengths || []).slice(0, 2).join(' • ') || '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Detected Local SEO Gaps + Ready-to-Execute Fix Playbooks */}
      <div className="space-y-3.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex flex-wrap items-center gap-1.5">
            {['', 'critical', 'high', 'medium'].map((sev) => (
              <button
                key={sev || 'all'}
                onClick={() => setSeverityFilter(sev)}
                className={`px-3 py-1.5 rounded-xl text-xs font-semibold border capitalize ${
                  severityFilter === sev
                    ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                    : 'bg-zinc-900 text-zinc-400 border-zinc-800'
                }`}
              >
                {sev || `All Gaps (${gaps.length})`}
              </button>
            ))}
          </div>

          {unpushedOpenCount > 0 && (
            <button
              onClick={handlePushAll}
              disabled={pushingAll}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow"
            >
              <Zap className="w-3.5 h-3.5" />
              {pushingAll ? 'Pushing...' : `Push All ${unpushedOpenCount} Open Gaps to SEO Action Plan`}
            </button>
          )}
        </div>

        {loading ? (
          <div className="p-8 text-center text-xs text-zinc-500">Loading competitor local SEO gaps...</div>
        ) : visibleGaps.length === 0 ? (
          <div className="p-10 bg-zinc-900/50 border border-zinc-800 rounded-2xl text-center text-xs text-zinc-400">
            Click &ldquo;Analyze Competitors &amp; Generate Fixes&rdquo; above to run a complete Local SEO competitive gap audit.
          </div>
        ) : (
          visibleGaps.map((gap) => (
            <div key={gap.id} className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border ${SEVERITY_STYLES[gap.severity]}`}>
                      {gap.severity}
                    </span>
                    <span className="px-2 py-0.5 rounded bg-zinc-800 text-[10px] font-bold text-zinc-200">{gap.priority}</span>
                    <span className="px-2 py-0.5 rounded bg-zinc-950 border border-zinc-800 text-[10px] text-zinc-400 uppercase">
                      {gap.gap_category.replace(/_/g, ' ')}
                    </span>
                    <span className="text-[10px] text-zinc-500 uppercase">Effort: {gap.effort}</span>
                  </div>
                  <h4 className="text-sm font-bold text-zinc-100">{gap.title}</h4>
                </div>

                <div className="flex flex-wrap items-center gap-2 shrink-0">
                  <select
                    value={gap.status}
                    onChange={(e) => handleStatusChange(gap.id, e.target.value)}
                    className="px-2.5 py-1.5 rounded-xl bg-zinc-950 border border-zinc-700 text-xs text-zinc-200"
                  >
                    <option value="open">Open</option>
                    <option value="in_progress">In Progress</option>
                    <option value="resolved">Resolved</option>
                    <option value="dismissed">Dismissed</option>
                  </select>
                  <button
                    onClick={() => handlePushSingle(gap)}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold"
                  >
                    <CheckSquare className="w-3.5 h-3.5" />
                    {gap.saved_recommendation_id ? 'In Action Plan ✓' : 'Send to Action Plan'}
                  </button>
                  {gap.gap_category === 'local_landing_pages' && (
                    <button
                      onClick={() => handleSendStudio(gap)}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-violet-600 hover:bg-violet-500 text-white text-xs font-semibold"
                    >
                      <FileText className="w-3.5 h-3.5" />
                      Content Studio
                    </button>
                  )}
                </div>
              </div>

              {/* Side-by-side Reality vs Competitor Benchmark */}
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                <div className="p-3 rounded-xl bg-rose-950/20 border border-rose-500/20">
                  <div className="text-[10px] font-bold text-rose-400 uppercase mb-1">Your Current State</div>
                  <p className="text-zinc-300">{gap.your_current_state}</p>
                </div>
                <div className="p-3 rounded-xl bg-sky-950/20 border border-sky-500/20">
                  <div className="text-[10px] font-bold text-sky-400 uppercase mb-1">Competitor Benchmark</div>
                  <p className="text-zinc-300">{gap.competitor_benchmark}</p>
                </div>
              </div>

              {/* Complete Ready-to-Execute Solution Playbook */}
              <div className="p-4 rounded-xl bg-emerald-950/20 border border-emerald-500/25 space-y-2.5 text-xs">
                <div>
                  <div className="text-[10px] font-bold text-emerald-400 uppercase mb-0.5">How to Solve This Gap</div>
                  <p className="text-zinc-200 leading-relaxed">{gap.how_to_solve}</p>
                </div>
                {gap.step_by_step_plan && gap.step_by_step_plan.length > 0 && (
                  <div className="space-y-1.5 pt-1">
                    <div className="text-[10px] font-bold text-zinc-400 uppercase">Step-by-Step Execution Checklist</div>
                    <ol className="space-y-1 list-decimal list-inside text-zinc-300">
                      {gap.step_by_step_plan.map((step, i) => (
                        <li key={i} className="leading-relaxed">{step}</li>
                      ))}
                    </ol>
                  </div>
                )}
                {gap.expected_impact && (
                  <div className="text-[11px] text-emerald-300/90 pt-1">
                    <strong>Expected Impact:</strong> {gap.expected_impact}
                  </div>
                )}
              </div>
            </div>
          ))
        )}
      </div>
    </div>
  );
}

/* ============================================================================
 * SECTION 4: LOCAL MAP PACK GEO-GRID HEATMAP
 * ============================================================================ */
export function LocalGeogridTab({
  website,
  profile,
  onRefreshOverview,
}: {
  website: Website;
  profile: LocalBusinessProfile | null;
  onRefreshOverview: () => void;
}) {
  const toast = useToast();
  const [keyword, setKeyword] = useState(profile?.primary_category || profile?.services_offered?.[0] || '');
  const [areasText, setAreasText] = useState((profile?.service_areas || []).join(', '));
  const [scans, setScans] = useState<LocalGeogridScan[]>([]);
  const [activeScan, setActiveScan] = useState<LocalGeogridScan | null>(null);
  const [scanning, setScanning] = useState(false);

  const loadScans = useCallback(async () => {
    const res = await api.get<LocalGeogridScan[]>(`/websites/${website.id}/local-seo/geogrid`);
    if (res.success && res.data) {
      setScans(res.data);
      if (res.data.length > 0 && !activeScan) {
        setActiveScan(res.data[0]);
      }
    }
  }, [website.id, activeScan]);

  useEffect(() => {
    loadScans();
  }, [loadScans]);

  const handleRunScan = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!keyword.trim()) {
      toast.error('Enter a local keyword to scan across neighborhoods.');
      return;
    }
    setScanning(true);
    try {
      const areas = areasText.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean);
      const res = await api.post<LocalGeogridScan>(`/websites/${website.id}/local-seo/geogrid/scan`, {
        keyword: keyword.trim(),
        areas,
        country: profile?.country || website.target_country || 'US',
      });
      if (res.success && res.data) {
        setActiveScan(res.data);
        toast.success(`Geo-Grid Heatmap completed: ${res.data.solv_pct}% Share of Local Voice (Top 3).`);
        loadScans();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Geo-grid scan failed.');
      }
    } finally {
      setScanning(false);
    }
  };

  return (
    <div className="space-y-5">
      <form onSubmit={handleRunScan} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <Grid3X3 className="w-4 h-4 text-emerald-400" /> Local Map Pack Geo-Grid Rank Heatmap
          </h3>
          <p className="text-xs text-zinc-400 mt-0.5">
            Check exact Google Maps 3-Pack rankings across every neighborhood/service area (up to 9 grid points per scan) and see which competitors dominate each zone.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Local Target Keyword *</label>
            <input
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              placeholder="e.g. home nursing care"
              required
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Neighborhoods / Grid Zones (comma separated, up to 9)</label>
            <input
              value={areasText}
              onChange={(e) => setAreasText(e.target.value)}
              placeholder="Gulshan, Banani, Dhanmondi, Uttara, Mirpur, Bashundhara"
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
        </div>

        <div className="flex justify-end">
          <button
            type="submit"
            disabled={scanning}
            className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
          >
            {scanning ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <MapPin className="w-3.5 h-3.5" />}
            {scanning ? 'Scanning Neighborhood Grid...' : 'Run Geo-Grid Heatmap Scan'}
          </button>
        </div>
      </form>

      {activeScan && (
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h4 className="text-sm font-bold text-zinc-100">
                Heatmap: &ldquo;{activeScan.keyword}&rdquo; ({activeScan.center_city || activeScan.country})
              </h4>
              <div className="text-[11px] text-zinc-400 mt-0.5">
                Scanned {new Date(activeScan.scanned_at).toLocaleString()}
              </div>
            </div>
            <div className="flex items-center gap-3 text-xs font-mono">
              <span className="px-3 py-1.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-bold">
                SoLV: {activeScan.solv_pct}%
              </span>
              <span className="px-3 py-1.5 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-200">
                Top 3: {activeScan.top3_count}/{activeScan.total_points}
              </span>
              <span className="px-3 py-1.5 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-200">
                Avg Map Rank: {activeScan.avg_map_rank !== null ? `#${activeScan.avg_map_rank}` : '—'}
              </span>
            </div>
          </div>

          {/* Visual 3x3 Neighborhood Heatmap Grid */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            {activeScan.grid_points.map((pt, idx) => {
              const cardStyle =
                pt.status === 'top3'
                  ? 'bg-emerald-500/15 border-emerald-500/40'
                  : pt.status === 'mid'
                  ? 'bg-amber-500/15 border-amber-500/40'
                  : pt.status === 'low'
                  ? 'bg-orange-500/15 border-orange-500/40'
                  : 'bg-rose-500/10 border-rose-500/30';
              const badgeColor =
                pt.status === 'top3'
                  ? 'bg-emerald-500 text-zinc-950'
                  : pt.status === 'mid'
                  ? 'bg-amber-500 text-zinc-950'
                  : pt.status === 'low'
                  ? 'bg-orange-500 text-zinc-950'
                  : 'bg-rose-500/30 text-rose-200';

              return (
                <div key={idx} className={`rounded-2xl border p-4 space-y-2.5 ${cardStyle}`}>
                  <div className="flex items-center justify-between">
                    <div className="font-bold text-xs text-zinc-100 flex items-center gap-1.5">
                      <MapPin className="w-3.5 h-3.5" /> {pt.area}
                    </div>
                    <span className={`px-2 py-0.5 rounded-full text-[11px] font-black font-mono ${badgeColor}`}>
                      {pt.map_rank !== null ? `#${pt.map_rank}` : 'Not Ranked'}
                    </span>
                  </div>
                  <div className="space-y-1 text-[11px]">
                    <div className="text-[10px] text-zinc-400 uppercase font-semibold">Top 3 Local Pack Here:</div>
                    {pt.top_competitors.length === 0 ? (
                      <div className="text-zinc-500">{pt.error || 'No Places results returned'}</div>
                    ) : (
                      pt.top_competitors.map((tc, tIdx) => (
                        <div key={tIdx} className={`flex items-center justify-between gap-2 ${tc.is_target ? 'text-emerald-300 font-bold' : 'text-zinc-300'}`}>
                          <span className="truncate">#{tc.position} {tc.title}</span>
                          <span className="font-mono text-[10px] text-amber-300 shrink-0">
                            {tc.rating ? `${tc.rating}★` : ''}{tc.reviews ? ` (${tc.reviews})` : ''}
                          </span>
                        </div>
                      ))
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {scans.length > 1 && (
        <div className="flex flex-wrap gap-2">
          {scans.map((s) => (
            <button
              key={s.id}
              onClick={() => setActiveScan(s)}
              className={`px-3 py-1.5 rounded-xl text-xs border ${
                activeScan?.id === s.id
                  ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                  : 'bg-zinc-900 text-zinc-400 border-zinc-800'
              }`}
            >
              {s.keyword} — {s.solv_pct}% SoLV
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
