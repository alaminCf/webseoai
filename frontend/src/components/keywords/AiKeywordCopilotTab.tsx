'use client';

import React, { useState, useEffect } from 'react';
import {
  Sparkles,
  Brain,
  Rocket,
  Layers,
  Target,
  Crosshair,
  FileText,
  CheckSquare,
  RefreshCw,
  HelpCircle,
  MapPin,
  Scale,
  Zap,
  DollarSign,
  ArrowRight,
  CheckCircle2,
  Bookmark,
  BookmarkCheck,
  Wand2,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import {
  KiOverviewData,
  COUNTRIES,
  LANGUAGES,
  INTENT_STYLES,
  formatNullableNumber,
} from './types';

interface AiKeywordPick {
  id: number;
  keyword: string;
  search_intent: string;
  funnel_stage: 'BOFU' | 'MOFU' | 'TOFU' | string;
  page_type: string;
  ai_rationale: string;
  suggested_title: string;
  opportunity_score: number;
  opportunity_category?: string | null;
  search_volume: number | null;
  keyword_difficulty: number | null;
  current_position: number | null;
  gsc_impressions: number | null;
  word_count?: number;
  is_long_tail?: boolean;
  question_category?: string | null;
  is_saved?: boolean;
  data_source?: string;
}

interface AiAutoResearchResult {
  ai_engine: string;
  preset: string;
  country: string;
  language: string;
  niche_summary: string;
  seed_topics: string[];
  discovered_count: number;
  new_keywords: number;
  updated_keywords: number;
  clusters_created: number;
  providers_used: string[];
  funnel_breakdown: { BOFU: number; MOFU: number; TOFU: number };
  top_ai_picks: AiKeywordPick[];
  generated_at: string;
}

interface AiKeywordCopilotTabProps {
  website: Website;
  overview: KiOverviewData | null;
  loadingOverview: boolean;
  onRefreshOverview: () => void;
  onSwitchSection: (sec: string) => void;
  onOpenBlueprint: (keywordId: number, keywordLabel: string) => void;
  onNavigateToContent?: () => void;
  onNavigateToActionPlan?: () => void;
  onCheckLiveRank?: (keyword: string) => void;
}

const AI_PRESETS = [
  { id: 'full_niche', label: 'Full Niche AI Scan', icon: Sparkles, desc: 'Balanced buyer, commercial & blog mix' },
  { id: 'buyer_intent', label: 'High-Intent Buyer (BOFU)', icon: DollarSign, desc: 'Pricing, hire, service & ready-to-buy' },
  { id: 'quick_wins', label: 'Quick-Win Long-Tail', icon: Zap, desc: 'Low-competition 3-6 word wins' },
  { id: 'questions_paa', label: 'PAA & Blog Questions', icon: HelpCircle, desc: 'Featured Snippet & FAQ topics' },
  { id: 'comparison_vs', label: 'Best / Comparison ("vs")', icon: Scale, desc: 'Alternatives, reviews & comparisons' },
  { id: 'local_city', label: 'Local City SEO', icon: MapPin, desc: 'Geo-targeted commercial demand' },
];

const PIPELINE_STEPS = [
  'Reading website niche, crawled pages & GSC search signals...',
  'Running AI semantic & buyer-intent keyword expansion...',
  'Enriching with Google Autocomplete, SERP & competitor gaps...',
  'Scoring opportunities & auto-clustering into Topic Silos...',
];

export function AiKeywordCopilotTab({
  website,
  overview,
  loadingOverview,
  onRefreshOverview,
  onSwitchSection,
  onOpenBlueprint,
  onNavigateToContent,
  onNavigateToActionPlan,
  onCheckLiveRank,
}: AiKeywordCopilotTabProps) {
  const toast = useToast();

  const [preset, setPreset] = useState<string>('full_niche');
  const [promptText, setPromptText] = useState<string>('');
  const [country, setCountry] = useState<string>(website.target_country || 'US');
  const [language, setLanguage] = useState<string>(website.preferred_language || 'en');
  const [autoCluster, setAutoCluster] = useState<boolean>(true);
  const [running, setRunning] = useState<boolean>(false);
  const [stepIdx, setStepIdx] = useState<number>(0);

  const [result, setResult] = useState<AiAutoResearchResult | null>(null);
  const [funnelFilter, setFunnelFilter] = useState<'ALL' | 'BOFU' | 'MOFU' | 'TOFU'>('ALL');
  const [intentFilter, setIntentFilter] = useState<string>('all');
  const [savingId, setSavingId] = useState<number | null>(null);

  useEffect(() => {
    setCountry(website.target_country || 'US');
    setLanguage(website.preferred_language || 'en');
    setResult(null);
  }, [website.id, website.target_country, website.preferred_language]);

  useEffect(() => {
    if (!running) {
      setStepIdx(0);
      return;
    }
    const timer = setInterval(() => {
      setStepIdx((prev) => (prev < PIPELINE_STEPS.length - 1 ? prev + 1 : prev));
    }, 2200);
    return () => clearInterval(timer);
  }, [running]);

  const handleRunAiResearch = async (overridePreset?: string) => {
    const activePreset = overridePreset || preset;
    if (overridePreset) setPreset(overridePreset);
    setRunning(true);
    try {
      const res = await api.post<AiAutoResearchResult>(
        `/websites/${website.id}/keyword-intelligence/ai/auto-research`,
        {
          preset: activePreset,
          prompt: promptText.trim() || undefined,
          country,
          language,
          auto_cluster: autoCluster,
        }
      );

      if (res.success && res.data) {
        setResult(res.data);
        setFunnelFilter('ALL');
        setIntentFilter('all');
        toast.success(
          `AI discovered ${res.data.discovered_count} keywords (${res.data.new_keywords} new) & built ${res.data.clusters_created} topic clusters!`
        );
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'AI Keyword Research failed.');
      }
    } finally {
      setRunning(false);
    }
  };

  const handleToggleSave = async (kwId: number, currentSaved?: boolean) => {
    setSavingId(kwId);
    try {
      const res = await api.patch(`/websites/${website.id}/keyword-intelligence/keywords/${kwId}`, {
        is_saved: !currentSaved,
      });
      if (res.success) {
        setResult((prev) =>
          prev
            ? {
                ...prev,
                top_ai_picks: prev.top_ai_picks.map((k) =>
                  k.id === kwId ? { ...k, is_saved: !currentSaved } : k
                ),
              }
            : prev
        );
        onRefreshOverview();
      }
    } finally {
      setSavingId(null);
    }
  };

  const handleQuickSendContent = async (kwId: number) => {
    const res = await api.post(`/websites/${website.id}/keyword-intelligence/keywords/${kwId}/send-content-studio`, {});
    if (res.success) {
      toast.success('Keyword sent to Content Studio — ready to write & design banner!');
      onNavigateToContent?.();
    } else {
      toast.error(res.error?.message || 'Failed to send to Content Studio.');
    }
  };

  const handleQuickActionPlan = async (kwId: number) => {
    const res = await api.post(`/websites/${website.id}/keyword-intelligence/keywords/${kwId}/send-action-plan`, {});
    if (res.success) {
      toast.success('Keyword added to SEO Action Plan!');
      onNavigateToActionPlan?.();
    } else {
      toast.error(res.error?.message || 'Failed to add to Action Plan.');
    }
  };

  // Fallback display picks from persisted top_opportunities before user clicks Run
  const displayedPicks: AiKeywordPick[] = result
    ? result.top_ai_picks
    : (overview?.top_opportunities || []).map((k) => ({
        id: k.id,
        keyword: k.keyword,
        search_intent: k.search_intent || 'informational',
        funnel_stage:
          k.search_intent === 'transactional'
            ? 'BOFU'
            : k.search_intent === 'commercial'
              ? 'MOFU'
              : 'TOFU',
        page_type: k.question_category ? 'SEO Blog & FAQ' : k.search_intent === 'transactional' ? 'Landing Page' : 'SEO Guide',
        ai_rationale: k.opportunity_reason || 'High-opportunity keyword tracked in workspace.',
        suggested_title: k.keyword.replace(/\b\w/g, (l) => l.toUpperCase()),
        opportunity_score: k.opportunity_score || 0,
        opportunity_category: k.opportunity_category,
        search_volume: k.search_volume,
        keyword_difficulty: k.keyword_difficulty,
        current_position: k.current_position,
        gsc_impressions: k.gsc_impressions,
        is_saved: k.is_saved,
        data_source: k.data_source,
      }));

  const filteredPicks = displayedPicks.filter((p) => {
    if (funnelFilter !== 'ALL' && p.funnel_stage !== funnelFilter) return false;
    if (intentFilter !== 'all' && p.search_intent !== intentFilter) return false;
    return true;
  });

  const m = overview?.metrics;
  const funnelCounts = result?.funnel_breakdown || {
    BOFU: overview?.intent_breakdown?.transactional || 0,
    MOFU: overview?.intent_breakdown?.commercial || 0,
    TOFU: (overview?.intent_breakdown?.informational || 0) + (overview?.intent_breakdown?.navigational || 0),
  };
  const totalFunnel = Math.max(1, funnelCounts.BOFU + funnelCounts.MOFU + funnelCounts.TOFU);

  return (
    <div className="space-y-6">
      {/* HERO AI KEYWORD RESEARCH COMMAND CENTER */}
      <div className="relative overflow-hidden rounded-2xl border border-emerald-500/35 bg-gradient-to-br from-emerald-950/40 via-zinc-950 to-cyan-950/25 p-6 shadow-xl space-y-5">
        <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <div>
            <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-500/15 border border-emerald-500/35 text-[10px] font-extrabold uppercase tracking-wider text-emerald-300 mb-2">
              <Brain className="w-3.5 h-3.5" />
              <span>Autonomous AI Keyword Research Studio</span>
            </div>
            <h2 className="text-xl sm:text-2xl font-extrabold text-zinc-100 tracking-tight">
              Discover High-Converting Keywords for <span className="text-emerald-400">{website.domain}</span>
            </h2>
            <p className="text-xs text-zinc-400 mt-1 max-w-2xl">
              Ask AI in plain language or pick a strategy preset. AI analyzes your website&apos;s real niche, crawled pages, GSC queries, live Google Autocomplete &amp; SERPs — then scores buyer intent, clusters Topic Silos, and builds 1-click Content Blueprints.
            </p>
          </div>

          <button
            type="button"
            disabled={running}
            onClick={() => handleRunAiResearch('full_niche')}
            className="shrink-0 inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-zinc-950 text-xs font-extrabold shadow-lg shadow-emerald-500/25 transition"
          >
            {running ? <RefreshCw className="w-4 h-4 animate-spin" /> : <Rocket className="w-4 h-4" />}
            <span>{running ? 'AI Researching...' : '1-Click Auto-Research Site'}</span>
          </button>
        </div>

        {/* AI Prompt Input Bar + Controls */}
        <form
          onSubmit={(e) => {
            e.preventDefault();
            handleRunAiResearch();
          }}
          className="space-y-3"
        >
          <div className="flex flex-col md:flex-row gap-2.5">
            <div className="relative flex-1">
              <Wand2 className="w-4 h-4 text-emerald-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={promptText}
                onChange={(e) => setPromptText(e.target.value)}
                placeholder={`Ask AI anything (e.g. "High-converting service keywords for ${website.name} in ${country}" or leave blank for full niche scan)...`}
                className="w-full pl-10 pr-4 py-3 rounded-xl bg-zinc-950/90 border border-zinc-700 focus:border-emerald-500 focus:outline-none text-xs sm:text-sm text-zinc-100"
              />
            </div>

            <div className="flex items-center gap-2">
              <select
                value={country}
                onChange={(e) => setCountry(e.target.value)}
                className="px-3 py-3 rounded-xl bg-zinc-950 border border-zinc-800 text-xs font-semibold text-zinc-200"
              >
                {COUNTRIES.map((c) => (
                  <option key={c.code} value={c.code}>
                    {c.label}
                  </option>
                ))}
              </select>
              <select
                value={language}
                onChange={(e) => setLanguage(e.target.value)}
                className="px-3 py-3 rounded-xl bg-zinc-950 border border-zinc-800 text-xs font-semibold text-zinc-200"
              >
                {LANGUAGES.map((l) => (
                  <option key={l.code} value={l.code}>
                    {l.label}
                  </option>
                ))}
              </select>
              <button
                type="submit"
                disabled={running}
                className="px-5 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold inline-flex items-center gap-1.5 shrink-0 transition"
              >
                <Sparkles className="w-3.5 h-3.5" />
                <span>{running ? 'Running...' : 'Ask AI'}</span>
              </button>
            </div>
          </div>

          {/* 6 AI Strategy Preset Chips + Auto-Cluster Toggle */}
          <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
            <div className="flex flex-wrap items-center gap-1.5">
              {AI_PRESETS.map((p) => {
                const Icon = p.icon;
                const active = preset === p.id;
                return (
                  <button
                    key={p.id}
                    type="button"
                    disabled={running}
                    onClick={() => handleRunAiResearch(p.id)}
                    title={p.desc}
                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-semibold border transition ${
                      active
                        ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50'
                        : 'bg-zinc-900/70 text-zinc-300 border-zinc-800 hover:border-emerald-500/40 hover:text-emerald-300'
                    }`}
                  >
                    <Icon className="w-3 h-3" />
                    <span>{p.label}</span>
                  </button>
                );
              })}
            </div>

            <label className="inline-flex items-center gap-2 text-[11px] text-zinc-400 cursor-pointer select-none">
              <input
                type="checkbox"
                checked={autoCluster}
                onChange={(e) => setAutoCluster(e.target.checked)}
                className="rounded border-zinc-700 bg-zinc-950 text-emerald-500"
              />
              <span>Auto-cluster into Topic Silos</span>
            </label>
          </div>
        </form>

        {/* Animated Multi-Stage AI Pipeline Progress */}
        {running && (
          <div className="p-4 rounded-xl bg-zinc-950/90 border border-emerald-500/35 space-y-2.5">
            <div className="flex items-center justify-between text-xs">
              <span className="font-bold text-emerald-300 flex items-center gap-2">
                <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                {PIPELINE_STEPS[stepIdx]}
              </span>
              <span className="font-mono text-[11px] text-zinc-400">
                Step {stepIdx + 1} / {PIPELINE_STEPS.length}
              </span>
            </div>
            <div className="w-full h-1.5 rounded-full bg-zinc-900 overflow-hidden">
              <div
                className="h-full bg-gradient-to-r from-emerald-500 to-cyan-400 transition-all duration-700"
                style={{ width: `${Math.round(((stepIdx + 1) / PIPELINE_STEPS.length) * 100)}%` }}
              />
            </div>
          </div>
        )}
      </div>

      {/* AI Niche Summary Banner (after AI run) */}
      {result && (
        <div className="p-5 rounded-2xl bg-zinc-950 border border-emerald-500/30 space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2 text-xs font-bold text-emerald-400 uppercase tracking-wider">
              <CheckCircle2 className="w-4 h-4" />
              <span>AI Niche Analysis &amp; Research Complete</span>
            </div>
            <div className="flex flex-wrap items-center gap-1.5 text-[10px] font-mono">
              <span className="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                +{result.discovered_count} Keywords
              </span>
              <span className="px-2 py-0.5 rounded bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                {result.clusters_created} Topic Clusters
              </span>
              <span className="px-2 py-0.5 rounded bg-zinc-900 text-zinc-300 border border-zinc-800">
                Sources: {result.providers_used.join(', ')}
              </span>
            </div>
          </div>
          <p className="text-xs sm:text-sm text-zinc-200 leading-relaxed">{result.niche_summary}</p>
          {result.seed_topics.length > 0 && (
            <div className="flex flex-wrap items-center gap-1.5 pt-1">
              <span className="text-[10px] uppercase font-bold text-zinc-500 mr-1">Core Pillars:</span>
              {result.seed_topics.map((st) => (
                <span
                  key={st}
                  className="px-2.5 py-0.5 rounded-full bg-zinc-900 border border-zinc-800 text-[11px] font-semibold text-zinc-200"
                >
                  {st}
                </span>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Executive KPI + Visual Buyer Funnel Bar */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div className="lg:col-span-7 grid grid-cols-2 sm:grid-cols-4 gap-3">
          <button
            type="button"
            onClick={() => onSwitchSection('explorer')}
            className="text-left p-4 rounded-2xl bg-zinc-950 border border-zinc-800 hover:border-emerald-500/40 transition"
          >
            <div className="text-[10px] uppercase text-zinc-400 font-semibold">Total Keywords</div>
            <div className="text-2xl font-extrabold font-mono text-zinc-100 mt-1">
              {m?.total_researched_keywords ?? 0}
            </div>
            <div className="text-[10px] text-emerald-400 mt-0.5">
              +{m?.new_keyword_opportunities_7d ?? 0} this week
            </div>
          </button>

          <button
            type="button"
            onClick={() => onSwitchSection('opportunities')}
            className="text-left p-4 rounded-2xl bg-zinc-950 border border-zinc-800 hover:border-emerald-500/40 transition"
          >
            <div className="text-[10px] uppercase text-zinc-400 font-semibold">High Opportunity</div>
            <div className="text-2xl font-extrabold font-mono text-emerald-400 mt-1">
              {m?.high_opportunity_keywords ?? 0}
            </div>
            <div className="text-[10px] text-zinc-400 mt-0.5">{m?.total_saved_keywords ?? 0} saved</div>
          </button>

          <button
            type="button"
            onClick={() => onSwitchSection('clustering')}
            className="text-left p-4 rounded-2xl bg-zinc-950 border border-zinc-800 hover:border-emerald-500/40 transition"
          >
            <div className="text-[10px] uppercase text-zinc-400 font-semibold">Topic Clusters</div>
            <div className="text-2xl font-extrabold font-mono text-cyan-400 mt-1">
              {m?.total_clusters ?? 0}
            </div>
            <div className="text-[10px] text-zinc-400 mt-0.5">Pillar silos</div>
          </button>

          <button
            type="button"
            onClick={() => onSwitchSection('explorer')}
            className="text-left p-4 rounded-2xl bg-zinc-950 border border-zinc-800 hover:border-emerald-500/40 transition"
          >
            <div className="text-[10px] uppercase text-zinc-400 font-semibold">Questions &amp; Long-Tail</div>
            <div className="text-2xl font-extrabold font-mono text-purple-400 mt-1">
              {(m?.question_keywords_count ?? 0) + (m?.long_tail_keywords_count ?? 0)}
            </div>
            <div className="text-[10px] text-zinc-400 mt-0.5">
              {m?.question_keywords_count ?? 0} Qs • {m?.long_tail_keywords_count ?? 0} LT
            </div>
          </button>
        </div>

        {/* Visual Buyer Funnel Mix */}
        <div className="lg:col-span-5 p-4 rounded-2xl bg-zinc-950 border border-zinc-800 space-y-3">
          <div className="flex items-center justify-between">
            <span className="text-[11px] font-bold uppercase tracking-wider text-zinc-300 flex items-center gap-1.5">
              <Target className="w-3.5 h-3.5 text-emerald-400" />
              AI Buyer Funnel Distribution
            </span>
            <button
              type="button"
              onClick={onRefreshOverview}
              disabled={loadingOverview}
              className="text-[11px] text-zinc-400 hover:text-emerald-400"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loadingOverview ? 'animate-spin' : ''}`} />
            </button>
          </div>

          <div className="h-3 rounded-full bg-zinc-900 overflow-hidden flex">
            <div
              className="bg-emerald-500 h-full transition-all"
              style={{ width: `${Math.round((funnelCounts.BOFU / totalFunnel) * 100)}%` }}
              title={`BOFU (Buyers): ${funnelCounts.BOFU}`}
            />
            <div
              className="bg-amber-400 h-full transition-all"
              style={{ width: `${Math.round((funnelCounts.MOFU / totalFunnel) * 100)}%` }}
              title={`MOFU (Commercial): ${funnelCounts.MOFU}`}
            />
            <div
              className="bg-sky-400 h-full transition-all"
              style={{ width: `${Math.round((funnelCounts.TOFU / totalFunnel) * 100)}%` }}
              title={`TOFU (Awareness): ${funnelCounts.TOFU}`}
            />
          </div>

          <div className="grid grid-cols-3 gap-2 text-center text-[11px]">
            <div className="p-2 rounded-xl bg-emerald-500/10 border border-emerald-500/25">
              <div className="font-extrabold font-mono text-emerald-300">{funnelCounts.BOFU}</div>
              <div className="text-[10px] text-zinc-400">BOFU Buyers</div>
            </div>
            <div className="p-2 rounded-xl bg-amber-500/10 border border-amber-500/25">
              <div className="font-extrabold font-mono text-amber-300">{funnelCounts.MOFU}</div>
              <div className="text-[10px] text-zinc-400">MOFU Compare</div>
            </div>
            <div className="p-2 rounded-xl bg-sky-500/10 border border-sky-500/25">
              <div className="font-extrabold font-mono text-sky-300">{funnelCounts.TOFU}</div>
              <div className="text-[10px] text-zinc-400">TOFU Guides</div>
            </div>
          </div>
        </div>
      </div>

      {/* AI TOP KEYWORD PICKS & 1-CLICK EXECUTION TABLE */}
      <div className="rounded-2xl bg-zinc-950 border border-zinc-800 overflow-hidden">
        <div className="px-5 py-4 border-b border-zinc-800 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 className="text-sm font-extrabold text-zinc-100 flex items-center gap-2">
              <Sparkles className="w-4 h-4 text-emerald-400" />
              {result ? `AI-Researched Keyword Picks (${filteredPicks.length})` : `Top Workspace Keyword Opportunities (${filteredPicks.length})`}
            </h3>
            <p className="text-[11px] text-zinc-400 mt-0.5">
              Click <strong>AI Blueprint</strong> on any keyword for an instant SEO Title, Meta Description, H2 Outline, Semantic Entities &amp; PAA FAQs.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2 text-xs">
            <div className="inline-flex p-0.5 rounded-xl bg-zinc-900 border border-zinc-800">
              {(['ALL', 'BOFU', 'MOFU', 'TOFU'] as const).map((f) => (
                <button
                  key={f}
                  type="button"
                  onClick={() => setFunnelFilter(f)}
                  className={`px-2.5 py-1 rounded-lg text-[11px] font-bold transition ${
                    funnelFilter === f
                      ? 'bg-emerald-500 text-zinc-950'
                      : 'text-zinc-400 hover:text-zinc-200'
                  }`}
                >
                  {f}
                </button>
              ))}
            </div>

            <select
              value={intentFilter}
              onChange={(e) => setIntentFilter(e.target.value)}
              className="px-2.5 py-1.5 rounded-xl bg-zinc-900 border border-zinc-800 text-[11px] text-zinc-200"
            >
              <option value="all">All Intents</option>
              <option value="transactional">Transactional</option>
              <option value="commercial">Commercial</option>
              <option value="informational">Informational</option>
              <option value="navigational">Navigational</option>
            </select>

            <button
              type="button"
              onClick={() => onSwitchSection('explorer')}
              className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-[11px] font-semibold text-emerald-400"
            >
              <span>Full Explorer</span>
              <ArrowRight className="w-3 h-3" />
            </button>
          </div>
        </div>

        {filteredPicks.length === 0 ? (
          <div className="p-12 text-center space-y-3">
            <Brain className="w-9 h-9 text-emerald-400/70 mx-auto" />
            <div className="text-sm font-bold text-zinc-200">Ready for AI Keyword Discovery</div>
            <p className="text-xs text-zinc-400 max-w-md mx-auto">
              Click <strong>1-Click Auto-Research Site</strong> above — AI will analyze {website.domain}, uncover buyer-intent &amp; long-tail keywords, enrich them with Google Autocomplete &amp; GSC, and cluster them automatically.
            </p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-zinc-900/70 text-zinc-400 border-b border-zinc-800">
                <tr>
                  <th className="px-4 py-3">Keyword &amp; AI Rationale</th>
                  <th className="px-4 py-3">Funnel / Intent</th>
                  <th className="px-4 py-3">Opportunity</th>
                  <th className="px-4 py-3">Metrics (Vol / GSC / Pos)</th>
                  <th className="px-4 py-3 text-right">1-Click AI Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-zinc-800/70">
                {filteredPicks.map((item) => {
                  const funnelClass =
                    item.funnel_stage === 'BOFU'
                      ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35'
                      : item.funnel_stage === 'MOFU'
                        ? 'bg-amber-500/15 text-amber-300 border-amber-500/35'
                        : 'bg-sky-500/15 text-sky-300 border-sky-500/35';
                  return (
                    <tr key={item.id} className="hover:bg-zinc-900/40">
                      <td className="px-4 py-3 max-w-md">
                        <div className="flex items-start gap-2">
                          <button
                            type="button"
                            disabled={savingId === item.id}
                            onClick={() => handleToggleSave(item.id, item.is_saved)}
                            className="mt-0.5 text-zinc-500 hover:text-emerald-400 shrink-0"
                            title={item.is_saved ? 'Remove from Saved' : 'Save Keyword'}
                          >
                            {item.is_saved ? (
                              <BookmarkCheck className="w-3.5 h-3.5 text-emerald-400" />
                            ) : (
                              <Bookmark className="w-3.5 h-3.5" />
                            )}
                          </button>
                          <div className="min-w-0">
                            <div className="font-bold text-zinc-100 flex items-center gap-2 flex-wrap">
                              <span>{item.keyword}</span>
                              <span className="px-1.5 py-0.5 rounded bg-zinc-900 border border-zinc-800 text-[9px] font-semibold text-zinc-400">
                                {item.page_type}
                              </span>
                            </div>
                            <div className="text-[11px] text-zinc-400 mt-0.5 leading-snug">
                              {item.ai_rationale}
                            </div>
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="flex flex-col gap-1 items-start">
                          <span className={`px-2 py-0.5 rounded-md text-[10px] font-extrabold border ${funnelClass}`}>
                            {item.funnel_stage}
                          </span>
                          <span
                            className={`px-2 py-0.5 rounded-md text-[10px] font-semibold capitalize border ${
                              INTENT_STYLES[item.search_intent]?.badge || INTENT_STYLES.informational.badge
                            }`}
                          >
                            {item.search_intent}
                          </span>
                        </div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                          <span className="font-mono font-extrabold text-emerald-400">
                            {Math.round(item.opportunity_score)}
                          </span>
                          <div className="w-14 h-1.5 rounded-full bg-zinc-800 overflow-hidden">
                            <div
                              className="h-full bg-emerald-500 rounded-full"
                              style={{ width: `${Math.min(100, Math.round(item.opportunity_score))}%` }}
                            />
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap font-mono text-[11px]">
                        <div className="text-zinc-200">
                          Vol: {formatNullableNumber(item.search_volume)}
                        </div>
                        <div className="text-[10px] text-zinc-400">
                          GSC: {item.gsc_impressions !== null ? `${item.gsc_impressions} imp` : '—'} • Pos:{' '}
                          {item.current_position !== null ? `#${item.current_position}` : '—'}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-right whitespace-nowrap">
                        <div className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => onOpenBlueprint(item.id, item.keyword)}
                            className="px-2.5 py-1.5 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 border border-emerald-500/35 text-[11px] font-bold text-emerald-300 inline-flex items-center gap-1"
                          >
                            <Brain className="w-3 h-3" />
                            AI Blueprint
                          </button>
                          <button
                            type="button"
                            onClick={() => handleQuickSendContent(item.id)}
                            title="Send to Content Studio to write SEO Blog + Banner"
                            className="p-1.5 rounded-lg bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-purple-300"
                          >
                            <FileText className="w-3.5 h-3.5" />
                          </button>
                          {onCheckLiveRank && (
                            <button
                              type="button"
                              onClick={() => onCheckLiveRank(item.keyword)}
                              title="Check Live Google Rank"
                              className="p-1.5 rounded-lg bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-cyan-300"
                            >
                              <Crosshair className="w-3.5 h-3.5" />
                            </button>
                          )}
                          <button
                            type="button"
                            onClick={() => handleQuickActionPlan(item.id)}
                            title="Add to SEO Action Plan"
                            className="p-1.5 rounded-lg bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-amber-300"
                          >
                            <CheckSquare className="w-3.5 h-3.5" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}
