'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  MapPin,
  LayoutDashboard,
  Target,
  Building2,
  Grid3X3,
  BookOpenCheck,
  Code2,
  MessageSquare,
  FileText,
  RefreshCw,
  CheckCircle2,
  AlertTriangle,
} from 'lucide-react';
import { api } from '@/lib/api';
import { Website } from '@/types';
import { LocalSeoOverviewData } from './types';
import {
  LocalOverviewTab,
  LocalBusinessProfileTab,
} from './LocalOverviewAndProfileTabs';
import {
  LocalCompetitorGapsTab,
  LocalGeogridTab,
} from './LocalCompetitorGapAndGeogridTabs';
import {
  LocalCitationsTab,
  LocalSchemaTab,
  LocalReviewsTab,
  LocalLandingPagesTab,
} from './LocalSchemaCitationsReviewsPagesTabs';

interface LocalSeoViewProps {
  website: Website | null;
  onNavigateToActionPlan?: () => void;
  onNavigateToContent?: () => void;
}

const SECTIONS = [
  { id: 'overview', label: 'Overview', icon: LayoutDashboard },
  { id: 'competitor_gaps', label: 'Competitor Gaps & Action Plan', icon: Target },
  { id: 'profile', label: 'Business Profile & GBP Audit', icon: Building2 },
  { id: 'geogrid', label: 'Map Pack Geo-Grid', icon: Grid3X3 },
  { id: 'citations', label: 'NAP & Citations', icon: BookOpenCheck },
  { id: 'schema', label: 'LocalBusiness Schema', icon: Code2 },
  { id: 'reviews', label: 'Reviews & AI Reply', icon: MessageSquare },
  { id: 'landing_pages', label: 'Local Landing Pages', icon: FileText },
];

export function LocalSeoView({
  website,
  onNavigateToActionPlan,
  onNavigateToContent,
}: LocalSeoViewProps) {
  const [activeSection, setActiveSection] = useState<string>('overview');
  const [overview, setOverview] = useState<LocalSeoOverviewData | null>(null);
  const [loading, setLoading] = useState<boolean>(false);

  const loadOverview = useCallback(async () => {
    if (!website) return;
    setLoading(true);
    try {
      const res = await api.get<LocalSeoOverviewData>(`/websites/${website.id}/local-seo/overview`);
      if (res.success && res.data) {
        setOverview(res.data);
      }
    } finally {
      setLoading(false);
    }
  }, [website]);

  useEffect(() => {
    loadOverview();
  }, [loadOverview]);

  if (!website) {
    return (
      <div className="bg-zinc-900/60 border border-zinc-800 rounded-2xl p-10 text-center space-y-2">
        <MapPin className="w-8 h-8 text-emerald-400 mx-auto" />
        <h2 className="text-base font-bold text-zinc-100">Select or Connect a Website</h2>
        <p className="text-xs text-zinc-400 max-w-md mx-auto">
          Choose a website from the top bar to audit your Google Business Profile, analyze local Map Pack competitors, and push ready-to-execute fixes to your SEO Action Plan.
        </p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Header Banner */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5">
        <div className="space-y-1">
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
              <MapPin className="w-5 h-5" />
            </div>
            <div>
              <h1 className="text-lg font-bold text-zinc-100 flex items-center gap-2">
                Local SEO & Competitor Gap Intelligence
                <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                  MAP PACK + GBP
                </span>
              </h1>
              <p className="text-xs text-zinc-400">
                Benchmark <span className="text-zinc-200 font-medium">{website.name}</span> against Google Maps 3-Pack rivals, detect concrete local gaps, and push ready-made fixes straight to SEO Action Plan.
              </p>
            </div>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2.5">
          {overview && (
            <div
              className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-medium border ${
                overview.provider_status.places_configured
                  ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30'
                  : 'bg-amber-500/10 text-amber-300 border-amber-500/30'
              }`}
            >
              {overview.provider_status.places_configured ? (
                <>
                  <CheckCircle2 className="w-3.5 h-3.5" />
                  Live Google Maps Places Connected
                </>
              ) : (
                <>
                  <AlertTriangle className="w-3.5 h-3.5" />
                  Add Serper Key for Live Map Pack
                </>
              )}
            </div>
          )}

          <button
            onClick={loadOverview}
            disabled={loading}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-zinc-800 hover:bg-zinc-700 text-zinc-200 rounded-xl transition"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
        </div>
      </div>

      {/* 8-Section Sub-Navigation */}
      <div className="flex flex-wrap gap-2">
        {SECTIONS.map((sec) => {
          const Icon = sec.icon;
          const active = activeSection === sec.id;
          const openGapBadge =
            sec.id === 'competitor_gaps' && overview?.metrics.open_gaps_count
              ? overview.metrics.open_gaps_count
              : null;

          return (
            <button
              key={sec.id}
              onClick={() => setActiveSection(sec.id)}
              className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-medium border transition ${
                active
                  ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                  : 'bg-zinc-900/60 text-zinc-400 border-zinc-800 hover:text-zinc-200 hover:bg-zinc-900'
              }`}
            >
              <Icon className="w-3.5 h-3.5" />
              <span>{sec.label}</span>
              {openGapBadge !== null && (
                <span className="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-rose-500/20 text-rose-300 border border-rose-500/40">
                  {openGapBadge}
                </span>
              )}
            </button>
          );
        })}
      </div>

      {/* Active Tab Content */}
      {activeSection === 'overview' && (
        <LocalOverviewTab
          website={website}
          overview={overview}
          loading={loading}
          onSwitchTab={setActiveSection}
          onRefresh={loadOverview}
          onNavigateToActionPlan={onNavigateToActionPlan}
        />
      )}

      {activeSection === 'competitor_gaps' && (
        <LocalCompetitorGapsTab
          website={website}
          profile={overview?.profile || null}
          onRefreshOverview={loadOverview}
          onSwitchTab={setActiveSection}
          onNavigateToActionPlan={onNavigateToActionPlan}
          onNavigateToContent={onNavigateToContent}
        />
      )}

      {activeSection === 'profile' && (
        <LocalBusinessProfileTab
          website={website}
          profile={overview?.profile || null}
          schemaSubtypes={overview?.provider_status.schema_subtypes || ['LocalBusiness']}
          onUpdated={loadOverview}
        />
      )}

      {activeSection === 'geogrid' && (
        <LocalGeogridTab
          website={website}
          profile={overview?.profile || null}
          onRefreshOverview={loadOverview}
        />
      )}

      {activeSection === 'citations' && (
        <LocalCitationsTab
          website={website}
          profile={overview?.profile || null}
          onRefreshOverview={loadOverview}
        />
      )}

      {activeSection === 'schema' && (
        <LocalSchemaTab
          website={website}
          onRefreshOverview={loadOverview}
        />
      )}

      {activeSection === 'reviews' && (
        <LocalReviewsTab
          website={website}
          onRefreshOverview={loadOverview}
        />
      )}

      {activeSection === 'landing_pages' && (
        <LocalLandingPagesTab
          website={website}
          profile={overview?.profile || null}
          onRefreshOverview={loadOverview}
          onNavigateToContent={onNavigateToContent}
        />
      )}
    </div>
  );
}
