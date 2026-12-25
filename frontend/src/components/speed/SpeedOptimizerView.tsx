'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Gauge,
  Sparkles,
  RefreshCw,
  FileBarChart2,
  AlertTriangle,
  Zap,
  Image as ImageIcon,
  Layers,
  History,
  CheckCircle2,
  Rocket,
  Lock,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { usePlanCapabilities } from '@/lib/planCapabilities';
import { Website } from '@/types';
import { SpeedOverviewData, SpeedTestRun } from './types';
import { WebsiteLivePreviewCard } from '../WebsiteLivePreviewCard';
import { UpgradeGateCard } from '../UpgradeGateCard';
import { SpeedReportTab, SpeedIssuesTab } from './SpeedReportAndIssuesTabs';
import { LiveAutoOptimizeTab } from './LiveAutoOptimizeTab';
import {
  OptimizationKitTab,
  ImageCompressorTab,
  AssetsAuditTab,
  SpeedHistoryTab,
} from './OptimizationKitAndCompressorTabs';

interface SpeedOptimizerViewProps {
  website: Website | null;
  onNavigateToActionPlan?: () => void;
}

const TABS = [
  { id: 'report', label: 'Speed Report (Mobile + Web)', icon: FileBarChart2 },
  { id: 'auto_optimize', label: 'Live Auto-Optimize', icon: Rocket },
  { id: 'issues', label: 'Issues & Fix Playbooks', icon: AlertTriangle },
  { id: 'kit', label: 'Code & Plugin Kit', icon: Zap },
  { id: 'compressor', label: 'Image Compressor (WebP)', icon: ImageIcon },
  { id: 'assets', label: 'Asset & 3rd-Party Audit', icon: Layers },
  { id: 'history', label: 'Before / After History', icon: History },
];

