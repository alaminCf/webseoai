'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Search,
  Table2,
  Layers,
  Sparkles,
  Zap,
  Brain,
  Info,
  Globe,
  Target,
  Bookmark,
  HelpCircle,
  GitBranch,
  Compass,
  AlertTriangle,
  Clock,
} from 'lucide-react';
import { api } from '@/lib/api';
import { Website } from '@/types';
import { KiOverviewData } from './types';
import { AiKeywordCopilotTab } from './AiKeywordCopilotTab';
import { AiKeywordBlueprintDrawer } from './AiKeywordBlueprintDrawer';
import {
  KeywordDiscoveryTab,
  KeywordExplorerTab,
  KeywordHistoryTab,
} from './KeywordDiscoveryAndExplorerTabs';
import {
  KeywordClusteringTab,
  SearchIntentTab,
  KeywordOpportunitiesTab,
  QuestionKeywordsTab,
  LongTailKeywordsTab,
  CannibalizationTab,
} from './KeywordIntelligenceTabs';
import {
  KeywordAutomationTab,
  AiKeywordStrategistTab,
} from './KeywordAutomationAndStrategistTabs';

interface KeywordIntelligenceViewProps {
  website: Website | null;
  onNavigateToActionPlan?: () => void;
  onNavigateToContent?: () => void;
  onCheckLiveRank?: (keyword: string) => void;
}

const PRIMARY_TABS = [
  { id: 'ai_studio', label: 'AI Research Studio', icon: Sparkles, badge: 'AI' },
  { id: 'explorer', label: 'Keyword Explorer', icon: Table2 },
  { id: 'clustering', label: 'Topic Clusters', icon: Layers },
  { id: 'opportunities', label: 'Opportunities & Intent', icon: Target },
  { id: 'discovery', label: 'Manual Discovery', icon: Search },
  { id: 'strategist', label: 'AI Strategist', icon: Brain },
  { id: 'automation', label: 'Automation & History', icon: Zap },
];

