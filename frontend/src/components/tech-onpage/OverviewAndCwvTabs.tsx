'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Gauge,
  Smartphone,
  Monitor,
  CheckCircle2,
  AlertTriangle,
  XCircle,
  RefreshCw,
  CheckSquare,
  ArrowRight,
  Link2,
  Code2,
  FileSearch,
  Sparkles,
  Bot,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { TechCwvAudit, TechOnPageOverviewData } from './types';

function scoreColor(score: number | null | undefined): string {
  if (score === null || score === undefined) return 'text-zinc-400';
  if (score >= 85) return 'text-emerald-400';
  if (score >= 55) return 'text-amber-400';
  return 'text-rose-400';
}

function cwvBadge(status: string): string {
  switch (status) {
    case 'good':
      return 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40';
    case 'needs_improvement':
      return 'bg-amber-500/15 text-amber-400 border-amber-500/40';
    case 'poor':
      return 'bg-rose-500/15 text-rose-400 border-rose-500/40';
    default:
      return 'bg-zinc-800 text-zinc-400 border-zinc-700';
  }
}

/* ============================================================================
 * SECTION 1: TECHNICAL & ON-PAGE EXECUTIVE OVERVIEW
 * ============================================================================ */
export function TechOnPageOverviewTab({
  overview,
  loading,
  onSwitchTab,
}: {
  overview: TechOnPageOverviewData | null;
  loading: boolean;
  onSwitchTab: (tab: string) => void;
}) {
  const m = overview?.metrics;

  return (
    <div className="space-y-6">
      {/* Executive KPI Strip */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-1">
          <div className="text-[11px] text-zinc-400 flex items-center gap-1.5">
            <Smartphone className="w-3.5 h-3.5 text-emerald-400" />
            Mobile Speed Score
          </div>
          <div className={`text-2xl font-extrabold font-mono ${scoreColor(m?.mobile_performance_score)}`}>
            {m?.mobile_performance_score !== null && m?.mobile_performance_score !== undefined
              ? `${m.mobile_performance_score}/100`
              : 'Not Run'}
          </div>
          <div className="text-[10px] text-zinc-500">
            CWV Status:{' '}
            <span className="uppercase font-semibold text-zinc-300">
              {(m?.mobile_cwv_status || 'unavailable').replace(/_/g, ' ')}
            </span>
          </div>
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-1">
          <div className="text-[11px] text-zinc-400 flex items-center gap-1.5">
            <FileSearch className="w-3.5 h-3.5 text-sky-400" />
            Avg On-Page Score
          </div>
          <div className={`text-2xl font-extrabold font-mono ${scoreColor(m?.avg_onpage_score)}`}>
            {m?.avg_onpage_score !== null && m?.avg_onpage_score !== undefined
              ? `${m.avg_onpage_score}/100`
              : 'Not Graded'}
          </div>
          <div className="text-[10px] text-zinc-500">
            {m?.onpage_audits_count ?? 0} page(s) graded against SERP rivals
          </div>
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-1">
          <div className="text-[11px] text-zinc-400 flex items-center gap-1.5">
            <Link2 className="w-3.5 h-3.5 text-amber-400" />
            Internal Link Opps
          </div>
          <div className="text-2xl font-extrabold font-mono text-amber-400">
            {m?.open_internal_links ?? 0}
          </div>
          <div className="text-[10px] text-zinc-500">
            {m?.p1_orphan_links ?? 0} P1 orphan/weak page fixes
          </div>
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-1">
          <div className="text-[11px] text-zinc-400 flex items-center gap-1.5">
            <Code2 className="w-3.5 h-3.5 text-violet-400" />
            Saved Schema Templates
          </div>
          <div className="text-2xl font-extrabold font-mono text-zinc-100">
            {m?.saved_schemas_count ?? 0}
          </div>
          <div className="text-[10px] text-zinc-500">
            {m?.crawled_pages_available ?? 0} crawled pages ready for analysis
          </div>
        </div>
      </div>

      {/* Quick Launch Cards for All 5 Deep Tools */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {[
          {
            tab: 'cwv',
            icon: Gauge,
            title: 'Core Web Vitals & PageSpeed',
            desc: 'Live Google PageSpeed Insights v5 (Mobile & Desktop), LCP, INP, CLS, CrUX field data, and developer fix playbooks.',
            cta: 'Run Speed Test',
          },
          {
            tab: 'onpage',
            icon: FileSearch,
            title: 'On-Page SEO Grader (SERP)',
            desc: 'Benchmark any URL + keyword against Top-5 SERP rivals: 16-point grade, missing NLP/semantic terms & ready Title/Meta/H1 rewrites.',
            cta: 'Grade a Page',
          },
          {
            tab: 'internal_links',
            icon: Link2,
            title: 'AI Internal Linking Optimizer',
            desc: 'Scan crawled pages to discover orphan & under-linked pages with exact Source → Target URLs and anchor text suggestions.',
            cta: 'Find Link Opps',
          },
          {
            tab: 'schema',
            icon: Code2,
            title: 'Universal Schema Builder',
            desc: 'Build valid JSON-LD for Article, FAQPage, Product, Service, Organization, BreadcrumbList, HowTo, WebSite & validate live URLs.',
            cta: 'Open Schema Studio',
          },
          {
            tab: 'robots_sitemap',
            icon: Bot,
            title: 'Robots.txt & Sitemap Inspector',
            desc: 'Simulate Googlebot/GPTBot crawl rules on any path, validate live XML Sitemaps, and generate a clean robots.txt.',
            cta: 'Inspect Crawl Rules',
          },
        ].map((card) => {
          const Icon = card.icon;
          return (
            <div
              key={card.tab}
              className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 flex flex-col justify-between gap-4 hover:border-emerald-500/40 transition"
            >
              <div className="space-y-2">
                <div className="w-9 h-9 rounded-xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                  <Icon className="w-4 h-4" />
                </div>
                <h3 className="text-sm font-bold text-zinc-100">{card.title}</h3>
                <p className="text-xs text-zinc-400 leading-relaxed">{card.desc}</p>
              </div>
              <button
                onClick={() => onSwitchTab(card.tab)}
                className="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-400 hover:text-emerald-300"
              >
                {card.cta} <ArrowRight className="w-3.5 h-3.5" />
              </button>
            </div>
          );
        })}
      </div>

      {/* Recent On-Page Grades */}
      {!loading && overview && overview.recent_onpage_audits.length > 0 && (
        <div className="bg-zinc-900/60 border border-zinc-800 rounded-2xl overflow-hidden">
          <div className="px-5 py-3 border-b border-zinc-800 flex items-center justify-between">
            <h4 className="text-xs font-bold uppercase text-zinc-300">Recent On-Page SEO Grades</h4>
            <button onClick={() => onSwitchTab('onpage')} className="text-[11px] text-emerald-400 hover:underline">
              View All
            </button>
          </div>
          <div className="divide-y divide-zinc-800/70">
            {overview.recent_onpage_audits.map((a) => (
              <div key={a.id} className="px-5 py-3 flex items-center justify-between gap-3 text-xs">
                <div className="truncate">
                  <div className="font-semibold text-zinc-100 truncate">{a.target_keyword}</div>
                  <div className="text-[11px] text-zinc-500 truncate">{a.url}</div>
                </div>
                <div className="flex items-center gap-3 shrink-0">
                  <span className="text-[11px] text-zinc-400">{a.word_count} words</span>
                  <span className={`font-mono font-bold ${scoreColor(a.onpage_score)}`}>
                    {a.onpage_score}/100 ({a.grade})
                  </span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

/* ============================================================================
 * SECTION 2: CORE WEB VITALS & PAGESPEED INSIGHTS
 * ============================================================================ */
export function CoreWebVitalsTab({
  website,
  onRefreshOverview,
  onNavigateToActionPlan,
}: {
  website: Website;
  onRefreshOverview: () => void;
  onNavigateToActionPlan?: () => void;
}) {
  const toast = useToast();
  const [url, setUrl] = useState(website.target_url || `https://${website.domain}`);
  const [strategy, setStrategy] = useState<'mobile' | 'desktop'>('mobile');
  const [audits, setAudits] = useState<TechCwvAudit[]>([]);
  const [activeAudit, setActiveAudit] = useState<TechCwvAudit | null>(null);
  const [loading, setLoading] = useState(true);
  const [running, setRunning] = useState(false);
  const [pushing, setPushing] = useState(false);

  const loadAudits = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<TechCwvAudit[]>(`/websites/${website.id}/tech-onpage/cwv`);
      if (res.success && res.data) {
        setAudits(res.data);
        if (res.data.length > 0 && !activeAudit) {
          setActiveAudit(res.data[0]);
        }
      }
    } finally {
      setLoading(false);
    }
  }, [website.id, activeAudit]);

  useEffect(() => {
    loadAudits();
  }, [loadAudits]);

  const handleRun = async (e: React.FormEvent) => {
    e.preventDefault();
    setRunning(true);
    try {
      const res = await api.post<TechCwvAudit>(`/websites/${website.id}/tech-onpage/cwv/run`, {
        url: url.trim() || undefined,
        strategy,
        force_refresh: true,
      });
      if (res.success && res.data) {
        setActiveAudit(res.data);
        setAudits((prev) => [res.data!, ...prev.filter((a) => a.id !== res.data!.id)]);
        toast.success(
          res.data.data_source === 'pagespeed_insights_v5'
            ? `Live Google PageSpeed Insights (${strategy}) completed!`
            : 'Completed live HTML speed diagnostics (PageSpeed API rate-limited).'
        );
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Core Web Vitals audit failed.');
      }
    } finally {
      setRunning(false);
    }
  };

  const handlePush = async (audit: TechCwvAudit) => {
    setPushing(true);
    try {
      const res = await api.post(`/websites/${website.id}/tech-onpage/cwv/${audit.id}/push-action-plan`);
      if (res.success) {
        toast.success('Core Web Vitals Fix Plan pushed to SEO Action Plan!');
        loadAudits();
        onRefreshOverview();
        onNavigateToActionPlan?.();
      } else {
        toast.error(res.error?.message || 'Could not push to SEO Action Plan.');
      }
    } finally {
      setPushing(false);
    }
  };

  const fmtMs = (val: number | null) =>
    val === null || val === undefined ? 'N/A' : val >= 1000 ? `${(val / 1000).toFixed(2)}s` : `${Math.round(val)}ms`;

  return (
    <div className="space-y-6">
      <form onSubmit={handleRun} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <Gauge className="w-4 h-4 text-emerald-400" />
            Live Google PageSpeed Insights v5 &amp; Core Web Vitals Auditor
          </h3>
          <p className="text-xs text-zinc-400 mt-0.5">
            Measures real Mobile &amp; Desktop Lighthouse scores, LCP, INP, CLS, FCP, TTFB, CrUX Field Data, and generates concrete developer fix steps.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-12 gap-3 text-xs">
          <div className="md:col-span-7">
            <label className="block text-[11px] text-zinc-400 mb-1">Target Page URL</label>
            <input
              value={url}
              onChange={(e) => setUrl(e.target.value)}
              placeholder={`https://${website.domain}`}
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Device</label>
            <select
              value={strategy}
              onChange={(e) => setStrategy(e.target.value as 'mobile' | 'desktop')}
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            >
              <option value="mobile">Mobile</option>
              <option value="desktop">Desktop</option>
            </select>
          </div>
          <div className="md:col-span-3 flex items-end">
            <button
              type="submit"
              disabled={running}
              className="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold"
            >
              {running ? <RefreshCw className="w-4 h-4 animate-spin" /> : <Sparkles className="w-4 h-4" />}
              {running ? 'Running Speed Test...' : 'Run Core Web Vitals'}
            </button>
          </div>
        </div>
      </form>

      {loading ? (
        <div className="p-8 text-center text-xs text-zinc-500">Loading Core Web Vitals history...</div>
      ) : activeAudit ? (
        <div className="space-y-5">
          {/* Result Header & Action Plan Push */}
          <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <div className="flex items-center gap-2">
                  {activeAudit.strategy === 'mobile' ? (
                    <Smartphone className="w-4 h-4 text-emerald-400" />
                  ) : (
                    <Monitor className="w-4 h-4 text-sky-400" />
                  )}
                  <span className="text-sm font-bold text-zinc-100 capitalize">{activeAudit.strategy} Audit</span>
                  <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border ${cwvBadge(activeAudit.cwv_status)}`}>
                    CWV: {activeAudit.cwv_status.replace(/_/g, ' ')}
                  </span>
                  <span className="text-[10px] px-2 py-0.5 rounded bg-zinc-800 text-zinc-400 font-mono">
                    {activeAudit.data_source}
                  </span>
                </div>
                <div className="text-xs text-zinc-400 mt-1">{activeAudit.url}</div>
              </div>
              <button
                onClick={() => handlePush(activeAudit)}
                disabled={pushing}
                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
              >
                <CheckSquare className="w-3.5 h-3.5" />
                {activeAudit.saved_recommendation_id ? 'Update in Action Plan ✓' : 'Send Speed Fixes to Action Plan'}
              </button>
            </div>

            {activeAudit.data_source !== 'pagespeed_insights_v5' && (
              <div className="p-3.5 rounded-xl bg-amber-950/30 border border-amber-500/30 text-xs text-amber-200 space-y-2">
                <div className="flex items-start gap-2">
                  <AlertTriangle className="w-4 h-4 shrink-0 text-amber-400 mt-0.5" />
                  <div className="space-y-1">
                    <div className="font-semibold text-amber-300">
                      {typeof activeAudit.diagnostics?.psi_error === 'string'
                        ? activeAudit.diagnostics.psi_error
                        : 'PageSpeed Insights API was unavailable; showing real live HTML speed diagnostics.'}
                    </div>
                    <div className="text-[11px] text-amber-200/80">
                      To unlock full Lighthouse Performance, SEO, LCP, INP, CLS &amp; CrUX scores, add a <strong>100% FREE</strong> Google PageSpeed API key (25,000 queries/day) in <strong>Admin Panel → API Key Pool → Google PageSpeed Insights</strong>.
                    </div>
                  </div>
                </div>
                {activeAudit.diagnostics && typeof activeAudit.diagnostics.html_size_kb === 'number' && (
                  <div className="grid grid-cols-2 sm:grid-cols-5 gap-2 pt-1 text-[11px]">
                    <div className="p-2 rounded-lg bg-zinc-950/80 border border-zinc-800">
                      <span className="text-zinc-500 block">HTML Size</span>
                      <span className="font-mono font-bold text-zinc-100">{String(activeAudit.diagnostics.html_size_kb)} KB</span>
                    </div>
                    <div className="p-2 rounded-lg bg-zinc-950/80 border border-zinc-800">
                      <span className="text-zinc-500 block">Blocking &lt;head&gt; JS</span>
                      <span className="font-mono font-bold text-zinc-100">{String(activeAudit.diagnostics.blocking_head_scripts ?? 0)}</span>
                    </div>
                    <div className="p-2 rounded-lg bg-zinc-950/80 border border-zinc-800">
                      <span className="text-zinc-500 block">Stylesheets</span>
                      <span className="font-mono font-bold text-zinc-100">{String(activeAudit.diagnostics.stylesheets_count ?? 0)}</span>
                    </div>
                    <div className="p-2 rounded-lg bg-zinc-950/80 border border-zinc-800">
                      <span className="text-zinc-500 block">Imgs Missing Size</span>
                      <span className="font-mono font-bold text-zinc-100">{String(activeAudit.diagnostics.images_missing_dimensions ?? 0)}</span>
                    </div>
                    <div className="p-2 rounded-lg bg-zinc-950/80 border border-zinc-800">
                      <span className="text-zinc-500 block">Mobile Viewport</span>
                      <span className="font-mono font-bold text-emerald-400">{activeAudit.diagnostics.has_viewport ? 'Yes' : 'Missing'}</span>
                    </div>
                  </div>
                )}
              </div>
            )}

            {/* 4 Lighthouse Category Scores */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
              {[
                { label: 'Performance', val: activeAudit.performance_score },
                { label: 'Technical SEO', val: activeAudit.seo_score },
                { label: 'Accessibility', val: activeAudit.accessibility_score },
                { label: 'Best Practices', val: activeAudit.best_practices_score },
              ].map((s) => (
                <div key={s.label} className="p-3.5 rounded-xl bg-zinc-950 border border-zinc-800 text-center">
                  <div className="text-[11px] text-zinc-400">{s.label}</div>
                  <div className={`text-2xl font-extrabold font-mono mt-1 ${scoreColor(s.val)}`}>
                    {s.val !== null ? s.val : '—'}
                  </div>
                </div>
              ))}
            </div>

            {/* 6 Core Web Vitals Metrics */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
              {[
                { label: 'LCP (≤ 2.5s)', val: fmtMs(activeAudit.lcp_ms), ok: activeAudit.lcp_ms !== null ? activeAudit.lcp_ms <= 2500 : null },
                { label: 'INP (≤ 200ms)', val: fmtMs(activeAudit.inp_ms), ok: activeAudit.inp_ms !== null ? activeAudit.inp_ms <= 200 : null },
                { label: 'CLS (≤ 0.10)', val: activeAudit.cls_score !== null ? String(activeAudit.cls_score) : 'N/A', ok: activeAudit.cls_score !== null ? activeAudit.cls_score <= 0.1 : null },
                { label: 'FCP (≤ 1.8s)', val: fmtMs(activeAudit.fcp_ms), ok: activeAudit.fcp_ms !== null ? activeAudit.fcp_ms <= 1800 : null },
                { label: 'TTFB (≤ 600ms)', val: fmtMs(activeAudit.ttfb_ms), ok: activeAudit.ttfb_ms !== null ? activeAudit.ttfb_ms <= 600 : null },
                { label: 'TBT (≤ 200ms)', val: fmtMs(activeAudit.tbt_ms), ok: activeAudit.tbt_ms !== null ? activeAudit.tbt_ms <= 200 : null },
              ].map((metric) => (
                <div key={metric.label} className="p-3 rounded-xl bg-zinc-950/80 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500">{metric.label}</div>
                  <div className="flex items-center justify-between mt-1">
                    <span className="font-mono font-bold text-zinc-100">{metric.val}</span>
                    {metric.ok === true && <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400" />}
                    {metric.ok === false && <XCircle className="w-3.5 h-3.5 text-rose-400" />}
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* Prioritized Speed Opportunities */}
          <div className="space-y-3">
            <h4 className="text-xs font-bold uppercase text-zinc-300">
              Prioritized Optimization Opportunities ({(activeAudit.opportunities || []).length})
            </h4>
            {(activeAudit.opportunities || []).length === 0 ? (
              <div className="p-6 rounded-2xl bg-zinc-900/50 border border-zinc-800 text-xs text-emerald-400">
                No critical speed bottlenecks detected on this audit!
              </div>
            ) : (
              (activeAudit.opportunities || []).map((opp, idx) => (
                <div key={`${opp.id}-${idx}`} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-2.5 text-xs">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="font-bold text-zinc-100 flex items-center gap-2">
                      <span
                        className={`px-2 py-0.5 rounded text-[10px] uppercase font-bold ${
                          opp.severity === 'critical'
                            ? 'bg-rose-500/15 text-rose-400'
                            : 'bg-amber-500/15 text-amber-400'
                        }`}
                      >
                        {opp.severity}
                      </span>
                      <span>{opp.title}</span>
                    </div>
                    {opp.savings_display && (
                      <span className="font-mono text-[11px] text-emerald-400">{opp.savings_display}</span>
                    )}
                  </div>
                  {opp.description && <p className="text-zinc-400">{opp.description}</p>}
                  {opp.fix_steps && opp.fix_steps.length > 0 && (
                    <ol className="list-decimal list-inside space-y-1 text-zinc-300 bg-emerald-950/20 border border-emerald-500/20 p-3 rounded-xl">
                      {opp.fix_steps.map((st, sIdx) => (
                        <li key={sIdx}>{st}</li>
                      ))}
                    </ol>
                  )}
                </div>
              ))
            )}
          </div>

          {/* Audit History Selector */}
          {audits.length > 1 && (
            <div className="bg-zinc-900/50 border border-zinc-800 rounded-2xl p-4 space-y-2">
              <div className="text-[11px] font-bold uppercase text-zinc-400">Recent Speed Tests</div>
              <div className="flex flex-wrap gap-2">
                {audits.slice(0, 8).map((a) => (
                  <button
                    key={a.id}
                    onClick={() => setActiveAudit(a)}
                    className={`px-3 py-1.5 rounded-xl text-xs border transition ${
                      activeAudit.id === a.id
                        ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                        : 'bg-zinc-950 text-zinc-400 border-zinc-800 hover:text-zinc-200'
                    }`}
                  >
                    {a.strategy.toUpperCase()} • {a.performance_score ?? 'Diag'} ({new Date(a.audited_at).toLocaleDateString()})
                  </button>
                ))}
              </div>
            </div>
          )}
        </div>
      ) : (
        <div className="p-10 text-center text-xs text-zinc-400 bg-zinc-900/50 border border-zinc-800 rounded-2xl">
          Run your first Core Web Vitals speed audit above to inspect Mobile &amp; Desktop Lighthouse scores, LCP, INP, CLS, and developer fixes.
        </div>
      )}
    </div>
  );
}
