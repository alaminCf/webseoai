'use client';

import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  Menu,
  Sparkles,
  Globe,
  Activity,
  FileText,
  CheckSquare,
  BarChart3,
  Plus,
  RefreshCw,
  Building2,
  ChevronDown,
} from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { useToast } from '@/context/ToastContext';
import { api } from '@/lib/api';
import { Website } from '@/types';
import { AuthView } from '@/components/AuthView';
import { LandingPage } from '@/components/LandingPage';
import { Sidebar } from '@/components/Sidebar';
import { ThemeToggle } from '@/components/ThemeToggle';
import { OverviewView } from '@/components/OverviewView';
import { WebsiteListView } from '@/components/WebsiteListView';
import { SeoActionPlanView } from '@/components/SeoActionPlanView';
import { AuditOverviewView } from '@/components/AuditOverviewView';
import { CompetitorAnalysisView } from '@/components/competitors/CompetitorAnalysisView';
import { KeywordIntelligenceView } from '@/components/keywords/KeywordIntelligenceView';
import { LocalSeoView } from '@/components/local-seo/LocalSeoView';
import { TechnicalOnPageSeoView } from '@/components/tech-onpage/TechnicalOnPageSeoView';
import { SpeedOptimizerView } from '@/components/speed/SpeedOptimizerView';
import { ContentStudioView } from '@/components/ContentStudioView';
import { RankCheckerView } from '@/components/RankCheckerView';
import { ReportsCenterView } from '@/components/ReportsCenterView';
import { UnifiedPerformanceView } from '@/components/UnifiedPerformanceView';
import { AutopilotView } from '@/components/AutopilotView';
import { UnifiedSettingsView } from '@/components/UnifiedSettingsView';
import { AdminPanelView } from '@/components/AdminPanelView';
import { TeamView } from '@/components/TeamView';
import { OnboardingWizardModal } from '@/components/OnboardingWizardModal';
import { AddWebsiteModal } from '@/components/AddWebsiteModal';
import { VerifyWebsiteModal } from '@/components/VerifyWebsiteModal';
import { IntegrationsModal } from '@/components/IntegrationsModal';
import { CreateOrgModal } from '@/components/CreateOrgModal';

