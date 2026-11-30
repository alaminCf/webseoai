'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  FileSearch,
  Sparkles,
  RefreshCw,
  CheckCircle2,
  XCircle,
  Copy,
  CheckSquare,
  FileText,
  Link2,
  Zap,
  ExternalLink,
  ArrowRight,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { COUNTRIES } from '../keywords/types';
import { InternalLinkSuggestion, OnpageSeoAudit } from './types';

/* ============================================================================
 * SECTION 3: COMPETITOR-BENCHMARKED ON-PAGE SEO GRADER & SERP OPTIMIZER
 * ============================================================================ */
export function OnPageGraderTab({
  website,
  onRefreshOverview,
  onNavigateToActionPlan,
  onNavigateToContent,
}: {
  website: Website;
  onRefreshOverview: () => void;
  onNavigateToActionPlan?: () => void;
  onNavigateToContent?: () => void;
}) {
  const toast = useToast();
  const [url, setUrl] = useState(website.target_url || `https://${website.domain}`);
  const [targetKeyword, setTargetKeyword] = useState('');
  const [country, setCountry] = useState(website.target_country || 'US');
  const [audits, setAudits] = useState<OnpageSeoAudit[]>([]);
  const [active, setActive] = useState<OnpageSeoAudit | null>(null);
  const [loading, setLoading] = useState(true);
  const [analyzing, setAnalyzing] = useState(false);

  const loadAudits = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<OnpageSeoAudit[]>(`/websites/${website.id}/tech-onpage/onpage`);
      if (res.success && res.data) {
        setAudits(res.data);
        if (res.data.length > 0 && !active) {
          setActive(res.data[0]);
        }
      }
    } finally {
      setLoading(false);
    }
  }, [website.id, active]);

  useEffect(() => {
    loadAudits();
  }, [loadAudits]);

  const handleAnalyze = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!targetKeyword.trim()) {
      toast.error('Enter the target keyword you want this page to rank for.');
      return;
    }
    setAnalyzing(true);
    try {
      const res = await api.post<OnpageSeoAudit>(`/websites/${website.id}/tech-onpage/onpage/analyze`, {
        url: url.trim() || undefined,
        target_keyword: targetKeyword.trim(),
        country,
      });
      if (res.success && res.data) {
        setActive(res.data);
        setAudits((prev) => [res.data!, ...prev.filter((a) => a.id !== res.data!.id)]);
        toast.success(`On-Page SEO Grade: ${res.data.grade} (${res.data.onpage_score}/100)!`);
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'On-Page SEO analysis failed.');
      }
    } finally {
      setAnalyzing(false);
    }
  };

  const copyText = async (text: string, label: string) => {
    try {
      await navigator.clipboard.writeText(text);
      toast.success(`${label} copied!`);
    } catch {
      toast.error('Copy failed.');
    }
  };

  const handlePushActionPlan = async (audit: OnpageSeoAudit) => {
    const res = await api.post(`/websites/${website.id}/tech-onpage/onpage/${audit.id}/push-action-plan`);
    if (res.success) {
      toast.success('On-Page SEO Optimization Plan pushed to SEO Action Plan!');
      loadAudits();
      onRefreshOverview();
      onNavigateToActionPlan?.();
    } else {
      toast.error(res.error?.message || 'Push failed.');
    }
  };

  const handleSendStudio = async (audit: OnpageSeoAudit) => {
    const res = await api.post(`/websites/${website.id}/tech-onpage/onpage/${audit.id}/send-content-studio`);
    if (res.success) {
      toast.success('Created competitor-benchmarked Content Brief in Content Studio!');
      loadAudits();
      onNavigateToContent?.();
    } else {
      toast.error(res.error?.message || 'Could not send to Content Studio.');
    }
  };

  return (
    <div className="space-y-6">
      {/* Launcher Form */}
      <form onSubmit={handleAnalyze} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <FileSearch className="w-4 h-4 text-emerald-400" />
            Competitor-Benchmarked On-Page SEO Grader &amp; SERP Optimizer
          </h3>
          <p className="text-xs text-zinc-400 mt-0.5">
            Audits any URL across 16 weighted On-Page checks, compares word depth &amp; semantic NLP terms against Top-5 SERP rivals, and generates copy-ready Title, Meta Description, H1 &amp; H2 rewrites.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-12 gap-3 text-xs">
          <div className="md:col-span-5">
            <label className="block text-[11px] text-zinc-400 mb-1">Page URL to Grade</label>
            <input
              value={url}
              onChange={(e) => setUrl(e.target.value)}
              placeholder={`https://${website.domain}/service-page`}
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div className="md:col-span-3">
            <label className="block text-[11px] text-zinc-400 mb-1">Target Keyword</label>
            <input
              value={targetKeyword}
              onChange={(e) => setTargetKeyword(e.target.value)}
              placeholder="e.g. home nursing service dhaka"
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Market</label>
            <select
              value={country}
              onChange={(e) => setCountry(e.target.value)}
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            >
              {COUNTRIES.map((c) => (
                <option key={c.code} value={c.code}>
                  {c.label}
                </option>
              ))}
            </select>
          </div>
          <div className="md:col-span-2 flex items-end">
            <button
              type="submit"
              disabled={analyzing}
              className="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold"
            >
              {analyzing ? <RefreshCw className="w-4 h-4 animate-spin" /> : <Sparkles className="w-4 h-4" />}
              {analyzing ? 'Grading...' : 'Grade Page'}
            </button>
          </div>
        </div>
      </form>

      {loading ? (
        <div className="p-8 text-center text-xs text-zinc-500">Loading On-Page audits...</div>
      ) : active ? (
        <div className="space-y-5">
          {/* Grade Summary Card */}
          <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
              <div className="flex items-center gap-4">
                <div
                  className={`w-16 h-16 rounded-2xl flex flex-col items-center justify-center border font-mono ${
                    active.onpage_score >= 80
                      ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-400'
                      : active.onpage_score >= 60
                        ? 'bg-amber-500/15 border-amber-500/40 text-amber-400'
                        : 'bg-rose-500/15 border-rose-500/40 text-rose-400'
                  }`}
                >
                  <span className="text-xl font-extrabold leading-none">{active.grade}</span>
                  <span className="text-[10px] mt-0.5">{active.onpage_score}/100</span>
                </div>
                <div>
                  <h4 className="text-sm font-bold text-zinc-100">&ldquo;{active.target_keyword}&rdquo;</h4>
                  <div className="text-xs text-zinc-400 break-all">{active.url}</div>
                  <div className="flex flex-wrap gap-3 text-[11px] text-zinc-400 mt-1">
                    <span>Words: <strong className="text-zinc-200">{active.word_count}</strong></span>
                    {active.serp_benchmark?.avg_word_count && (
                      <span>SERP Rival Avg: <strong className="text-sky-400">{active.serp_benchmark.avg_word_count} words</strong></span>
                    )}
                    <span>Keyword Density: <strong className="text-zinc-200">{active.keyword_density_pct}%</strong></span>
                    <span>Internal Links: <strong className="text-zinc-200">{active.internal_links_count}</strong></span>
                    <span>Missing Alts: <strong className={active.images_missing_alt > 0 ? 'text-rose-400' : 'text-emerald-400'}>{active.images_missing_alt}</strong></span>
                  </div>
                </div>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <button
                  onClick={() => handlePushActionPlan(active)}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
                >
                  <CheckSquare className="w-3.5 h-3.5" />
                  {active.saved_recommendation_id ? 'Update in Action Plan ✓' : 'Send to Action Plan'}
                </button>
                <button
                  onClick={() => handleSendStudio(active)}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-violet-600 hover:bg-violet-500 text-white text-xs font-bold"
                >
                  <FileText className="w-3.5 h-3.5" />
                  Content Studio Brief
                </button>
              </div>
            </div>

            {/* Ready-to-Use Optimized Rewrites */}
            {active.recommended_rewrites && (
              <div className="p-4 rounded-xl bg-emerald-950/20 border border-emerald-500/25 space-y-2.5 text-xs">
                <div className="text-[11px] font-bold uppercase text-emerald-400">
                  Copy-Ready Optimized On-Page Rewrites
                </div>
                {active.recommended_rewrites.recommended_title && (
                  <div className="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-zinc-950 border border-zinc-800">
                    <div className="truncate">
                      <span className="text-[10px] text-zinc-500 block">RECOMMENDED &lt;TITLE&gt;</span>
                      <span className="font-mono text-zinc-100">{active.recommended_rewrites.recommended_title}</span>
                    </div>
                    <button
                      onClick={() => copyText(active.recommended_rewrites!.recommended_title!, 'Recommended Title')}
                      className="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded bg-zinc-800 hover:bg-zinc-700 text-[10px] text-zinc-200"
                    >
                      <Copy className="w-3 h-3" /> Copy
                    </button>
                  </div>
                )}
                {active.recommended_rewrites.recommended_meta_description && (
                  <div className="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-zinc-950 border border-zinc-800">
                    <div>
                      <span className="text-[10px] text-zinc-500 block">RECOMMENDED &lt;META DESCRIPTION&gt;</span>
                      <span className="text-zinc-200">{active.recommended_rewrites.recommended_meta_description}</span>
                    </div>
                    <button
                      onClick={() => copyText(active.recommended_rewrites!.recommended_meta_description!, 'Meta Description')}
                      className="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded bg-zinc-800 hover:bg-zinc-700 text-[10px] text-zinc-200"
                    >
                      <Copy className="w-3 h-3" /> Copy
                    </button>
                  </div>
                )}
                {active.recommended_rewrites.recommended_h1 && (
                  <div className="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-zinc-950 border border-zinc-800">
                    <div>
                      <span className="text-[10px] text-zinc-500 block">RECOMMENDED &lt;H1&gt;</span>
                      <span className="font-semibold text-zinc-100">{active.recommended_rewrites.recommended_h1}</span>
                    </div>
                    <button
                      onClick={() => copyText(active.recommended_rewrites!.recommended_h1!, 'Recommended H1')}
                      className="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded bg-zinc-800 hover:bg-zinc-700 text-[10px] text-zinc-200"
                    >
                      <Copy className="w-3 h-3" /> Copy
                    </button>
                  </div>
                )}
                {active.recommended_rewrites.suggested_h2s && active.recommended_rewrites.suggested_h2s.length > 0 && (
                  <div className="pt-1">
                    <span className="text-[10px] text-zinc-400 uppercase font-bold">Suggested &lt;H2&gt; Sections</span>
                    <div className="flex flex-wrap gap-1.5 mt-1">
                      {active.recommended_rewrites.suggested_h2s.map((h2, idx) => (
                        <span key={idx} className="px-2.5 py-1 rounded-lg bg-zinc-900 border border-zinc-800 text-[11px] text-zinc-200">
                          H2: {h2}
                        </span>
                      ))}
                    </div>
                  </div>
                )}
              </div>
            )}

            {/* Missing Semantic / NLP Terms From Top SERP Competitors */}
            {active.missing_semantic_terms && active.missing_semantic_terms.length > 0 && (
              <div className="p-4 rounded-xl bg-sky-950/20 border border-sky-500/25 space-y-2">
                <div className="text-[11px] font-bold uppercase text-sky-400">
                  Missing Semantic / NLP Terms Used by Top-Ranking SERP Competitors
                </div>
                <div className="flex flex-wrap gap-2">
                  {active.missing_semantic_terms.map((t, idx) => (
                    <span
                      key={idx}
                      className="px-2.5 py-1 rounded-lg bg-zinc-950 border border-sky-500/30 text-xs text-sky-200"
                    >
                      {t.term}{' '}
                      <span className="text-[10px] text-zinc-400">
                        ({t.used_by_rivals}/{t.total_rivals} rivals)
                      </span>
                    </span>
                  ))}
                </div>
              </div>
            )}
          </div>

          {/* 16-Point On-Page SEO Checklist */}
          <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-3">
            <h4 className="text-xs font-bold uppercase text-zinc-300">16-Point Weighted On-Page SEO Audit</h4>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
              {(active.checklist || []).map((c) => (
                <div
                  key={c.key}
                  className={`p-3 rounded-xl border space-y-1 ${
                    c.passed
                      ? 'bg-emerald-950/15 border-emerald-500/25'
                      : 'bg-rose-950/15 border-rose-500/25'
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-semibold text-zinc-100">{c.label}</span>
                    {c.passed ? (
                      <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0" />
                    ) : (
                      <XCircle className="w-4 h-4 text-rose-400 shrink-0" />
                    )}
                  </div>
                  <p className="text-[11px] text-zinc-400">{c.guidance}</p>
                </div>
              ))}
            </div>
          </div>

          {/* SERP Competitors Benchmarked */}
          {active.serp_benchmark?.competitors && active.serp_benchmark.competitors.length > 0 && (
            <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden">
              <div className="px-5 py-3 border-b border-zinc-800 text-xs font-bold uppercase text-zinc-300">
                Top SERP Competitors Benchmarked ({active.serp_benchmark.competitors.length})
              </div>
              <div className="overflow-x-auto">
                <table className="w-full text-xs">
                  <thead className="bg-zinc-950/70 text-zinc-400 border-b border-zinc-800">
                    <tr>
                      <th className="text-left px-4 py-2.5">Rank</th>
                      <th className="text-left px-3 py-2.5">SERP Competitor</th>
                      <th className="text-right px-3 py-2.5">Word Count</th>
                      <th className="text-right px-3 py-2.5">H2 Count</th>
                      <th className="text-left px-4 py-2.5">Schema Types</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-zinc-800/60">
                    {active.serp_benchmark.competitors.map((c, idx) => (
                      <tr key={idx} className="hover:bg-zinc-800/30">
                        <td className="px-4 py-2.5 font-mono font-bold text-emerald-400">#{c.position}</td>
                        <td className="px-3 py-2.5">
                          <a href={c.url} target="_blank" rel="noreferrer" className="font-semibold text-zinc-100 hover:text-emerald-400 inline-flex items-center gap-1">
                            {c.title || c.domain} <ExternalLink className="w-3 h-3" />
                          </a>
                          <div className="text-[10px] text-zinc-500">{c.domain}</div>
                        </td>
                        <td className="px-3 py-2.5 text-right font-mono text-zinc-200">
                          {c.word_count !== null ? c.word_count.toLocaleString() : '—'}
                        </td>
                        <td className="px-3 py-2.5 text-right font-mono text-zinc-200">
                          {c.h2_count !== null ? c.h2_count : '—'}
                        </td>
                        <td className="px-4 py-2.5 text-[11px] text-zinc-400">
                          {c.schema_types?.length ? c.schema_types.slice(0, 3).join(', ') : 'None'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {/* History Strip */}
          {audits.length > 1 && (
            <div className="flex flex-wrap gap-2">
              {audits.slice(0, 8).map((a) => (
                <button
                  key={a.id}
                  onClick={() => setActive(a)}
                  className={`px-3 py-1.5 rounded-xl text-xs border ${
                    active.id === a.id
                      ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                      : 'bg-zinc-900 text-zinc-400 border-zinc-800'
                  }`}
                >
                  {a.target_keyword} ({a.grade})
                </button>
              ))}
            </div>
          )}
        </div>
      ) : (
        <div className="p-10 text-center text-xs text-zinc-400 bg-zinc-900/50 border border-zinc-800 rounded-2xl">
          Enter any page URL + target keyword above to grade On-Page SEO against Top-5 Google SERP competitors.
        </div>
      )}
    </div>
  );
}

/* ============================================================================
 * SECTION 4: AI INTERNAL LINKING OPTIMIZER
 * ============================================================================ */
export function InternalLinksTab({
  website,
  onRefreshOverview,
  onNavigateToActionPlan,
}: {
  website: Website;
  onRefreshOverview: () => void;
  onNavigateToActionPlan?: () => void;
}) {
  const toast = useToast();
  const [items, setItems] = useState<InternalLinkSuggestion[]>([]);
  const [loading, setLoading] = useState(true);
  const [scanning, setScanning] = useState(false);
  const [pushingAll, setPushingAll] = useState(false);

  const loadLinks = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{ items: InternalLinkSuggestion[] }>(`/websites/${website.id}/tech-onpage/internal-links`);
      if (res.success && res.data) {
        setItems(res.data.items);
      }
    } finally {
      setLoading(false);
    }
  }, [website.id]);

  useEffect(() => {
    loadLinks();
  }, [loadLinks]);

  const handleScan = async () => {
    setScanning(true);
    try {
      const res = await api.post<{
        crawled_pages_analyzed: number;
        orphan_pages_found: number;
        suggestions_generated: number;
        notice?: string;
        items: InternalLinkSuggestion[];
      }>(`/websites/${website.id}/tech-onpage/internal-links/scan`);
      if (res.success && res.data) {
        setItems(res.data.items);
        if (res.data.notice) {
          toast.info(res.data.notice);
        } else {
          toast.success(
            `Analyzed ${res.data.crawled_pages_analyzed} crawled pages (${res.data.orphan_pages_found} orphan pages) → generated ${res.data.suggestions_generated} internal link suggestions!`
          );
        }
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Internal link scan failed.');
      }
    } finally {
      setScanning(false);
    }
  };

  const handleStatus = async (id: number, status: string) => {
    const res = await api.patch(`/websites/${website.id}/tech-onpage/internal-links/${id}`, { status });
    if (res.success) {
      toast.info(`Internal link suggestion marked ${status}.`);
      loadLinks();
      onRefreshOverview();
    }
  };

  const handlePushOne = async (s: InternalLinkSuggestion) => {
    const res = await api.post(`/websites/${website.id}/tech-onpage/internal-links/${s.id}/push-action-plan`);
    if (res.success) {
      toast.success('Internal link task pushed to SEO Action Plan!');
      loadLinks();
      onRefreshOverview();
      onNavigateToActionPlan?.();
    }
  };

  const handlePushAll = async () => {
    setPushingAll(true);
    try {
      const res = await api.post<{ pushed_count: number }>(`/websites/${website.id}/tech-onpage/internal-links/push-all-action-plan`);
      if (res.success && res.data) {
        toast.success(`Pushed ${res.data.pushed_count} internal link tasks to SEO Action Plan!`);
        loadLinks();
        onRefreshOverview();
        if (res.data.pushed_count > 0) onNavigateToActionPlan?.();
      }
    } finally {
      setPushingAll(false);
    }
  };

  const unpushedOpen = items.filter((i) => i.status === 'open' && !i.saved_recommendation_id).length;

  return (
    <div className="space-y-5">
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <Link2 className="w-4 h-4 text-emerald-400" />
            AI Internal Linking Optimizer &amp; Orphan Page Rescue
          </h3>
          <p className="text-xs text-zinc-400 mt-0.5">
            Analyzes your crawled site graph to find orphan &amp; under-linked pages and recommends exact Source Page → Target Page links with optimized anchor text.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {unpushedOpen > 0 && (
            <button
              onClick={handlePushAll}
              disabled={pushingAll}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-zinc-100 text-xs font-semibold"
            >
              <Zap className="w-3.5 h-3.5 text-amber-400" />
              {pushingAll ? 'Pushing...' : `Push ${unpushedOpen} to Action Plan`}
            </button>
          )}
          <button
            onClick={handleScan}
            disabled={scanning}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold"
          >
            {scanning ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <Sparkles className="w-3.5 h-3.5" />}
            {scanning ? 'Scanning Link Graph...' : 'Scan Crawled Pages for Link Opps'}
          </button>
        </div>
      </div>

      {loading ? (
        <div className="p-8 text-center text-xs text-zinc-500">Loading internal link suggestions...</div>
      ) : items.length === 0 ? (
        <div className="p-10 text-center text-xs text-zinc-400 bg-zinc-900/50 border border-zinc-800 rounded-2xl">
          Click &ldquo;Scan Crawled Pages for Link Opps&rdquo; to analyze your internal link graph. (Make sure you have run at least one Site Audit crawl first.)
        </div>
      ) : (
        <div className="space-y-3">
          {items.map((s) => (
            <div key={s.id} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-3 text-xs">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                  <span
                    className={`px-2 py-0.5 rounded font-bold text-[10px] ${
                      s.priority === 'P1'
                        ? 'bg-rose-500/15 text-rose-400 border border-rose-500/30'
                        : 'bg-sky-500/15 text-sky-400 border border-sky-500/30'
                    }`}
                  >
                    {s.priority}
                  </span>
                  <span className="text-[11px] text-zinc-400">
                    Relevance: <strong className="text-emerald-400">{s.relevance_score}%</strong>
                  </span>
                  <span className="text-[11px] text-zinc-400">
                    Target In-Links: <strong className={s.target_in_degree === 0 ? 'text-rose-400' : 'text-zinc-200'}>{s.target_in_degree}</strong>
                  </span>
                </div>
                <div className="flex items-center gap-2">
                  <select
                    value={s.status}
                    onChange={(e) => handleStatus(s.id, e.target.value)}
                    className="px-2.5 py-1 rounded-lg bg-zinc-950 border border-zinc-700 text-xs text-zinc-200"
                  >
                    <option value="open">Open</option>
                    <option value="applied">Applied</option>
                    <option value="dismissed">Dismissed</option>
                  </select>
                  <button
                    onClick={() => handlePushOne(s)}
                    className="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-semibold"
                  >
                    <CheckSquare className="w-3 h-3" />
                    {s.saved_recommendation_id ? 'In Action Plan ✓' : 'Action Plan'}
                  </button>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-11 gap-2 items-center bg-zinc-950/80 border border-zinc-800 rounded-xl p-3">
                <div className="md:col-span-4 truncate">
                  <div className="text-[10px] text-zinc-500 uppercase">Add Link On (Source Page)</div>
                  <div className="font-semibold text-zinc-200 truncate">{s.source_title || s.source_url}</div>
                  <div className="text-[10px] text-zinc-500 truncate">{s.source_url}</div>
                </div>
                <div className="md:col-span-3 text-center">
                  <div className="text-[10px] text-emerald-400 uppercase font-bold">Anchor Text</div>
                  <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-semibold mt-0.5">
                    <span>&ldquo;{s.suggested_anchor}&rdquo;</span>
                    <ArrowRight className="w-3 h-3" />
                  </div>
                </div>
                <div className="md:col-span-4 truncate">
                  <div className="text-[10px] text-zinc-500 uppercase">Point To (Target Page)</div>
                  <div className="font-semibold text-zinc-100 truncate">{s.target_title || s.target_url}</div>
                  <div className="text-[10px] text-sky-400 truncate">{s.target_url}</div>
                </div>
              </div>

              <div className="text-[11px] text-zinc-400">{s.reason}</div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
