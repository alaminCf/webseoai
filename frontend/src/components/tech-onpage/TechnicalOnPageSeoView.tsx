'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Wrench,
  LayoutDashboard,
  Gauge,
  FileSearch,
  Link2,
  Code2,
  Bot,
  RefreshCw,
} from 'lucide-react';
import { api } from '@/lib/api';
import { Website } from '@/types';
import { TechOnPageOverviewData } from './types';
import { TechOnPageOverviewTab, CoreWebVitalsTab } from './OverviewAndCwvTabs';
import { OnPageGraderTab, InternalLinksTab } from './OnPageAndLinksTabs';
import { UniversalSchemaTab, RobotsSitemapTab } from './SchemaAndRobotsTabs';

interface TechnicalOnPageSeoViewProps {
  website: Website | null;
  onNavigateToActionPlan?: () => void;
  onNavigateToContent?: () => void;
}

const SECTIONS = [
  { id: 'overview', label: 'Overview', icon: LayoutDashboard },
  { id: 'cwv', label: 'Core Web Vitals & Speed', icon: Gauge },
  { id: 'onpage', label: 'On-Page SEO Grader', icon: FileSearch },
  { id: 'internal_links', label: 'Internal Linking', icon: Link2 },
  { id: 'schema', label: 'Universal Schema Builder', icon: Code2 },
  { id: 'robots_sitemap', label: 'Robots.txt & Sitemap', icon: Bot },
];

export function TechnicalOnPageSeoView({
  website,
  onNavigateToActionPlan,
  onNavigateToContent,
}: TechnicalOnPageSeoViewProps) {
  const [activeSection, setActiveSection] = useState<string>('overview');
  const [overview, setOverview] = useState<TechOnPageOverviewData | null>(null);
  const [loading, setLoading] = useState<boolean>(false);

  const loadOverview = useCallback(async () => {
    if (!website) return;
    setLoading(true);
    try {
      const res = await api.get<TechOnPageOverviewData>(`/websites/${website.id}/tech-onpage/overview`);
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
        <Wrench className="w-8 h-8 text-emerald-400 mx-auto" />
        <h2 className="text-base font-bold text-zinc-100">Select or Connect a Website</h2>
        <p className="text-xs text-zinc-400 max-w-md mx-auto">
          Choose a website from the top selector to audit Core Web Vitals, grade On-Page SEO against SERP rivals, optimize internal links, build Schema JSON-LD, and simulate robots.txt.
        </p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Module Header */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5">
        <div className="flex items-center gap-3">
          <div className="w-9 h-9 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
            <Wrench className="w-5 h-5" />
          </div>
          <div>
            <h1 className="text-lg font-bold text-zinc-100 flex items-center gap-2">
              Technical SEO &amp; On-Page Optimizer Suite
              <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                CWV + SERP ON-PAGE
              </span>
            </h1>
            <p className="text-xs text-zinc-400">
              Core Web Vitals (PageSpeed Insights v5), SERP-Benchmarked On-Page Grader, AI Internal Linking, Universal Schema Builder &amp; Crawl Simulator for <span className="text-zinc-200 font-medium">{website.name}</span>.
            </p>
          </div>
        </div>
        <button
          onClick={loadOverview}
          disabled={loading}
          className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium bg-zinc-800 hover:bg-zinc-700 text-zinc-200 rounded-xl transition self-start lg:self-auto"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
          Refresh
        </button>
      </div>

      {/* 6-Section Sub-Navigation */}
      <div className="flex flex-wrap gap-2">
        {SECTIONS.map((sec) => {
          const Icon = sec.icon;
          const active = activeSection === sec.id;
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
            </button>
          );
        })}
      </div>

      {/* Active Section Viewport */}
      {activeSection === 'overview' && (
        <TechOnPageOverviewTab
          overview={overview}
          loading={loading}
          onSwitchTab={setActiveSection}
        />
      )}

      {activeSection === 'cwv' && (
        <CoreWebVitalsTab
          website={website}
          onRefreshOverview={loadOverview}
          onNavigateToActionPlan={onNavigateToActionPlan}
        />
      )}

      {activeSection === 'onpage' && (
        <OnPageGraderTab
          website={website}
          onRefreshOverview={loadOverview}
          onNavigateToActionPlan={onNavigateToActionPlan}
          onNavigateToContent={onNavigateToContent}
        />
      )}

      {activeSection === 'internal_links' && (
        <InternalLinksTab
          website={website}
          onRefreshOverview={loadOverview}
          onNavigateToActionPlan={onNavigateToActionPlan}
        />
      )}

      {activeSection === 'schema' && (
        <UniversalSchemaTab
          website={website}
          supportedTypes={overview?.supported_schema_types || ['Article', 'FAQPage', 'Product', 'Service', 'Organization', 'BreadcrumbList', 'HowTo', 'WebSite']}
          onRefreshOverview={loadOverview}
        />
      )}

      {activeSection === 'robots_sitemap' && (
        <RobotsSitemapTab website={website} />
      )}
    </div>
  );
}
