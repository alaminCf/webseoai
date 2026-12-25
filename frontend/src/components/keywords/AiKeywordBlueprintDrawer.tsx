'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  X,
  Sparkles,
  RefreshCw,
  Copy,
  Check,
  FileText,
  Crosshair,
  CheckSquare,
  Layers,
  HelpCircle,
  Link2,
  Target,
  Brain,
  Gauge,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { INTENT_STYLES } from './types';

interface AiKeywordBlueprintDrawerProps {
  website: Website;
  keywordId: number | null;
  keywordLabel?: string;
  onClose: () => void;
  onNavigateToContent?: () => void;
  onNavigateToActionPlan?: () => void;
  onCheckLiveRank?: (keyword: string) => void;
}

export function AiKeywordBlueprintDrawer({
  website,
  keywordId,
  keywordLabel,
  onClose,
  onNavigateToContent,
  onNavigateToActionPlan,
  onCheckLiveRank,
}: AiKeywordBlueprintDrawerProps) {
  const toast = useToast();
  const [loading, setLoading] = useState(false);
  const [data, setData] = useState<any>(null);
  const [copiedField, setCopiedField] = useState<string | null>(null);
  const [sendingTo, setSendingTo] = useState<string | null>(null);

  const loadBlueprint = useCallback(async () => {
    if (!keywordId) return;
    setLoading(true);
    try {
      const res = await api.post<any>(
        `/websites/${website.id}/keyword-intelligence/keywords/${keywordId}/ai-blueprint`,
        {}
      );
      if (res.success && res.data) {
        setData(res.data);
      } else {
        toast.error(res.error?.message || 'Could not generate AI Keyword Blueprint.');
      }
    } finally {
      setLoading(false);
    }
  }, [website.id, keywordId, toast]);

  useEffect(() => {
    if (keywordId) {
      setData(null);
      loadBlueprint();
    }
  }, [keywordId, loadBlueprint]);

  const handleCopy = async (field: string, text: string) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopiedField(field);
      toast.success(`Copied ${field}!`);
      setTimeout(() => setCopiedField(null), 1800);
    } catch {
      toast.info('Copy not supported in this browser.');
    }
  };

  const handleSendToContentStudio = async () => {
    if (!keywordId) return;
    setSendingTo('content');
    try {
      const res = await api.post(`/websites/${website.id}/keyword-intelligence/keywords/${keywordId}/send-content-studio`, {});
      if (res.success) {
        toast.success('SEO Content Brief created in Content Studio!');
        onClose();
        onNavigateToContent?.();
      } else {
        toast.error(res.error?.message || 'Could not send to Content Studio.');
      }
    } finally {
      setSendingTo(null);
    }
  };

  const handleSendToActionPlan = async () => {
    if (!keywordId) return;
    setSendingTo('action');
    try {
      const res = await api.post(`/websites/${website.id}/keyword-intelligence/keywords/${keywordId}/send-action-plan`, {});
      if (res.success) {
        toast.success('Added keyword target to SEO Action Plan!');
        onClose();
        onNavigateToActionPlan?.();
      } else {
        toast.error(res.error?.message || 'Could not push to Action Plan.');
      }
    } finally {
      setSendingTo(null);
    }
  };

  if (!keywordId) return null;

  const bp = data?.blueprint;
  const kw = data?.keyword;
  const funnel = (bp?.funnel_stage || 'MOFU').toUpperCase();
  const funnelBadge =
    funnel === 'BOFU'
      ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35'
      : funnel === 'MOFU'
        ? 'bg-amber-500/15 text-amber-300 border-amber-500/35'
        : 'bg-sky-500/15 text-sky-300 border-sky-500/35';

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-end bg-black/75 backdrop-blur-sm">
      <div className="w-full max-w-2xl h-full bg-zinc-950 border-l border-zinc-800 flex flex-col shadow-2xl overflow-hidden">
        {/* Drawer Header */}
        <div className="px-6 py-4 border-b border-zinc-800 bg-zinc-900/60 flex items-center justify-between gap-3">
          <div className="min-w-0">
            <div className="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-emerald-400">
              <Brain className="w-3.5 h-3.5" />
              <span>AI Keyword Ranking &amp; Content Blueprint</span>
              {data?.ai_engine === 'live_llm' && (
                <span className="px-1.5 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/35 text-emerald-300">
                  LIVE AI
                </span>
              )}
            </div>
            <h2 className="text-base font-extrabold text-zinc-100 truncate mt-0.5">
              {kw?.keyword || keywordLabel || 'Loading Keyword...'}
            </h2>
          </div>
          <div className="flex items-center gap-2 shrink-0">
            <button
              type="button"
              onClick={loadBlueprint}
              disabled={loading}
              className="p-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-300"
              title="Regenerate AI Blueprint"
            >
              <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin text-emerald-400' : ''}`} />
            </button>
            <button
              type="button"
              onClick={onClose}
              className="p-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-300"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        </div>

        {/* Scrollable Content */}
        <div className="flex-1 overflow-y-auto p-6 space-y-5">
          {loading || !bp ? (
            <div className="py-20 text-center space-y-3">
              <div className="w-12 h-12 mx-auto rounded-2xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                <Sparkles className="w-6 h-6 animate-pulse" />
              </div>
              <div className="text-sm font-bold text-zinc-100">
                Architecting AI Ranking Playbook...
              </div>
              <p className="text-xs text-zinc-400 max-w-sm mx-auto">
                Analyzing intent, buyer funnel stage, SERP structure, semantic entities, PAA questions, and internal link targets for {website.domain}.
              </p>
            </div>
          ) : (
            <>
              {/* Telemetry & Classification Badges */}
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                <div className="p-3 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500 uppercase">Buyer Funnel</div>
                  <div className="mt-1">
                    <span className={`px-2 py-0.5 rounded-md text-[11px] font-extrabold border ${funnelBadge}`}>
                      {funnel}
                    </span>
                  </div>
                </div>
                <div className="p-3 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500 uppercase">Search Intent</div>
                  <div className="mt-1">
                    <span className={`px-2 py-0.5 rounded-md text-[11px] font-bold capitalize border ${INTENT_STYLES[kw?.search_intent || 'informational']?.badge || INTENT_STYLES.informational.badge}`}>
                      {kw?.search_intent || 'informational'}
                    </span>
                  </div>
                </div>
                <div className="p-3 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500 uppercase">Opportunity</div>
                  <div className="text-base font-extrabold font-mono text-emerald-400 mt-0.5 flex items-center gap-1">
                    <Gauge className="w-3.5 h-3.5" />
                    {Math.round(kw?.opportunity_score ?? 0)}/100
                  </div>
                </div>
                <div className="p-3 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500 uppercase">Page Format</div>
                  <div className="text-xs font-bold text-zinc-100 mt-1 truncate">
                    {bp.recommended_page_type}
                  </div>
                </div>
              </div>

              {/* AI Ranking Strategy Callout */}
              {bp.ranking_strategy && (
                <div className="p-4 rounded-xl bg-emerald-950/25 border border-emerald-500/30 space-y-1 text-xs">
                  <div className="font-bold text-emerald-300 flex items-center gap-1.5">
                    <Target className="w-3.5 h-3.5" />
                    How to Rank Top 3 on Google ({bp.recommended_word_count})
                  </div>
                  <p className="text-zinc-300 leading-relaxed">{bp.ranking_strategy}</p>
                </div>
              )}

              {/* Ready-to-Use SEO Metadata */}
              <div className="p-4 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-3 text-xs">
                <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-300">
                  Ready-to-Use On-Page SEO Metadata
                </div>

                <div className="space-y-1">
                  <div className="flex items-center justify-between text-[10px] text-zinc-500">
                    <span>SEO TITLE TAG ({bp.seo_title?.length || 0} chars)</span>
                    <button
                      type="button"
                      onClick={() => handleCopy('SEO Title', bp.seo_title)}
                      className="inline-flex items-center gap-1 text-emerald-400 hover:underline"
                    >
                      {copiedField === 'SEO Title' ? <Check className="w-3 h-3" /> : <Copy className="w-3 h-3" />}
                      Copy
                    </button>
                  </div>
                  <div className="p-2.5 rounded-lg bg-zinc-950 border border-zinc-800 font-semibold text-zinc-100">
                    {bp.seo_title}
                  </div>
                </div>

                <div className="space-y-1">
                  <div className="flex items-center justify-between text-[10px] text-zinc-500">
                    <span>META DESCRIPTION ({bp.meta_description?.length || 0} chars)</span>
                    <button
                      type="button"
                      onClick={() => handleCopy('Meta Description', bp.meta_description)}
                      className="inline-flex items-center gap-1 text-emerald-400 hover:underline"
                    >
                      {copiedField === 'Meta Description' ? <Check className="w-3 h-3" /> : <Copy className="w-3 h-3" />}
                      Copy
                    </button>
                  </div>
                  <div className="p-2.5 rounded-lg bg-zinc-950 border border-zinc-800 text-zinc-300 leading-relaxed">
                    {bp.meta_description}
                  </div>
                </div>

                <div className="flex items-center justify-between p-2.5 rounded-lg bg-zinc-950 border border-zinc-800 font-mono text-[11px]">
                  <span className="text-cyan-300 truncate">
                    https://{website.domain}{bp.target_slug}
                  </span>
                  <button
                    type="button"
                    onClick={() => handleCopy('URL Slug', bp.target_slug)}
                    className="text-zinc-400 hover:text-emerald-400 ml-2 shrink-0"
                  >
                    <Copy className="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>

              {/* Structured H2/H3 Content Outline */}
              {Array.isArray(bp.h2_outline) && bp.h2_outline.length > 0 && (
                <div className="p-4 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-3 text-xs">
                  <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-300 flex items-center gap-1.5">
                    <Layers className="w-3.5 h-3.5 text-emerald-400" />
                    Recommended H2 Content Architecture
                  </div>
                  <div className="space-y-2.5">
                    {bp.h2_outline.map((sec: any, idx: number) => (
                      <div key={idx} className="p-3 rounded-lg bg-zinc-950 border border-zinc-800/80 space-y-1.5">
                        <div className="font-bold text-zinc-100 flex items-center gap-2">
                          <span className="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-400 font-mono text-[10px]">
                            H2 #{idx + 1}
                          </span>
                          <span>{sec.heading}</span>
                        </div>
                        <ul className="space-y-1 pl-4 list-disc text-[11px] text-zinc-400">
                          {(sec.key_points || []).map((pt: string, i: number) => (
                            <li key={i}>{pt}</li>
                          ))}
                        </ul>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {/* NLP Semantic Entities */}
              {Array.isArray(bp.semantic_entities) && bp.semantic_entities.length > 0 && (
                <div className="p-4 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-2.5 text-xs">
                  <div className="flex items-center justify-between">
                    <span className="text-[11px] font-bold uppercase tracking-wider text-zinc-300">
                      Semantic NLP / LSI Entities to Include
                    </span>
                    <button
                      type="button"
                      onClick={() => handleCopy('Semantic Entities', bp.semantic_entities.join(', '))}
                      className="text-[11px] text-emerald-400 hover:underline inline-flex items-center gap-1"
                    >
                      <Copy className="w-3 h-3" /> Copy All
                    </button>
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    {bp.semantic_entities.map((ent: string) => (
                      <span
                        key={ent}
                        className="px-2.5 py-1 rounded-lg bg-zinc-950 border border-zinc-800 text-[11px] text-cyan-300 font-medium"
                      >
                        {ent}
                      </span>
                    ))}
                  </div>
                </div>
              )}

              {/* Must-Answer PAA / FAQ Questions */}
              {Array.isArray(bp.must_answer_questions) && bp.must_answer_questions.length > 0 && (
                <div className="p-4 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-2.5 text-xs">
                  <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-300 flex items-center gap-1.5">
                    <HelpCircle className="w-3.5 h-3.5 text-amber-400" />
                    Must-Answer PAA Questions (FAQPage Schema)
                  </div>
                  <ul className="space-y-1.5">
                    {bp.must_answer_questions.map((q: string, idx: number) => (
                      <li key={idx} className="p-2.5 rounded-lg bg-zinc-950 border border-zinc-800/80 text-zinc-200 flex items-start gap-2">
                        <span className="text-amber-400 font-mono font-bold">Q{idx + 1}.</span>
                        <span>{q}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              )}

              {/* Internal Linking Targets */}
              {Array.isArray(bp.internal_link_suggestions) && bp.internal_link_suggestions.length > 0 && (
                <div className="p-4 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-2.5 text-xs">
                  <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-300 flex items-center gap-1.5">
                    <Link2 className="w-3.5 h-3.5 text-sky-400" />
                    Matched Internal Links on {website.domain}
                  </div>
                  <div className="space-y-2">
                    {bp.internal_link_suggestions.map((lnk: any, idx: number) => (
                      <div key={idx} className="p-2.5 rounded-lg bg-zinc-950 border border-zinc-800/80 space-y-0.5">
                        <div className="font-semibold text-zinc-100">Anchor: &ldquo;{lnk.anchor}&rdquo;</div>
                        <div className="text-[11px] font-mono text-emerald-400 truncate">{lnk.url}</div>
                        <div className="text-[10px] text-zinc-500">{lnk.reason}</div>
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </>
          )}
        </div>

        {/* Sticky Footer 1-Click Workflow Actions */}
        <div className="px-6 py-4 border-t border-zinc-800 bg-zinc-900/60 flex flex-wrap items-center justify-between gap-2">
          <div className="flex flex-wrap items-center gap-2">
            {onCheckLiveRank && (kw?.keyword || keywordLabel) && (
              <button
                type="button"
                onClick={() => {
                  onClose();
                  onCheckLiveRank(kw?.keyword || keywordLabel || '');
                }}
                className="px-3 py-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-700 text-xs font-semibold text-zinc-200 inline-flex items-center gap-1.5"
              >
                <Crosshair className="w-3.5 h-3.5 text-cyan-400" />
                Check Live Rank
              </button>
            )}
            <button
              type="button"
              disabled={sendingTo !== null}
              onClick={handleSendToActionPlan}
              className="px-3 py-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-700 text-xs font-semibold text-zinc-200 inline-flex items-center gap-1.5 disabled:opacity-50"
            >
              <CheckSquare className="w-3.5 h-3.5 text-amber-400" />
              {sendingTo === 'action' ? 'Adding...' : '+ Action Plan'}
            </button>
          </div>

          <button
            type="button"
            disabled={sendingTo !== null}
            onClick={handleSendToContentStudio}
            className="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-zinc-950 text-xs font-extrabold inline-flex items-center gap-1.5 shadow-lg shadow-emerald-500/20 disabled:opacity-50"
          >
            <FileText className="w-3.5 h-3.5" />
            {sendingTo === 'content' ? 'Sending...' : 'Write SEO Blog in Content Studio'}
          </button>
        </div>
      </div>
    </div>
  );
}