export function KeywordIntelligenceView({
  website,
  onNavigateToActionPlan,
  onNavigateToContent,
  onCheckLiveRank,
}: KeywordIntelligenceViewProps) {
  const [section, setSection] = useState<string>('ai_studio');
  const [explorerSubTab, setExplorerSubTab] = useState<'all' | 'saved' | 'questions' | 'long_tail'>('all');
  const [oppSubTab, setOppSubTab] = useState<'opportunities' | 'intent' | 'cannibalization'>('opportunities');
  const [autoSubTab, setAutoSubTab] = useState<'automation' | 'history'>('automation');

  const [overview, setOverview] = useState<KiOverviewData | null>(null);
  const [loadingOverview, setLoadingOverview] = useState<boolean>(false);
  const [pendingSeed, setPendingSeed] = useState<string | null>(null);

  // Per-keyword AI Ranking & Content Blueprint Drawer state
  const [blueprintKeyword, setBlueprintKeyword] = useState<{ id: number; label: string } | null>(null);

  const loadOverview = useCallback(async () => {
    if (!website) return;
    setLoadingOverview(true);
    try {
      const res = await api.get<KiOverviewData>(`/websites/${website.id}/keyword-intelligence/overview`);
      if (res.success && res.data) {
        setOverview(res.data);
      }
    } finally {
      setLoadingOverview(false);
    }
  }, [website]);

  useEffect(() => {
    loadOverview();
  }, [loadOverview]);

  const handleSmartSwitchSection = (target: string) => {
    if (target === 'saved') {
      setSection('explorer');
      setExplorerSubTab('saved');
      return;
    }
    if (target === 'questions') {
      setSection('explorer');
      setExplorerSubTab('questions');
      return;
    }
    if (target === 'long_tail') {
      setSection('explorer');
      setExplorerSubTab('long_tail');
      return;
    }
    if (target === 'intent') {
      setSection('opportunities');
      setOppSubTab('intent');
      return;
    }
    if (target === 'cannibalization') {
      setSection('opportunities');
      setOppSubTab('cannibalization');
      return;
    }
    if (target === 'history') {
      setSection('automation');
      setAutoSubTab('history');
      return;
    }
    setSection(target === 'overview' ? 'ai_studio' : target);
  };

  if (!website) {
    return (
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-10 text-center space-y-3">
        <Globe className="w-8 h-8 text-emerald-400 mx-auto" />
        <h2 className="text-lg font-bold text-zinc-100">Connect a Website First</h2>
        <p className="text-xs text-zinc-400 max-w-md mx-auto">
          Select or connect a website in the top bar to launch AI Keyword Research, Topic Clustering, Content Blueprints, and Automation.
        </p>
      </div>
    );
  }

  const unreadAlerts = overview?.metrics?.unread_alerts_count ?? 0;

  return (
    <div className="space-y-5">
      {/* Page Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <div className="flex items-center gap-2 flex-wrap">
            <h1 className="text-2xl font-extrabold text-zinc-100 tracking-tight">AI Keyword Research</h1>
            <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-500/15 text-emerald-300 border border-emerald-500/35">
              <Sparkles className="w-3 h-3" />
              {overview?.ai_engine?.label || 'AI Keyword Engine'}
            </span>
          </div>
          <p className="text-xs text-zinc-400 mt-0.5">
            Autonomous AI Keyword Intelligence, Funnel Mapping, Blueprints &amp; Clustering for{' '}
            <span className="text-emerald-400 font-semibold">{website.domain}</span>
          </p>
        </div>

        {/* Connected Provider Status Pills */}
        {overview?.provider_status && (
          <div className="flex flex-wrap items-center gap-1.5">
            {overview.provider_status.providers.map((p) => (
              <span
                key={p.name}
                title={p.capabilities.join(', ')}
                className={`px-2 py-1 rounded-lg text-[10px] font-semibold border ${
                  p.configured
                    ? 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30'
                    : 'bg-zinc-900 text-zinc-500 border-zinc-800'
                }`}
              >
                {p.configured ? '● ' : '○ '}
                {p.name === 'gsc'
                  ? 'GSC'
                  : p.name === 'google_autocomplete'
                    ? 'Autocomplete'
                    : p.name === 'serper'
                      ? 'Serper SERP'
                      : p.name === 'dataforseo'
                        ? 'DataForSEO'
                        : 'Semrush'}
              </span>
            ))}
          </div>
        )}
      </div>

      {/* Honest Data Availability Notice (compact) */}
      {overview?.provider_status && !overview.provider_status.has_volume_provider && (
        <div className="px-4 py-2 rounded-xl bg-amber-500/10 border border-amber-500/25 text-[11px] text-amber-200/90 flex items-center gap-2">
          <Info className="w-3.5 h-3.5 text-amber-400 shrink-0" />
          <span>{overview.provider_status.data_notice}</span>
        </div>
      )}

      {/* Clean 7-Tab Executive Navigation */}
      <div className="flex flex-wrap gap-1.5 pb-2 border-b border-zinc-800/80">
        {PRIMARY_TABS.map((tab) => {
          const Icon = tab.icon;
          const active = section === tab.id;
          return (
            <button
              key={tab.id}
              type="button"
              onClick={() => setSection(tab.id)}
              className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold transition border ${
                active
                  ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40'
                  : 'bg-zinc-900/60 text-zinc-400 border-zinc-800/80 hover:text-zinc-200 hover:bg-zinc-900'
              }`}
            >
              <Icon className="w-3.5 h-3.5" />
              <span>{tab.label}</span>
              {tab.badge && (
                <span className="px-1.5 py-0.5 rounded bg-emerald-500 text-zinc-950 text-[9px] font-extrabold">
                  {tab.badge}
                </span>
              )}
              {tab.id === 'automation' && unreadAlerts > 0 && (
                <span className="px-1.5 py-0.5 rounded-full bg-emerald-500 text-zinc-950 text-[9px] font-bold">
                  {unreadAlerts}
                </span>
              )}
            </button>
          );
        })}
      </div>

      {/* TAB 1: AI RESEARCH STUDIO (NEW HERO DEFAULT) */}
      {section === 'ai_studio' && (
        <AiKeywordCopilotTab
          website={website}
          overview={overview}
          loadingOverview={loadingOverview}
          onRefreshOverview={loadOverview}
          onSwitchSection={handleSmartSwitchSection}
          onOpenBlueprint={(id, label) => setBlueprintKeyword({ id, label })}
          onNavigateToContent={onNavigateToContent}
          onNavigateToActionPlan={onNavigateToActionPlan}
          onCheckLiveRank={onCheckLiveRank}
        />
      )}

      {/* TAB 2: KEYWORD EXPLORER (All / Saved / Questions / Long-Tail) */}
      {section === 'explorer' && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-1.5 text-xs">
            {[
              { id: 'all', label: `All Keywords (${overview?.metrics?.total_researched_keywords ?? 0})`, icon: Table2 },
              { id: 'saved', label: `Saved (${overview?.metrics?.total_saved_keywords ?? 0})`, icon: Bookmark },
              { id: 'questions', label: `Questions / PAA (${overview?.metrics?.question_keywords_count ?? 0})`, icon: HelpCircle },
              { id: 'long_tail', label: `Long-Tail (${overview?.metrics?.long_tail_keywords_count ?? 0})`, icon: GitBranch },
            ].map((sub) => {
              const Icon = sub.icon;
              const active = explorerSubTab === sub.id;
              return (
                <button
                  key={sub.id}
                  type="button"
                  onClick={() => setExplorerSubTab(sub.id as typeof explorerSubTab)}
                  className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-semibold border transition ${
                    active
                      ? 'bg-zinc-800 text-zinc-100 border-zinc-700'
                      : 'bg-zinc-950 text-zinc-400 border-zinc-800 hover:text-zinc-200'
                  }`}
                >
                  <Icon className="w-3.5 h-3.5" />
                  <span>{sub.label}</span>
                </button>
              );
            })}
          </div>

          {explorerSubTab === 'all' && (
            <KeywordExplorerTab
              website={website}
              savedOnly={false}
              onRefreshOverview={loadOverview}
              onNavigateToActionPlan={onNavigateToActionPlan}
              onNavigateToContent={onNavigateToContent}
              onCheckLiveRank={onCheckLiveRank}
              onOpenBlueprint={(id, label) => setBlueprintKeyword({ id, label })}
            />
          )}
          {explorerSubTab === 'saved' && (
            <KeywordExplorerTab
              website={website}
              savedOnly={true}
              onRefreshOverview={loadOverview}
              onNavigateToActionPlan={onNavigateToActionPlan}
              onNavigateToContent={onNavigateToContent}
              onCheckLiveRank={onCheckLiveRank}
              onOpenBlueprint={(id, label) => setBlueprintKeyword({ id, label })}
            />
          )}
          {explorerSubTab === 'questions' && <QuestionKeywordsTab website={website} />}
          {explorerSubTab === 'long_tail' && (
            <LongTailKeywordsTab website={website} onNavigateToContent={onNavigateToContent} />
          )}
        </div>
      )}

      {/* TAB 3: TOPIC CLUSTERS */}
      {section === 'clustering' && (
        <KeywordClusteringTab
          website={website}
          onNavigateToContent={onNavigateToContent}
          onRefreshOverview={loadOverview}
        />
      )}

      {/* TAB 4: OPPORTUNITIES, INTENT & CANNIBALIZATION */}
      {section === 'opportunities' && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-1.5 text-xs">
            {[
              { id: 'opportunities', label: 'Opportunity Scoring', icon: Sparkles },
              { id: 'intent', label: 'Search Intent Breakdown', icon: Compass },
              { id: 'cannibalization', label: `Cannibalization (${overview?.metrics?.cannibalization_open_count ?? 0})`, icon: AlertTriangle },
            ].map((sub) => {
              const Icon = sub.icon;
              const active = oppSubTab === sub.id;
              return (
                <button
                  key={sub.id}
                  type="button"
                  onClick={() => setOppSubTab(sub.id as typeof oppSubTab)}
                  className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-semibold border transition ${
                    active
                      ? 'bg-zinc-800 text-zinc-100 border-zinc-700'
                      : 'bg-zinc-950 text-zinc-400 border-zinc-800 hover:text-zinc-200'
                  }`}
                >
                  <Icon className="w-3.5 h-3.5" />
                  <span>{sub.label}</span>
                </button>
              );
            })}
          </div>

          {oppSubTab === 'opportunities' && (
            <KeywordOpportunitiesTab
              website={website}
              onNavigateToActionPlan={onNavigateToActionPlan}
              onRefreshOverview={loadOverview}
            />
          )}
          {oppSubTab === 'intent' && <SearchIntentTab website={website} />}
          {oppSubTab === 'cannibalization' && <CannibalizationTab website={website} />}
        </div>
      )}

      {/* TAB 5: MANUAL MULTI-SOURCE DISCOVERY */}
      {section === 'discovery' && (
        <KeywordDiscoveryTab
          website={website}
          initialSeed={pendingSeed}
          onConsumeInitialSeed={() => setPendingSeed(null)}
          onDiscovered={loadOverview}
          onOpenExplorer={() => {
            setExplorerSubTab('all');
            setSection('explorer');
          }}
        />
      )}

      {/* TAB 6: AI STRATEGIST */}
      {section === 'strategist' && (
        <AiKeywordStrategistTab
          website={website}
          onResearchSeed={(seed) => {
            setPendingSeed(seed);
            setSection('discovery');
          }}
        />
      )}

      {/* TAB 7: AUTOMATION & RESEARCH HISTORY */}
      {section === 'automation' && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-1.5 text-xs">
            {[
              { id: 'automation', label: 'Automation Workflows & Alerts', icon: Zap },
              { id: 'history', label: 'Keyword Research History', icon: Clock },
            ].map((sub) => {
              const Icon = sub.icon;
              const active = autoSubTab === sub.id;
              return (
                <button
                  key={sub.id}
                  type="button"
                  onClick={() => setAutoSubTab(sub.id as typeof autoSubTab)}
                  className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-semibold border transition ${
                    active
                      ? 'bg-zinc-800 text-zinc-100 border-zinc-700'
                      : 'bg-zinc-950 text-zinc-400 border-zinc-800 hover:text-zinc-200'
                  }`}
                >
                  <Icon className="w-3.5 h-3.5" />
                  <span>{sub.label}</span>
                </button>
              );
            })}
          </div>

          {autoSubTab === 'automation' && (
            <KeywordAutomationTab website={website} onRefreshOverview={loadOverview} />
          )}
          {autoSubTab === 'history' && <KeywordHistoryTab website={website} />}
        </div>
      )}

      {/* Per-Keyword AI Ranking & Content Blueprint Slide-Over Drawer */}
      <AiKeywordBlueprintDrawer
        website={website}
        keywordId={blueprintKeyword?.id ?? null}
        keywordLabel={blueprintKeyword?.label}
        onClose={() => setBlueprintKeyword(null)}
        onNavigateToContent={onNavigateToContent}
        onNavigateToActionPlan={onNavigateToActionPlan}
        onCheckLiveRank={onCheckLiveRank}
      />
    </div>
  );
}
