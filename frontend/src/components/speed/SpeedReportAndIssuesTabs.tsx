'use client';

import React, { useState } from 'react';
import {
  Smartphone,
  Monitor,
  CheckCircle2,
  XCircle,
  Copy,
  CheckSquare,
  Zap,
  Download,
  Printer,
  TrendingUp,
  Layers,
  AlertTriangle,
  Lock,
} from 'lucide-react';
import { api, getApiBaseUrl } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { usePlanCapabilities } from '@/lib/planCapabilities';
import { Website } from '@/types';
import { TechCwvAudit } from '../tech-onpage/types';
import { SpeedOptimizationTask, SpeedOverviewData, SpeedTestRun } from './types';

function scoreTone(score: number | null | undefined): string {
  if (score === null || score === undefined) return 'text-zinc-400 border-zinc-700 bg-zinc-900';
  if (score >= 90) return 'text-emerald-400 border-emerald-500/40 bg-emerald-500/10';
  if (score >= 50) return 'text-amber-400 border-amber-500/40 bg-amber-500/10';
  return 'text-rose-400 border-rose-500/40 bg-rose-500/10';
}

function fmtMs(val: number | null | undefined): string {
  if (val === null || val === undefined) return 'N/A';
  return val >= 1000 ? `${(val / 1000).toFixed(2)}s` : `${Math.round(val)}ms`;
}

/* ============================================================================
 * TAB 1: DETAILED DUAL-DEVICE (MOBILE + DESKTOP) SPEED REPORT
 * ============================================================================ */