export default function DashboardPage() {
  const { user, currentOrganization, isLoading: authLoading } = useAuth();
  const toast = useToast();

  // Active navigation tab (default to overview)
  const [activeTab, setActiveTab] = useState<string>('overview');
  const [sidebarOpen, setSidebarOpen] = useState<boolean>(false);
  const [websites, setWebsites] = useState<Website[]>([]);
  const [selectedWebsite, setSelectedWebsite] = useState<Website | null>(null);
  const pendingWebsiteIdRef = useRef<number | null>(null);
  const [isLoadingWebsites, setIsLoadingWebsites] = useState<boolean>(false);
  const [showArchived, setShowArchived] = useState<boolean>(false);
  const [pendingRankKeyword, setPendingRankKeyword] = useState<string | null>(null);
  const [settingsInitialSubTab, setSettingsInitialSubTab] = useState<'profile' | 'billing' | 'team' | 'audit_trail'>('profile');
  const [authScreenMode, setAuthScreenMode] = useState<'login' | 'register' | null>(null);
  const [hasSavedSession, setHasSavedSession] = useState<boolean>(false);

  // Global event listener so any "Upgrade Plan" gate button jumps straight to Settings -> Billing
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const handler = () => {
      setSettingsInitialSubTab('billing');
      setActiveTab('settings');
    };
    window.addEventListener('webseoai:open-billing', handler);
    return () => window.removeEventListener('webseoai:open-billing', handler);
  }, []);

  // Detect saved auth token or direct auth query params on client mount (keeps SSR/static HTML 100% SEO-indexable!)
  useEffect(() => {
    if (typeof window === 'undefined') return;
    if (api.getToken()) {
      setHasSavedSession(true);
    }
    const params = new URLSearchParams(window.location.search);
    if (params.get('auth_error') || params.get('auth') === 'login') {
      setAuthScreenMode('login');
    } else if (params.get('auth') === 'register') {
      setAuthScreenMode('register');
    }
  }, []);

  // Handle OAuth redirect return params (e.g. /?tab=performance&gsc=connected&website_id=3)
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(window.location.search);
    const tab = params.get('tab');
    const gsc = params.get('gsc');
    const ga4 = params.get('ga4');
    const reason = params.get('reason');
    const websiteIdParam = params.get('website_id');

    const validTabs = ['overview', 'websites', 'action_plan', 'audits', 'tech_onpage', 'speed_optimizer', 'keyword_research', 'local_seo', 'competitors', 'content', 'rank_checker', 'live_traffic', 'performance', 'reports', 'autopilot', 'team', 'settings', 'admin'];
    if (tab && validTabs.includes(tab)) {
      setActiveTab(tab);
    }

    if (websiteIdParam) {
      const parsedId = parseInt(websiteIdParam, 10);
      if (!Number.isNaN(parsedId)) {
        pendingWebsiteIdRef.current = parsedId;
      }
    }

    if (gsc === 'connected') {
      toast.success('Google Search Console connected! Click "Sync Data" to pull live search analytics.');
    } else if (gsc === 'error') {
      toast.error(reason || 'Google Search Console authorization failed.');
    } else if (ga4 === 'connected') {
      toast.success('Google Analytics 4 connected! Loading exact real-time visitor traffic...');
    } else if (ga4 === 'error') {
      toast.error(reason || 'Google Analytics 4 authorization failed.');
    }

    if (tab || gsc || ga4 || websiteIdParam || reason) {
      window.history.replaceState({}, '', window.location.pathname);
    }
  }, [toast]);

  // Modals state
  const [isOnboardingModalOpen, setIsOnboardingModalOpen] = useState<boolean>(false);
  const [isAddModalOpen, setIsAddModalOpen] = useState<boolean>(false);
  const [isVerifyModalOpen, setIsVerifyModalOpen] = useState<boolean>(false);
  const [isIntegrationsModalOpen, setIsIntegrationsModalOpen] = useState<boolean>(false);
  const [isCreateOrgModalOpen, setIsCreateOrgModalOpen] = useState<boolean>(false);
  const [activeModalWebsite, setActiveModalWebsite] = useState<Website | null>(null);

  const loadWebsites = useCallback(async () => {
    if (!currentOrganization) return;
    setIsLoadingWebsites(true);
    try {
      const res = await api.get<Website[]>(`/websites?archived=${showArchived ? 1 : 0}`);
      if (res.success && res.data) {
        setWebsites(res.data);
        setSelectedWebsite((prev) => {
          if (pendingWebsiteIdRef.current !== null) {
            const target = res.data!.find((w) => w.id === pendingWebsiteIdRef.current);
            pendingWebsiteIdRef.current = null;
            if (target) return target;
          }
          if (prev && res.data!.some((w) => w.id === prev.id)) {
            return res.data!.find((w) => w.id === prev.id) || prev;
          }
          return res.data!.length > 0 ? res.data![0] : null;
        });
      } else {
        toast.error(res.error?.message || 'Could not load websites.');
      }
    } finally {
      setIsLoadingWebsites(false);
    }
  }, [currentOrganization, showArchived, toast]);

  useEffect(() => {
    if (user && currentOrganization) {
      loadWebsites();
    }
  }, [user, currentOrganization, showArchived, loadWebsites]);

  if (authLoading && hasSavedSession) {
    return (
      <div className="min-h-screen bg-black flex flex-col items-center justify-center text-zinc-400 gap-4">
        <img
          src="/brand/webseoai-icon.png"
          alt="Web SEO AI"
          className="w-16 h-16 object-contain drop-shadow-[0_0_20px_rgba(34,211,238,0.35)]"
        />
        <div className="w-6 h-6 rounded-full border-2 border-emerald-500 border-t-transparent animate-spin" />
        <div className="text-xs font-mono tracking-wider uppercase text-zinc-500">
          Loading Web SEO AI Workspace...
        </div>
      </div>
    );
  }

  if (!user) {
    if (authScreenMode) {
      return (
        <AuthView
          initialMode={authScreenMode}
          onBackToHome={() => setAuthScreenMode(null)}
        />
      );
    }
    return <LandingPage onOpenAuth={(mode) => setAuthScreenMode(mode)} />;
  }

  const handleArchive = async (websiteId: number) => {
    try {
      const res = await api.post(`/websites/${websiteId}/archive`);
      if (res.success) {
        toast.info('Website archived.');
        loadWebsites();
      } else {
        toast.error(res.error?.message || 'Failed to archive website.');
      }
    } catch {
      toast.error('Network error archiving website.');
    }
  };

  const handleRestore = async (websiteId: number) => {
    try {
      const res = await api.post(`/websites/${websiteId}/restore`);
      if (res.success) {
        toast.success('Website restored.');
        loadWebsites();
      } else {
        toast.error(res.error?.message || 'Failed to restore website.');
      }
    } catch {
      toast.error('Network error restoring website.');
    }
  };

  const handleDelete = async (websiteId: number) => {
    if (!confirm('Permanently delete this website and all associated audit data? This cannot be undone.')) {
      return;
    }
    try {
      const res = await api.delete(`/websites/${websiteId}`);
      if (res.success) {
        toast.info('Website deleted.');
        loadWebsites();
      } else {
        toast.error(res.error?.message || 'Failed to delete website.');
      }
    } catch {
      toast.error('Network error deleting website.');
    }
  };

  return (
    <div className="min-h-screen bg-black flex">
      {/* 9-Section Sidebar */}
      <Sidebar
        activeTab={activeTab}
        setActiveTab={setActiveTab}
        isOpen={sidebarOpen}
        onClose={() => setSidebarOpen(false)}
        onOpenCreateOrg={() => setIsCreateOrgModalOpen(true)}
      />

      {/* Main Content Area */}
      <div className="flex-1 lg:pl-72 flex flex-col min-h-screen">
        {/* Top Navbar */}
        <header className="h-16 border-b border-zinc-800/80 bg-zinc-950/70 backdrop-blur sticky top-0 z-30 px-4 sm:px-8 flex items-center justify-between">
          <div className="flex items-center gap-3">
            <button
              onClick={() => setSidebarOpen(true)}
              className="p-2 text-zinc-400 hover:text-zinc-200 hover:bg-zinc-900 rounded-lg lg:hidden transition"
              aria-label="Open navigation menu"
            >
              <Menu className="w-5 h-5" />
            </button>

            <img
              src="/brand/webseoai-icon.png"
              alt="Web SEO AI"
              className="w-7 h-7 object-contain lg:hidden shrink-0"
            />

            {/* Breadcrumb Workspace */}
            <div className="flex items-center gap-2 text-xs">
              <span className="font-semibold text-zinc-400">Workspace</span>
              <span className="text-zinc-600">/</span>
              <span className="font-bold text-zinc-100 flex items-center gap-1.5">
                <Building2 className="w-3.5 h-3.5 text-emerald-400" />
                {currentOrganization?.name || 'Default Workspace'}
              </span>
            </div>
          </div>

          {/* Quick Actions & Website Selector */}
          <div className="flex items-center gap-2.5 sm:gap-3">
            <ThemeToggle variant="compact" />
            {websites.length > 0 && (
              <div className="hidden sm:flex items-center gap-2 bg-zinc-900/80 border border-zinc-800 rounded-xl px-2.5 py-1.5 text-xs">
                <Globe className="w-3.5 h-3.5 text-zinc-500" />
                <select
                  value={selectedWebsite?.id || ''}
                  onChange={(e) => {
                    const match = websites.find((w) => w.id === parseInt(e.target.value, 10));
                    if (match) setSelectedWebsite(match);
                  }}
                  className="bg-transparent text-zinc-200 font-medium text-xs focus:outline-none"
                >
                  {websites.map((w) => (
                    <option key={w.id} value={w.id} className="bg-zinc-900 text-zinc-100">
                      {w.name} ({w.domain})
                    </option>
                  ))}
                </select>
              </div>
            )}

            <button
              onClick={() => setIsOnboardingModalOpen(true)}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-500 rounded-xl shadow transition"
            >
              <Plus className="w-3.5 h-3.5" />
              <span className="hidden sm:inline">Connect Website</span>
            </button>
          </div>
        </header>

        {/* Tab Main Viewport */}
        <main className="flex-1 p-4 sm:p-8 max-w-7xl w-full mx-auto">
          {/* SECTION 1: OVERVIEW (Main Executive Dashboard) */}
          {activeTab === 'overview' && (
            <OverviewView
              website={selectedWebsite}
              onNavigate={(tab) => setActiveTab(tab)}
              onStartOnboarding={() => setIsOnboardingModalOpen(true)}
              onRunAudit={() => setActiveTab('audits')}
            />
          )}

          {/* SECTION 2: MY WEBSITES */}
          {activeTab === 'websites' && (
            <WebsiteListView
              websites={websites}
              isLoading={isLoadingWebsites}
              onOpenAddModal={() => setIsOnboardingModalOpen(true)}
              onOpenVerifyModal={(site) => {
                setActiveModalWebsite(site);
                setIsVerifyModalOpen(true);
              }}
              onOpenIntegrationsModal={(site) => {
                setActiveModalWebsite(site);
                setIsIntegrationsModalOpen(true);
              }}
              onArchiveWebsite={handleArchive}
              onRestoreWebsite={handleRestore}
              onDeleteWebsite={handleDelete}
              showArchived={showArchived}
              setShowArchived={setShowArchived}
              onSelectAuditWebsite={(site) => {
                setSelectedWebsite(site);
                setActiveTab('overview');
              }}
            />
          )}

          {/* SECTION 3: SEO ACTION PLAN */}
          {activeTab === 'action_plan' && (
            <SeoActionPlanView
              website={selectedWebsite}
              onNavigateToContent={() => setActiveTab('content')}
              onNavigateToAudit={() => setActiveTab('audits')}
            />
          )}

          {/* SECTION 4: SITE AUDIT */}
          {activeTab === 'audits' && (
            <AuditOverviewView
              website={selectedWebsite}
              onRefreshWebsites={loadWebsites}
              onNavigateToStrategist={() => setActiveTab('action_plan')}
            />
          )}

          {/* SECTION 4-TECH: ADVANCED TECHNICAL & ON-PAGE SEO OPTIMIZER SUITE */}
          {activeTab === 'tech_onpage' && (
            <TechnicalOnPageSeoView
              website={selectedWebsite}
              onNavigateToActionPlan={() => setActiveTab('action_plan')}
              onNavigateToContent={() => setActiveTab('content')}
            />
          )}

          {/* SECTION 4-SPEED: DEDICATED WEBSITE SPEED LAB & OPTIMIZATION SUITE */}
          {activeTab === 'speed_optimizer' && (
            <SpeedOptimizerView
              website={selectedWebsite}
              onNavigateToActionPlan={() => setActiveTab('action_plan')}
            />
          )}

          {/* SECTION 4A: AI KEYWORD INTELLIGENCE & AUTOMATION */}
          {activeTab === 'keyword_research' && (
            <KeywordIntelligenceView
              website={selectedWebsite}
              onNavigateToActionPlan={() => setActiveTab('action_plan')}
              onNavigateToContent={() => setActiveTab('content')}
              onCheckLiveRank={(kw) => {
                setPendingRankKeyword(kw);
                setActiveTab('rank_checker');
              }}
            />
          )}

          {/* SECTION 4A-2: LOCAL SEO & COMPETITOR LOCAL GAP INTELLIGENCE */}
          {activeTab === 'local_seo' && (
            <LocalSeoView
              website={selectedWebsite}
              onNavigateToActionPlan={() => setActiveTab('action_plan')}
              onNavigateToContent={() => setActiveTab('content')}
            />
          )}

          {/* SECTION 4B: COMPETITOR ANALYSIS */}
          {activeTab === 'competitors' && (
            <CompetitorAnalysisView
              website={selectedWebsite}
              onNavigateToActionPlan={() => setActiveTab('action_plan')}
              onNavigateToContent={() => setActiveTab('content')}
            />
          )}

          {/* SECTION 5: CONTENT STUDIO */}
          {activeTab === 'content' && (
            <ContentStudioView website={selectedWebsite} />
          )}

          {/* SECTION 5B: LIVE GEO-LOCATED RANK CHECKER */}
          {activeTab === 'rank_checker' && (
            <RankCheckerView
              website={selectedWebsite}
              initialKeyword={pendingRankKeyword}
              onConsumeInitialKeyword={() => setPendingRankKeyword(null)}
            />
          )}

          {/* SECTION 6: PERFORMANCE & LIVE TRAFFIC */}
          {(activeTab === 'performance' || activeTab === 'live_traffic') && (
            <UnifiedPerformanceView
              website={selectedWebsite}
              initialSubTab={activeTab === 'live_traffic' ? 'live' : 'gsc'}
              onNavigateToContent={() => setActiveTab('content')}
              onCheckLiveRank={(kw) => {
                setPendingRankKeyword(kw);
                setActiveTab('rank_checker');
              }}
            />
          )}

          {/* SECTION 6B: EXECUTIVE REPORTS & EXPORTS (PDF / CSV) */}
          {activeTab === 'reports' && (
            <ReportsCenterView website={selectedWebsite} />
          )}

          {/* SECTION 7: AUTOPILOT */}
          {activeTab === 'autopilot' && (
            <AutopilotView
              website={selectedWebsite}
              onNavigateToApprovals={() => setActiveTab('action_plan')}
            />
          )}

          {/* SECTION 8: CLIENTS & TEAM */}
          {activeTab === 'team' && (
            <TeamView />
          )}

          {/* SECTION 9: SETTINGS & BILLING */}
          {activeTab === 'settings' && (
            <UnifiedSettingsView
              selectedWebsite={selectedWebsite}
              initialSubTab={settingsInitialSubTab}
            />
          )}

          {/* SECTION 10: PLATFORM SUPER ADMIN CONTROL PANEL */}
          {activeTab === 'admin' && (
            <AdminPanelView />
          )}
        </main>
      </div>

      {/* Guided Onboarding Wizard Modal */}
      <OnboardingWizardModal
        isOpen={isOnboardingModalOpen}
        onClose={() => setIsOnboardingModalOpen(false)}
        onCompleted={(newSite) => {
          loadWebsites();
          setSelectedWebsite(newSite);
          setActiveTab('overview');
        }}
      />

      {/* Verification & Integration Modals */}
      <VerifyWebsiteModal
        website={activeModalWebsite}
        isOpen={isVerifyModalOpen}
        onClose={() => {
          setIsVerifyModalOpen(false);
          setActiveModalWebsite(null);
        }}
        onVerified={() => loadWebsites()}
      />

      <IntegrationsModal
        website={activeModalWebsite}
        isOpen={isIntegrationsModalOpen}
        onClose={() => {
          setIsIntegrationsModalOpen(false);
          setActiveModalWebsite(null);
        }}
        onRefreshWebsite={() => loadWebsites()}
      />

      <CreateOrgModal
        isOpen={isCreateOrgModalOpen}
        onClose={() => setIsCreateOrgModalOpen(false)}
      />
    </div>
  );
}