export function SpeedOptimizerView({ website, onNavigateToActionPlan }: SpeedOptimizerViewProps) {
  const toast = useToast();
  const { has, planName } = usePlanCapabilities();
  const canOptimize = has('speed_optimize');
  const canLiveAutoOptimize = has('speed_live_auto_optimize');
  const [activeTab, setActiveTab] = useState<string>('report');
  const [testUrl, setTestUrl] = useState<string>('');
  const [overview, setOverview] = useState<SpeedOverviewData | null>(null);
  const [activeRun, setActiveRun] = useState<SpeedTestRun | null>(null);
  const [runs, setRuns] = useState<SpeedTestRun[]>([]);
  const [loading, setLoading] = useState<boolean>(false);
  const [testing, setTesting] = useState<boolean>(false);

  useEffect(() => {
    if (website) {
      setTestUrl(website.target_url || `https://${website.domain}`);
    }
  }, [website]);

  const loadData = useCallback(async () => {
    if (!website) return;
    setLoading(true);
    try {
      const [ovRes, runsRes] = await Promise.all([
        api.get<SpeedOverviewData>(`/websites/${website.id}/speed/overview`),
        api.get<SpeedTestRun[]>(`/websites/${website.id}/speed/runs`),
      ]);
      if (ovRes.success && ovRes.data) {
        setOverview(ovRes.data);
        setActiveRun(ovRes.data.latest_run);
      }
      if (runsRes.success && runsRes.data) {
        setRuns(runsRes.data);
      }
    } finally {
      setLoading(false);
    }
  }, [website]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  const handleRunSpeedTest = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!website) return;
    setTesting(true);
    try {
      const res = await api.post<SpeedTestRun>(`/websites/${website.id}/speed/test`, {
        url: testUrl.trim() || undefined,
      });
      if (res.success && res.data) {
        setActiveRun(res.data);
        setActiveTab('report');
        toast.success(
          `Speed Test complete! Mobile: ${res.data.mobile_score ?? 'N/A'} | Desktop: ${res.data.desktop_score ?? 'N/A'} (${res.data.issues_count} optimization tasks generated).`
        );
        loadData();
      } else {
        toast.error(res.error?.message || 'Speed test failed.');
      }
    } finally {
      setTesting(false);
    }
  };

  const handleSelectRun = async (runId: number) => {
    if (!website) return;
    const res = await api.get<SpeedTestRun>(`/websites/${website.id}/speed/runs/${runId}`);
    if (res.success && res.data) {
      setActiveRun(res.data);
      setActiveTab('report');
    }
  };

  if (!website) {
    return (
      <div className="bg-zinc-900/60 border border-zinc-800 rounded-2xl p-10 text-center space-y-2">
        <Gauge className="w-8 h-8 text-emerald-400 mx-auto" />
        <h2 className="text-base font-bold text-zinc-100">Select or Connect a Website</h2>
        <p className="text-xs text-zinc-400 max-w-md mx-auto">
          Choose a website to test Mobile &amp; Desktop speed, inspect every slow asset, compress images to WebP, and download your tailored 1-Click Speed Optimization Kit.
        </p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {/* Unified Dual-Device Speed Test Launcher Header */}
      <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
              <Gauge className="w-5 h-5" />
            </div>
            <div>
              <h1 className="text-lg font-bold text-zinc-100 flex items-center gap-2">
                Website Speed Lab &amp; Optimization Suite
                <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                  MOBILE + WEB
                </span>
              </h1>
              <p className="text-xs text-zinc-400">
                Test any domain or URL across Mobile &amp; Desktop simultaneously, get a deep bottleneck report, compress images to WebP, and deploy tailored 1-click speed fixes.
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            {overview && (
              <span
                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-medium border ${
                  overview.psi_configured
                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30'
                    : 'bg-amber-500/10 text-amber-300 border-amber-500/30'
                }`}
              >
                <CheckCircle2 className="w-3.5 h-3.5" />
                {overview.psi_configured ? 'Live Google PageSpeed v5 Ready' : 'Add Free PSI Key in Admin'}
              </span>
            )}
            <button
              onClick={loadData}
              disabled={loading}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-zinc-800 hover:bg-zinc-700 text-zinc-200 rounded-xl"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              Refresh
            </button>
          </div>
        </div>

        {/* Domain / URL Speed Test Form */}
        <form onSubmit={handleRunSpeedTest} className="flex flex-col sm:flex-row gap-2.5 text-xs">
          <input
            type="text"
            value={testUrl}
            onChange={(e) => setTestUrl(e.target.value)}
            placeholder={`Enter any domain or URL (e.g. https://${website.domain})`}
            className="flex-1 px-4 py-3 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100 focus:border-emerald-500 focus:outline-none font-mono text-xs"
          />
          <button
            type="submit"
            disabled={testing}
            className="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold shadow-lg shadow-emerald-950/40 shrink-0"
          >
            {testing ? <RefreshCw className="w-4 h-4 animate-spin" /> : <Sparkles className="w-4 h-4" />}
            {testing ? 'Scanning Mobile + Desktop (~15s)...' : 'Run Full Speed Test (Mobile + Desktop)'}
          </button>
        </form>
      </div>

      {/* Aesthetic AI Dual-Viewport Live Homepage Speed Scanner (Desktop Monitor + Mobile Phone) */}
      <WebsiteLivePreviewCard
        url={testUrl.trim() || website.target_url || `https://${website.domain}`}
        variant="speed_dual"
        scanning={testing}
        mobileScore={activeRun?.mobile_score ?? null}
        desktopScore={activeRun?.desktop_score ?? null}
        mobileLcpMs={activeRun?.mobile_audit?.lcp_ms ?? null}
        desktopLcpMs={activeRun?.desktop_audit?.lcp_ms ?? null}
      />

      {/* 6-Tab Speed Lab Navigation */}
      <div className="flex flex-wrap gap-2">
        {TABS.map((t) => {
          const Icon = t.icon;
          const active = activeTab === t.id;
          const issueBadge = t.id === 'issues' && activeRun?.issues_count ? activeRun.issues_count : null;
          const isLocked =
            (t.id === 'auto_optimize' && !canLiveAutoOptimize) ||
            (['issues', 'kit', 'compressor', 'assets'].includes(t.id) && !canOptimize);
          return (
            <button
              key={t.id}
              onClick={() => setActiveTab(t.id)}
              className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-medium border transition ${
                active
                  ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                  : 'bg-zinc-900/60 text-zinc-400 border-zinc-800 hover:text-zinc-200 hover:bg-zinc-900'
              }`}
            >
              <Icon className="w-3.5 h-3.5" />
              <span>{t.label}</span>
              {isLocked && (
                <Lock className="w-3 h-3 text-amber-400" />
              )}
              {!isLocked && issueBadge !== null && (
                <span className="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-rose-500/20 text-rose-300 border border-rose-500/40">
                  {issueBadge}
                </span>
              )}
            </button>
          );
        })}
      </div>

      {/* Active Tab Content */}
      {activeTab === 'report' && (
        <SpeedReportTab
          website={website}
          run={activeRun}
          overview={overview}
          onSwitchTab={setActiveTab}
        />
      )}

      {activeTab === 'auto_optimize' && (
        canLiveAutoOptimize ? (
          <LiveAutoOptimizeTab
            website={website}
            activeRun={activeRun}
            onAfterOptimize={loadData}
            onRetestSpeed={() => {
              setActiveTab('report');
              handleRunSpeedTest({ preventDefault: () => {} } as React.FormEvent);
            }}
          />
        ) : (
          <UpgradeGateCard
            title="Unlock Live 1-Click Speed Auto-Optimize"
            description="Your speed test shows exact bottlenecks. Upgrade to Agency Pro to push live Core Web Vitals optimizations directly to WordPress, Shopify, Cloudflare CDN, or via our 1-line Speed Boost runtime script with instant rollback."
            requiredPlan="agency_pro"
            currentPlanName={planName}
            highlights={[
              '1-Click WordPress, Shopify & Cloudflare CDN optimization',
              'LCP hero preloading, lazy-loading & Brotli/HTTP3 rules',
              'Before/After verification & 1-click rollback logs',
              'Up to 15 active websites & 1-Click AI Blog Auto-Publish',
            ]}
          />
        )
      )}

      {activeTab === 'issues' && (
        canOptimize ? (
          <SpeedIssuesTab
            website={website}
            run={activeRun}
            onUpdated={loadData}
            onNavigateToActionPlan={onNavigateToActionPlan}
          />
        ) : (
          <UpgradeGateCard
            title="Upgrade to Optimize Your Website Speed"
            description={`Your Free Plan includes unlimited Mobile + Desktop Speed Tests. Upgrade to Starter Plan to unlock all ${activeRun?.issues_count ?? 'detected'} speed issue playbooks, step-by-step code fixes, WebP image compression, and Action Plan exports.`}
            requiredPlan="starter"
            currentPlanName={planName}
            highlights={[
              'Detailed Speed Bottleneck & Fix Playbooks',
              'Ready-to-paste Code & Plugin Optimization Kit',
              'In-Browser WebP Image Compressor & Asset Audit',
              'Full Technical Site Audit Issue Reports & CSV/PDF Export',
            ]}
          />
        )
      )}

      {activeTab === 'kit' && (
        canOptimize ? (
          <OptimizationKitTab run={activeRun} />
        ) : (
          <UpgradeGateCard
            title="Unlock Ready-to-Deploy Speed Code & Plugin Kit"
            description="Get stack-specific Nginx/Apache/Next.js caching headers, critical CSS snippets, defer scripts, and plugin checklists tailored to your exact website."
            requiredPlan="starter"
            currentPlanName={planName}
            highlights={[
              'Auto-generated stack-tailored speed code snippets',
              'LCP preload & script deferral rules',
              'Copy-paste caching & compression configs',
              'Unlimited Speed Fix Playbooks & WebP Compressor',
            ]}
          />
        )
      )}

      {activeTab === 'compressor' && (
        canOptimize ? (
          <ImageCompressorTab />
        ) : (
          <UpgradeGateCard
            title="Unlock In-Browser WebP Image Compressor"
            description="Convert heavy PNG/JPG hero banners and product images into crisp, ultra-light WebP assets to slash Largest Contentful Paint (LCP) instantly."
            requiredPlan="starter"
            currentPlanName={planName}
            highlights={[
              'Batch PNG/JPG to WebP compression right in your browser',
              'Real-time KB & percentage savings preview',
              'Zero quality loss tuning slider',
              'Full Speed Fix Playbooks & Site Audit Detail Reports',
            ]}
          />
        )
      )}

      {activeTab === 'assets' && (
        canOptimize ? (
          <AssetsAuditTab run={activeRun} />
        ) : (
          <UpgradeGateCard
            title="Unlock Asset & 3rd-Party Script Waterfall Audit"
            description="Inspect every heavy JavaScript bundle, render-blocking stylesheet, and slow third-party tracker dragging down your Mobile and Desktop speed scores."
            requiredPlan="starter"
            currentPlanName={planName}
            highlights={[
              'Per-asset transfer size & main-thread blocking breakdown',
              '3rd-party tracker impact scoring',
              'Speed Fix Playbooks & Code Kit included',
              'CSV & printable PDF speed reports',
            ]}
          />
        )
      )}

      {activeTab === 'history' && (
        <SpeedHistoryTab
          runs={runs}
          activeRunId={activeRun?.id ?? null}
          onSelectRun={handleSelectRun}
        />
      )}
    </div>
  );
}