export function SpeedReportTab({
  website,
  run,
  overview,
  onSwitchTab,
}: {
  website: Website;
  run: SpeedTestRun | null;
  overview: SpeedOverviewData | null;
  onSwitchTab: (tab: string) => void;
}) {
  const toast = useToast();
  const { has, openBilling } = usePlanCapabilities();
  const canOptimize = has('speed_optimize');
  const canLiveAutoOptimize = has('speed_live_auto_optimize');
  const canExport = has('exports_pdf_csv');
  const [downloadingCsv, setDownloadingCsv] = useState(false);

  if (!run) {
    return (
      <div className="p-10 text-center bg-zinc-900/50 border border-zinc-800 rounded-2xl text-xs text-zinc-400">
        Enter any URL or domain above and click <strong>Run Full Speed Test (Mobile + Desktop)</strong> to generate a complete side-by-side performance &amp; optimization report.
      </div>
    );
  }

  const handleDownloadCsv = async () => {
    if (!canExport) {
      toast.info('Upgrade to Starter Plan to export Speed Reports (CSV & PDF).');
      openBilling();
      return;
    }
    setDownloadingCsv(true);
    try {
      const token = api.getToken();
      const orgId = api.getOrganizationId();
      const res = await fetch(`${getApiBaseUrl()}/websites/${website.id}/speed/runs/${run.id}/export-csv`, {
        headers: {
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
          ...(orgId ? { 'X-Organization-Id': String(orgId) } : {}),
        },
      });
      if (!res.ok) throw new Error('Export failed');
      const blob = await res.blob();
      const dlUrl = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = dlUrl;
      a.download = `speed-report-${run.domain}-${run.id}.csv`;
      a.click();
      URL.revokeObjectURL(dlUrl);
      toast.success('Detailed Speed Report CSV downloaded!');
    } catch {
      toast.error('Could not download CSV report.');
    } finally {
      setDownloadingCsv(false);
    }
  };

  const handlePrintReport = () => {
    window.print();
  };

  const renderDeviceCard = (title: string, icon: React.ReactNode, audit: TechCwvAudit | null | undefined) => (
    <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
      <div className="flex items-center justify-between">
        <div className="flex items-center gap-2">
          {icon}
          <h3 className="text-sm font-bold text-zinc-100">{title}</h3>
        </div>
        <span
          className={`px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border ${
            audit?.cwv_status === 'good'
              ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
              : audit?.cwv_status === 'needs_improvement'
                ? 'bg-amber-500/15 text-amber-400 border-amber-500/40'
                : audit?.cwv_status === 'poor'
                  ? 'bg-rose-500/15 text-rose-400 border-rose-500/40'
                  : 'bg-zinc-800 text-zinc-400 border-zinc-700'
          }`}
        >
          CWV: {(audit?.cwv_status || 'unavailable').replace(/_/g, ' ')}
        </span>
      </div>

      {/* 4 Lighthouse Score Badges */}
      <div className="grid grid-cols-4 gap-2 text-center">
        {[
          { label: 'Speed', val: audit?.performance_score },
          { label: 'SEO', val: audit?.seo_score },
          { label: 'A11y', val: audit?.accessibility_score },
          { label: 'Best Pr.', val: audit?.best_practices_score },
        ].map((s) => (
          <div key={s.label} className={`p-2.5 rounded-xl border ${scoreTone(s.val)}`}>
            <div className="text-xl font-extrabold font-mono leading-none">{s.val ?? '—'}</div>
            <div className="text-[10px] text-zinc-400 mt-1">{s.label}</div>
          </div>
        ))}
      </div>

      {/* 6 Core Web Vitals */}
      <div className="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
        {[
          { label: 'LCP (≤2.5s)', val: fmtMs(audit?.lcp_ms), ok: audit?.lcp_ms !== null && audit?.lcp_ms !== undefined ? audit.lcp_ms <= 2500 : null },
          { label: 'INP (≤200ms)', val: fmtMs(audit?.inp_ms), ok: audit?.inp_ms !== null && audit?.inp_ms !== undefined ? audit.inp_ms <= 200 : null },
          { label: 'CLS (≤0.10)', val: audit?.cls_score !== null && audit?.cls_score !== undefined ? String(audit.cls_score) : 'N/A', ok: audit?.cls_score !== null && audit?.cls_score !== undefined ? audit.cls_score <= 0.1 : null },
          { label: 'FCP (≤1.8s)', val: fmtMs(audit?.fcp_ms), ok: audit?.fcp_ms !== null && audit?.fcp_ms !== undefined ? audit.fcp_ms <= 1800 : null },
          { label: 'TTFB (≤600ms)', val: fmtMs(audit?.ttfb_ms), ok: audit?.ttfb_ms !== null && audit?.ttfb_ms !== undefined ? audit.ttfb_ms <= 600 : null },
          { label: 'TBT (≤200ms)', val: fmtMs(audit?.tbt_ms), ok: audit?.tbt_ms !== null && audit?.tbt_ms !== undefined ? audit.tbt_ms <= 200 : null },
        ].map((m) => (
          <div key={m.label} className="p-2.5 rounded-xl bg-zinc-950 border border-zinc-800">
            <div className="text-[10px] text-zinc-500">{m.label}</div>
            <div className="flex items-center justify-between mt-1">
              <span className="font-mono font-bold text-zinc-100">{m.val}</span>
              {m.ok === true && <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400" />}
              {m.ok === false && <XCircle className="w-3.5 h-3.5 text-rose-400" />}
            </div>
          </div>
        ))}
      </div>
    </div>
  );

  const delta = overview?.progress_delta;
  const resources = run.resource_breakdown ? Object.entries(run.resource_breakdown).filter(([k]) => k !== 'total') : [];
  const maxKb = Math.max(1, ...resources.map(([, v]) => v.kb || 0));

  return (
    <div className="space-y-6">
      {/* Executive Report Header + Export Actions */}
      <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-4">
          <div className={`w-16 h-16 rounded-2xl border flex flex-col items-center justify-center font-mono ${scoreTone(run.mobile_score)}`}>
            <span className="text-xl font-extrabold leading-none">{run.overall_speed_grade}</span>
            <span className="text-[10px] mt-0.5">GRADE</span>
          </div>
          <div>
            <div className="text-sm font-bold text-zinc-100 flex flex-wrap items-center gap-2">
              <span>{run.url}</span>
              <span className="text-[10px] uppercase px-2 py-0.5 rounded bg-zinc-800 text-emerald-400 border border-zinc-700">
                Stack: {run.platform_detected}
              </span>
            </div>
            <div className="text-xs text-zinc-400 mt-1 flex flex-wrap gap-x-4 gap-y-1">
              <span>Issues Found: <strong className="text-rose-400">{run.issues_count}</strong></span>
              <span>Est. Time Savings: <strong className="text-emerald-400">{fmtMs(run.potential_savings_ms)}</strong></span>
              <span>Est. Weight Savings: <strong className="text-sky-400">{run.potential_savings_kb.toLocaleString()} KB</strong></span>
            </div>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={() => onSwitchTab(canLiveAutoOptimize ? 'auto_optimize' : canOptimize ? 'auto_optimize' : 'issues')}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
          >
            {!canLiveAutoOptimize ? <Lock className="w-3.5 h-3.5" /> : <Zap className="w-3.5 h-3.5" />}
            {canLiveAutoOptimize ? 'Live Auto-Optimize Website' : 'Optimize Website (Upgrade)'}
          </button>
          <button
            onClick={handleDownloadCsv}
            disabled={downloadingCsv}
            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-xs font-semibold"
          >
            {!canExport ? <Lock className="w-3.5 h-3.5 text-amber-400" /> : <Download className="w-3.5 h-3.5" />}
            {downloadingCsv ? 'Exporting...' : 'CSV Report'}
          </button>
          <button
            onClick={() => {
              if (!canExport) {
                toast.info('Upgrade to Starter Plan to print/export PDF reports.');
                openBilling();
                return;
              }
              handlePrintReport();
            }}
            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-xs font-semibold"
          >
            {!canExport ? <Lock className="w-3.5 h-3.5 text-amber-400" /> : <Printer className="w-3.5 h-3.5" />}
            Print / PDF
          </button>
        </div>
      </div>

      {/* Before vs After Speed Delta Banner */}
      {delta && (delta.mobile_score_delta !== null || delta.desktop_score_delta !== null) && (
        <div className="bg-emerald-950/20 border border-emerald-500/30 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div className="flex items-center gap-2 text-emerald-300 font-semibold">
            <TrendingUp className="w-4 h-4" />
            <span>Optimization Progress ({delta.runs_compared} runs tracked)</span>
          </div>
          <div className="flex flex-wrap gap-4 font-mono">
            {delta.mobile_score_delta !== null && (
              <span className={delta.mobile_score_delta >= 0 ? 'text-emerald-400' : 'text-rose-400'}>
                Mobile Score: {delta.mobile_score_delta >= 0 ? '+' : ''}{delta.mobile_score_delta} pts
              </span>
            )}
            {delta.desktop_score_delta !== null && (
              <span className={delta.desktop_score_delta >= 0 ? 'text-emerald-400' : 'text-rose-400'}>
                Desktop Score: {delta.desktop_score_delta >= 0 ? '+' : ''}{delta.desktop_score_delta} pts
              </span>
            )}
            {delta.mobile_lcp_delta_ms !== null && (
              <span className={delta.mobile_lcp_delta_ms <= 0 ? 'text-emerald-400' : 'text-rose-400'}>
                Mobile LCP: {delta.mobile_lcp_delta_ms > 0 ? '+' : ''}{delta.mobile_lcp_delta_ms}ms
              </span>
            )}
          </div>
        </div>
      )}

      {/* Side-by-Side Mobile vs Desktop Comparison */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {renderDeviceCard('Mobile Performance (4G Throttled)', <Smartphone className="w-4 h-4 text-emerald-400" />, run.mobile_audit)}
        {renderDeviceCard('Desktop Performance (Web)', <Monitor className="w-4 h-4 text-sky-400" />, run.desktop_audit)}
      </div>

      {/* LCP Element & CLS Inspector + Page Weight Breakdown */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {/* Resource Breakdown */}
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-3">
          <div className="text-xs font-bold uppercase text-zinc-300 flex items-center gap-2">
            <Layers className="w-4 h-4 text-emerald-400" />
            Page Weight &amp; Request Breakdown
          </div>
          {resources.length === 0 ? (
            <div className="text-xs text-zinc-500">No resource summary available for this run.</div>
          ) : (
            <div className="space-y-2.5 text-xs">
              {resources.map(([key, item]) => (
                <div key={key} className="space-y-1">
                  <div className="flex justify-between text-[11px]">
                    <span className="text-zinc-300 font-medium">{item.label}</span>
                    <span className="font-mono text-zinc-400">
                      {item.kb.toLocaleString()} KB • {item.requests} req
                    </span>
                  </div>
                  <div className="h-2 rounded-full bg-zinc-950 overflow-hidden">
                    <div
                      className="h-full bg-emerald-500/80 rounded-full"
                      style={{ width: `${Math.min(100, Math.max(4, (item.kb / maxKb) * 100))}%` }}
                    />
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Exact LCP Element & CLS Nodes */}
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4 text-xs">
          <div className="text-xs font-bold uppercase text-zinc-300 flex items-center gap-2">
            <AlertTriangle className="w-4 h-4 text-amber-400" />
            Exact LCP Element &amp; Layout Shift (CLS) Culprits
          </div>

          <div className="space-y-1.5">
            <div className="text-[10px] font-bold uppercase text-emerald-400">Detected LCP Element</div>
            {run.offending_assets?.lcp_element ? (
              <div className="p-3 rounded-xl bg-zinc-950 border border-zinc-800 space-y-1">
                <div className="font-semibold text-zinc-200">{run.offending_assets.lcp_element.label}</div>
                {run.offending_assets.lcp_element.snippet && (
                  <pre className="text-[10px] font-mono text-emerald-300 overflow-x-auto whitespace-pre-wrap">
                    {run.offending_assets.lcp_element.snippet}
                  </pre>
                )}
              </div>
            ) : (
              <div className="text-zinc-500">No specific LCP node flagged.</div>
            )}
          </div>

          <div className="space-y-1.5">
            <div className="text-[10px] font-bold uppercase text-amber-400">CLS Shifting DOM Elements</div>
            {run.offending_assets?.cls_elements && run.offending_assets.cls_elements.length > 0 ? (
              <div className="space-y-1.5">
                {run.offending_assets.cls_elements.slice(0, 3).map((el, idx) => (
                  <div key={idx} className="p-2.5 rounded-xl bg-zinc-950 border border-zinc-800 flex items-center justify-between gap-2">
                    <span className="font-mono text-[10px] text-zinc-300 truncate">{el.snippet || el.selector}</span>
                    <span className="font-mono text-[10px] text-rose-400 shrink-0">+{el.score}</span>
                  </div>
                ))}
              </div>
            ) : (
              <div className="text-emerald-400/90">No major layout-shifting elements detected!</div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}

/* ============================================================================
 * TAB 2: SPEED ISSUES & ACTIONABLE FIX PLAYBOOKS
 * ============================================================================ */
export function SpeedIssuesTab({
  website,
  run,
  onUpdated,
  onNavigateToActionPlan,
}: {
  website: Website;
  run: SpeedTestRun | null;
  onUpdated: () => void;
  onNavigateToActionPlan?: () => void;
}) {
  const toast = useToast();
  const [filterCat, setFilterCat] = useState('');
  const [pushingAll, setPushingAll] = useState(false);

  const tasks = run?.tasks || [];
  const filtered = filterCat ? tasks.filter((t) => t.category === filterCat) : tasks;
  const unpushedOpen = tasks.filter((t) => t.status === 'open' && !t.saved_recommendation_id).length;

  const handleStatus = async (taskId: number, status: string) => {
    const res = await api.patch(`/websites/${website.id}/speed/tasks/${taskId}`, { status });
    if (res.success) {
      toast.info(`Speed task marked ${status}.`);
      onUpdated();
    }
  };

  const handlePushSingle = async (task: SpeedOptimizationTask) => {
    const res = await api.post(`/websites/${website.id}/speed/tasks/${task.id}/push-action-plan`);
    if (res.success) {
      toast.success(`"${task.title}" added to SEO Action Plan!`);
      onUpdated();
      onNavigateToActionPlan?.();
    } else {
      toast.error(res.error?.message || 'Push failed.');
    }
  };

  const handlePushAll = async () => {
    if (!run) return;
    setPushingAll(true);
    try {
      const res = await api.post<{ pushed_count: number }>(`/websites/${website.id}/speed/runs/${run.id}/push-all-action-plan`);
      if (res.success && res.data) {
        toast.success(`Pushed ${res.data.pushed_count} Speed Optimization fix plans to SEO Action Plan!`);
        onUpdated();
        if (res.data.pushed_count > 0) onNavigateToActionPlan?.();
      }
    } finally {
      setPushingAll(false);
    }
  };

  const copyCode = async (code: string) => {
    try {
      await navigator.clipboard.writeText(code);
      toast.success('Fix code snippet copied!');
    } catch {
      toast.error('Copy failed.');
    }
  };

  if (!run) {
    return (
      <div className="p-10 text-center bg-zinc-900/50 border border-zinc-800 rounded-2xl text-xs text-zinc-400">
        Run a Speed Test first to generate prioritized Speed Issues &amp; Fix Playbooks.
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex flex-wrap gap-1.5 text-xs">
          {[
            { id: '', label: `All Issues (${tasks.length})` },
            { id: 'lcp', label: 'LCP' },
            { id: 'images', label: 'Images' },
            { id: 'inp_js', label: 'JS / INP' },
            { id: 'css_fonts', label: 'CSS / Render' },
            { id: 'cls', label: 'CLS' },
            { id: 'caching_ttfb', label: 'TTFB / Cache' },
            { id: 'third_party', label: 'Third-Party' },
          ].map((c) => (
            <button
              key={c.id || 'all'}
              onClick={() => setFilterCat(c.id)}
              className={`px-3 py-1.5 rounded-xl font-medium border ${
                filterCat === c.id
                  ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                  : 'bg-zinc-900 text-zinc-400 border-zinc-800'
              }`}
            >
              {c.label}
            </button>
          ))}
        </div>

        {unpushedOpen > 0 && (
          <button
            onClick={handlePushAll}
            disabled={pushingAll}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
          >
            <Zap className="w-3.5 h-3.5" />
            {pushingAll ? 'Pushing...' : `Push All ${unpushedOpen} Fixes to SEO Action Plan`}
          </button>
        )}
      </div>

      {filtered.length === 0 ? (
        <div className="p-8 text-center bg-zinc-900/50 border border-zinc-800 rounded-2xl text-xs text-emerald-400">
          No speed issues in this category!
        </div>
      ) : (
        filtered.map((t) => (
          <div key={t.id} className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4 text-xs">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div className="space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  <span
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border ${
                      t.severity === 'critical'
                        ? 'bg-rose-500/15 text-rose-400 border-rose-500/40'
                        : t.severity === 'high'
                          ? 'bg-amber-500/15 text-amber-400 border-amber-500/40'
                          : 'bg-sky-500/15 text-sky-400 border-sky-500/40'
                    }`}
                  >
                    {t.severity}
                  </span>
                  <span className="px-2 py-0.5 rounded bg-zinc-800 text-zinc-200 font-bold text-[10px]">{t.priority}</span>
                  <span className="px-2 py-0.5 rounded bg-zinc-950 border border-zinc-800 text-zinc-400 uppercase text-[10px]">
                    {t.device}
                  </span>
                  {t.savings_ms > 0 && (
                    <span className="font-mono text-emerald-400 font-semibold">Save ~{fmtMs(t.savings_ms)}</span>
                  )}
                  {t.savings_kb > 0 && (
                    <span className="font-mono text-sky-400 font-semibold">Save ~{t.savings_kb} KB</span>
                  )}
                </div>
                <h4 className="text-sm font-bold text-zinc-100">{t.title}</h4>
                <p className="text-zinc-400">{t.summary}</p>
              </div>

              <div className="flex items-center gap-2 shrink-0">
                <select
                  value={t.status}
                  onChange={(e) => handleStatus(t.id, e.target.value)}
                  className="px-2.5 py-1.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-200 text-xs"
                >
                  <option value="open">Open</option>
                  <option value="applied">Applied</option>
                  <option value="verified">Verified</option>
                  <option value="dismissed">Dismissed</option>
                </select>
                <button
                  onClick={() => handlePushSingle(t)}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold"
                >
                  <CheckSquare className="w-3.5 h-3.5" />
                  {t.saved_recommendation_id ? 'In Action Plan ✓' : 'Send to Action Plan'}
                </button>
              </div>
            </div>

            {/* Affected Files / URLs */}
            {t.affected_resources && t.affected_resources.length > 0 && (
              <div className="p-3 rounded-xl bg-zinc-950 border border-zinc-800 space-y-1.5">
                <div className="text-[10px] font-bold uppercase text-zinc-500">Exact Offending Files / Elements</div>
                <div className="space-y-1 max-h-36 overflow-y-auto">
                  {t.affected_resources.slice(0, 6).map((res, idx) => (
                    <div key={idx} className="flex items-center justify-between gap-2 font-mono text-[11px]">
                      <span className="text-zinc-300 truncate">
                        {String(res.url || res.entity || res.snippet || res.selector || 'Asset')}
                      </span>
                      <span className="text-amber-400 shrink-0">
                        {res.wasted_kb ? `${res.wasted_kb} KB` : res.wasted_ms ? `${res.wasted_ms}ms` : res.blocking_ms ? `${res.blocking_ms}ms` : ''}
                      </span>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* Step-by-Step Fix Checklist */}
            {t.fix_steps && t.fix_steps.length > 0 && (
              <div className="p-3.5 rounded-xl bg-emerald-950/20 border border-emerald-500/25 space-y-1.5">
                <div className="text-[10px] font-bold uppercase text-emerald-400">Step-by-Step Fix Guide</div>
                <ol className="list-decimal list-inside space-y-1 text-zinc-200">
                  {t.fix_steps.map((st, idx) => (
                    <li key={idx}>{st}</li>
                  ))}
                </ol>
              </div>
            )}

            {/* Ready-to-Deploy Fix Code Snippet */}
            {t.fix_code_snippet && (
              <div className="space-y-1.5">
                <div className="flex items-center justify-between">
                  <span className="text-[10px] font-bold uppercase text-zinc-400">
                    Copy-Ready Fix Code ({t.fix_code_language || 'code'})
                  </span>
                  <button
                    onClick={() => copyCode(t.fix_code_snippet!)}
                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-[11px]"
                  >
                    <Copy className="w-3 h-3" /> Copy Snippet
                  </button>
                </div>
                <pre className="p-3 rounded-xl bg-black border border-zinc-800 text-[11px] font-mono text-emerald-300 overflow-x-auto">
                  {t.fix_code_snippet}
                </pre>
              </div>
            )}
          </div>
        ))
      )}
    </div>
  );
}
