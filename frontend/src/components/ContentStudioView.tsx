'use client';

import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  FileText,
  Plus,
  Sparkles,
  Layers,
  CheckCircle2,
  AlertCircle,
  ExternalLink,
  BookOpen,
  Edit3,
  HelpCircle,
  BarChart2,
  X,
  History,
  ShieldCheck,
  Send,
  Save,
  DollarSign,
  Cpu,
  Target,
  Rocket,
  Image as ImageIcon,
  Eye,
  Calendar,
  Wand2,
  Link2,
  RefreshCw,
  Palette,
  Upload,
  Copy,
  Check,
  TrendingUp,
  Search,
} from 'lucide-react';
import {
  Website,
  ContentBrief,
  ContentArticle,
  AiUsageSummary,
  ContentBrandKit,
  BlogKeywordOpportunity,
  BlogPublishingChannel,
  ArticleSeoAudit,
  ArticleBannerConfig,
} from '@/types';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { usePlanCapabilities } from '@/lib/planCapabilities';
import { UpgradeGateCard } from './UpgradeGateCard';
import { BlogBannerDesigner } from './content-studio/BlogBannerDesigner';
import { BlogLivePreview } from './content-studio/BlogLivePreview';
import { PublishBlogModal } from './content-studio/PublishBlogModal';
import { detectGraphicThemeFromTopic, generateBannerDataUrlOffscreen } from './content-studio/bannerCanvasRenderer';

interface ContentStudioViewProps {
  website: Website | null;
}

const SOURCE_BADGES: Record<string, string> = {
  competitor_content_gap: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
  competitor_keyword: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
  keyword_intelligence: 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
  gsc_refresh: 'bg-violet-500/15 text-violet-300 border-violet-500/30',
};

const STATUS_BADGES: Record<string, string> = {
  draft: 'bg-zinc-800 text-zinc-300 border-zinc-700',
  in_review: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
  approved: 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
  ready_for_publish: 'bg-blue-500/15 text-blue-300 border-blue-500/30',
  scheduled: 'bg-violet-500/15 text-violet-300 border-violet-500/30',
  published: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
  rejected: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
};

export function ContentStudioView({ website }: ContentStudioViewProps) {
  const toast = useToast();
  const { has, planName } = usePlanCapabilities();
  const canUseContentStudio = has('ai_content_studio');
  const logoUploadRef = useRef<HTMLInputElement | null>(null);

  const [activeTab, setActiveTab] = useState<'pipeline' | 'workbench' | 'briefs' | 'calendar' | 'tools' | 'usage'>('pipeline');
  const [workbenchView, setWorkbenchView] = useState<'editor' | 'banner' | 'preview' | 'revisions'>('editor');

  // Core records
  const [briefs, setBriefs] = useState<ContentBrief[]>([]);
  const [articles, setArticles] = useState<ContentArticle[]>([]);
  const [opportunities, setOpportunities] = useState<BlogKeywordOpportunity[]>([]);
  const [oppCounts, setOppCounts] = useState<Record<string, number>>({});
  const [brandKit, setBrandKit] = useState<ContentBrandKit | null>(null);
  const [channels, setChannels] = useState<BlogPublishingChannel[]>([]);
  const [usageStats, setUsageStats] = useState<AiUsageSummary | null>(null);
  const [isLoading, setIsLoading] = useState(false);

  // Keyword -> Blog Generator state
  const [sourceFilter, setSourceFilter] = useState<string>('all');
  const [searchOpp, setSearchOpp] = useState('');
  const [customKeyword, setCustomKeyword] = useState('');
  const [customIntent, setCustomIntent] = useState<'informational' | 'commercial' | 'transactional' | 'navigational'>('informational');
  const [customWordCount, setCustomWordCount] = useState(600);
  const [generatingKeywordId, setGeneratingKeywordId] = useState<string | null>(null);

  // Brand Kit Modal
  const [showBrandKitModal, setShowBrandKitModal] = useState(false);
  const [kitDraft, setKitDraft] = useState<ContentBrandKit | null>(null);
  const [isSavingKit, setIsSavingKit] = useState(false);

  // Brief Modal & Detail
  const [isBriefModalOpen, setIsBriefModalOpen] = useState(false);
  const [briefTopic, setBriefTopic] = useState('');
  const [briefIntent, setBriefIntent] = useState<'informational' | 'commercial' | 'transactional' | 'navigational'>('informational');
  const [briefWordCount, setBriefWordCount] = useState(600);
  const [isGeneratingBrief, setIsGeneratingBrief] = useState(false);
  const [activeBrief, setActiveBrief] = useState<ContentBrief | null>(null);

  // Workbench Active Article Editor state
  const [activeArticle, setActiveArticle] = useState<ContentArticle | null>(null);
  const [isDraftingArticle, setIsDraftingArticle] = useState(false);
  const [editTitle, setEditTitle] = useState('');
  const [editSlug, setEditSlug] = useState('');
  const [editKeyword, setEditKeyword] = useState('');
  const [editMeta, setEditMeta] = useState('');
  const [editCategory, setEditCategory] = useState('');
  const [editBody, setEditBody] = useState('');
  const [editScheduledFor, setEditScheduledFor] = useState('');
  const [liveSeoAudit, setLiveSeoAudit] = useState<ArticleSeoAudit | null>(null);
  const [isEvaluatingSeo, setIsEvaluatingSeo] = useState(false);
  const [isSavingArticle, setIsSavingArticle] = useState(false);
  const [isSavingBanner, setIsSavingBanner] = useState(false);
  const [assistingAction, setAssistingAction] = useState<string | null>(null);
  const [showPublishModal, setShowPublishModal] = useState(false);
  const [copiedHtml, setCopiedHtml] = useState(false);

  // Quick SEO Tools state
  const [toolTopic, setToolTopic] = useState('');
  const [titleMetaCandidates, setTitleMetaCandidates] = useState<any[]>([]);
  const [faqs, setFaqs] = useState<any[]>([]);
  const [contentGaps, setContentGaps] = useState<any[]>([]);
  const [isGeneratingTool, setIsGeneratingTool] = useState(false);

  const openArticleInWorkbench = useCallback((article: ContentArticle, targetView: 'editor' | 'banner' | 'preview' | 'revisions' = 'editor') => {
    setActiveArticle(article);
    setEditTitle(article.title || '');
    setEditSlug(article.slug || '');
    setEditKeyword(article.target_keyword || article.brief?.target_keyword || '');
    setEditMeta(article.meta_description || '');
    setEditCategory(article.category || 'Guides & Insights');
    setEditBody(article.content_body || '');
    setEditScheduledFor(article.scheduled_for ? article.scheduled_for.slice(0, 16) : '');
    setLiveSeoAudit(article.seo_audit_breakdown || null);
    setWorkbenchView(targetView);
    setActiveTab('workbench');
  }, []);

  const loadData = useCallback(async () => {
    if (!website) return;
    setIsLoading(true);
    try {
      const [briefsRes, articlesRes, oppRes, pubRes, usageRes] = await Promise.all([
        api.get<ContentBrief[]>(`/websites/${website.id}/content/briefs`),
        api.get<ContentArticle[]>(`/websites/${website.id}/content/articles`),
        api.get<{ total_opportunities: number; counts_by_source: Record<string, number>; items: BlogKeywordOpportunity[] }>(
          `/websites/${website.id}/content/keyword-opportunities`
        ),
        api.get<{ brand_kit: ContentBrandKit; channels: BlogPublishingChannel[] }>(
          `/websites/${website.id}/content/publishing-channels`
        ),
        api.get<AiUsageSummary>(`/websites/${website.id}/ai/usage`),
      ]);

      if (briefsRes.success && briefsRes.data) setBriefs(briefsRes.data);
      if (articlesRes.success && articlesRes.data) {
        setArticles(articlesRes.data);
        if (!activeArticle && articlesRes.data.length > 0) {
          const first = articlesRes.data[0];
          setActiveArticle(first);
          setEditTitle(first.title || '');
          setEditSlug(first.slug || '');
          setEditKeyword(first.target_keyword || '');
          setEditMeta(first.meta_description || '');
          setEditCategory(first.category || 'Guides & Insights');
          setEditBody(first.content_body || '');
          setEditScheduledFor(first.scheduled_for ? first.scheduled_for.slice(0, 16) : '');
          setLiveSeoAudit(first.seo_audit_breakdown || null);
        }
      }
      if (oppRes.success && oppRes.data) {
        setOpportunities(oppRes.data.items || []);
        setOppCounts(oppRes.data.counts_by_source || {});
      }
      if (pubRes.success && pubRes.data) {
        setBrandKit(pubRes.data.brand_kit);
        setKitDraft(pubRes.data.brand_kit);
        setChannels(pubRes.data.channels || []);
      }
      if (usageRes.success && usageRes.data) setUsageStats(usageRes.data);
    } catch {
      toast.error('Could not load Content Studio workspace.');
    } finally {
      setIsLoading(false);
    }
  }, [website, toast]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  if (!website) {
    return (
      <div className="p-12 text-center text-zinc-500 bg-zinc-950 border border-zinc-800/80 rounded-2xl">
        <FileText className="w-8 h-8 text-zinc-600 mx-auto mb-2" />
        <p className="text-sm font-semibold text-zinc-300">No Website Selected</p>
        <p className="text-xs text-zinc-500 mt-1">Select a website from the top bar to open Content Studio.</p>
      </div>
    );
  }

  if (!canUseContentStudio) {
    return (
      <div className="space-y-6">
        <UpgradeGateCard
          title="Unlock AI Content Studio & Bespoke Blog Banner Designer"
          description="Generate natural 500–700 word SEO blog posts grounded in your website's keyword gaps, design custom 1200×630 topic banners stamped with your original website logo, preview live, and auto-publish."
          requiredPlan="starter"
          currentPlanName={planName}
          highlights={[
            '10 AI SEO blog articles/month on Starter (100/mo on Agency Pro)',
            'Gemini AI custom topic banner designer with original website logo',
            'BlogPosting + FAQPage JSON-LD schema & internal links',
            'Live website blog page preview + 1-Click publish (Agency Pro)',
          ]}
        />
      </div>
    );
  }

  /* =========================================================================
   * HANDLERS
   * ========================================================================= */

  const handleGenerateFullBlog = async (payload: {
    id: string;
    keyword: string;
    search_intent?: string;
    target_word_count?: number;
    source_type?: string;
    source_metadata?: Record<string, any>;
    tone?: string;
  }) => {
    if (!payload.keyword.trim()) {
      toast.error('Enter a keyword or select a researched opportunity.');
      return;
    }
    setGeneratingKeywordId(payload.id);
    try {
      const res = await api.post<{ brief: ContentBrief; article: ContentArticle }>(
        `/websites/${website.id}/content/generate-blog`,
        {
          keyword: payload.keyword.trim(),
          search_intent: payload.search_intent || 'informational',
          target_word_count: payload.target_word_count || 1500,
          source_type: payload.source_type || 'manual',
          source_metadata: payload.source_metadata || null,
          tone: payload.tone || undefined,
        }
      );

      if (res.success && res.data?.article) {
        let createdArticle = res.data.article;
        // Generate bespoke topic-specific AI banner artwork (Gemini Image API + topic palette fallback)
        // and composite with the website's CORS-free original logo!
        let aiArtworkUri: string | null = null;
        let aiTheme = createdArticle.banner_config?.graphic_theme || detectGraphicThemeFromTopic(`${createdArticle.target_keyword || ''} ${createdArticle.title} ${createdArticle.category || ''}`);
        let aiPalette: { primary?: string; accent?: string; background?: string } = {};
        try {
          const artRes = await api.post<{
            artwork_data_uri: string | null;
            graphic_theme?: ArticleBannerConfig['graphic_theme'];
            palette?: { primary: string; accent: string; background: string };
          }>(`/websites/${website.id}/content/generate-banner-artwork`, {
            title: createdArticle.title,
            keyword: createdArticle.target_keyword || payload.keyword,
            category: createdArticle.category || '',
          });
          if (artRes.success && artRes.data) {
            aiArtworkUri = artRes.data.artwork_data_uri || null;
            if (artRes.data.graphic_theme) aiTheme = artRes.data.graphic_theme;
            if (artRes.data.palette) aiPalette = artRes.data.palette;
          }
        } catch {
          // Graceful fallback to bespoke 14-theme topic vector scene
        }

        const baseCfg = createdArticle.banner_config;
        const bannerCfg: ArticleBannerConfig = {
          template: baseCfg?.template || brandKit?.default_banner_template || 'editorial_dark',
          graphic_theme: aiTheme,
          headline: baseCfg?.headline || createdArticle.title,
          subtitle: baseCfg?.subtitle || `Practical Guide • ${createdArticle.target_keyword || website.name}`,
          badge_text: baseCfg?.badge_text || (createdArticle.category || 'SEO GUIDE').toUpperCase(),
          reading_time: baseCfg?.reading_time || `${Math.max(1, Math.ceil((createdArticle.word_count || 600) / 200))} min read`,
          brand_name: baseCfg?.brand_name || brandKit?.brand_name || website.name,
          domain: (baseCfg?.domain || website.domain).replace(/^www\./i, ''),
          logo_url: baseCfg?.logo_url ?? brandKit?.logo_url ?? null,
          logo_data_uri: baseCfg?.logo_data_uri ?? brandKit?.logo_data_uri ?? null,
          ai_artwork_url: aiArtworkUri,
          primary_color: aiPalette.primary || baseCfg?.primary_color || brandKit?.primary_color || '#10b981',
          accent_color: aiPalette.accent || baseCfg?.accent_color || brandKit?.accent_color || '#3b82f6',
          background_color: aiPalette.background || baseCfg?.background_color || brandKit?.background_color || '#09090b',
          author_name: baseCfg?.author_name || brandKit?.author_name || `${website.name} Editorial Team`,
        };
        const bannerPng = await generateBannerDataUrlOffscreen(bannerCfg);
        if (bannerPng) {
          const bRes = await api.post<ContentArticle>(`/content/articles/${createdArticle.id}/banner`, {
            banner_config: bannerCfg,
            banner_image_data: bannerPng,
          });
          if (bRes.success && bRes.data) {
            createdArticle = { ...createdArticle, banner_config: bRes.data.banner_config, banner_image_data: bRes.data.banner_image_data };
          }
        }
        toast.success('Natural SEO blog post + custom topic-designed banner + original logo generated!');
        setCustomKeyword('');
        openArticleInWorkbench(createdArticle, 'editor');
        loadData();
      } else {
        toast.error(res.error?.message || 'Could not generate blog post.');
      }
    } catch {
      toast.error('Network error while generating blog post.');
    } finally {
      setGeneratingKeywordId(null);
    }
  };

  const handleSaveBrandKit = async (overrideKit?: Partial<ContentBrandKit>) => {
    const target = { ...(kitDraft || brandKit || {}), ...(overrideKit || {}) };
    setIsSavingKit(true);
    try {
      const res = await api.put<ContentBrandKit>(`/websites/${website.id}/content/brand-kit`, target);
      if (res.success && res.data) {
        setBrandKit(res.data);
        setKitDraft(res.data);
        setShowBrandKitModal(false);
        toast.success('Company Brand Kit saved! Banners & live blog previews will use your brand.');
      } else {
        toast.error(res.error?.message || 'Failed to save brand kit.');
      }
    } catch {
      toast.error('Network error saving brand kit.');
    } finally {
      setIsSavingKit(false);
    }
  };

  const handleBrandKitLogoUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      const uri = String(reader.result || '');
      if (uri) {
        setKitDraft((prev) => (prev ? { ...prev, logo_url: uri } : prev));
      }
    };
    reader.readAsDataURL(file);
  };

  const handleCreateBrief = async () => {
    if (!briefTopic.trim()) {
      toast.error('Please enter a target keyword or topic.');
      return;
    }
    setIsGeneratingBrief(true);
    try {
      const res = await api.post<ContentBrief>(`/websites/${website.id}/content/briefs`, {
        topic: briefTopic,
        search_intent: briefIntent,
        target_word_count: briefWordCount,
      });
      if (res.success && res.data) {
        toast.success('SERP-grounded Content Brief synthesized!');
        setBriefTopic('');
        setIsBriefModalOpen(false);
        setActiveBrief(res.data);
        loadData();
      } else {
        toast.error(res.error?.message || 'Could not generate brief.');
      }
    } catch {
      toast.error('Network error creating brief.');
    } finally {
      setIsGeneratingBrief(false);
    }
  };

  const handleDraftFromBrief = async (briefId: number) => {
    setIsDraftingArticle(true);
    try {
      const res = await api.post<ContentArticle>(`/websites/${website.id}/content/articles`, {
        content_brief_id: briefId,
      });
      if (res.success && res.data) {
        toast.success('Natural blog draft created! Ready for Banner Design & Live Preview.');
        setActiveBrief(null);
        openArticleInWorkbench(res.data, 'editor');
        loadData();
      } else {
        toast.error(res.error?.message || 'Could not draft article.');
      }
    } catch {
      toast.error('Network error drafting article.');
    } finally {
      setIsDraftingArticle(false);
    }
  };

  const handleSelectArticle = async (article: ContentArticle) => {
    openArticleInWorkbench(article, 'editor');
    try {
      const res = await api.get<ContentArticle>(`/content/articles/${article.id}`);
      if (res.success && res.data) {
        openArticleInWorkbench(res.data, workbenchView);
      }
    } catch {
      // Keep list data
    }
  };

  const handleSaveArticle = async () => {
    if (!activeArticle) return;
    setIsSavingArticle(true);
    try {
      const res = await api.put<ContentArticle>(`/content/articles/${activeArticle.id}`, {
        title: editTitle,
        slug: editSlug,
        target_keyword: editKeyword,
        meta_description: editMeta,
        category: editCategory,
        content_body: editBody,
        scheduled_for: editScheduledFor || null,
        change_summary: `Studio edit v${activeArticle.version + 1}`,
      });
      if (res.success && res.data) {
        toast.success('Saved & Live SEO score recalculated!');
        setActiveArticle(res.data);
        setLiveSeoAudit(res.data.seo_audit_breakdown || null);
        loadData();
      } else {
        toast.error(res.error?.message || 'Could not save article.');
      }
    } catch {
      toast.error('Network error saving article.');
    } finally {
      setIsSavingArticle(false);
    }
  };

  const handleEvaluateLiveSeo = async () => {
    if (!activeArticle) return;
    setIsEvaluatingSeo(true);
    try {
      const res = await api.post<ArticleSeoAudit>(`/content/articles/${activeArticle.id}/evaluate-seo`, {
        title: editTitle,
        meta_description: editMeta,
        content_body: editBody,
        target_keyword: editKeyword,
      });
      if (res.success && res.data) {
        setLiveSeoAudit(res.data);
        toast.success(`Live SEO Score: ${res.data.seo_score}/100 • Naturalness: ${res.data.naturalness_score}/100`);
      }
    } catch {
      toast.error('Could not evaluate SEO score.');
    } finally {
      setIsEvaluatingSeo(false);
    }
  };

  const handleAiAssist = async (action: 'humanize' | 'expand' | 'inject_links' | 'add_faq' | 'regenerate_schema') => {
    if (!activeArticle) return;
    setAssistingAction(action);
    try {
      const res = await api.post<{ summary: string; article: ContentArticle }>(
        `/content/articles/${activeArticle.id}/assist`,
        { action }
      );
      if (res.success && res.data?.article) {
        const updated = res.data.article;
        setActiveArticle(updated);
        setEditBody(updated.content_body);
        setLiveSeoAudit(updated.seo_audit_breakdown || null);
        toast.success(res.data.summary || 'AI editorial improvement applied!');
        loadData();
      } else {
        toast.error(res.error?.message || 'AI assist action failed.');
      }
    } catch {
      toast.error('Network error running AI assist.');
    } finally {
      setAssistingAction(null);
    }
  };

  const handleSaveBanner = async (config: ArticleBannerConfig, dataUrl: string) => {
    if (!activeArticle) return;
    setIsSavingBanner(true);
    try {
      const res = await api.post<ContentArticle>(`/content/articles/${activeArticle.id}/banner`, {
        banner_config: config,
        banner_image_data: dataUrl,
      });
      if (res.success && res.data) {
        setActiveArticle(res.data);
        toast.success('Branded blog banner saved! Check Live Website Preview to see it live.');
        loadData();
      } else {
        toast.error(res.error?.message || 'Could not save banner.');
      }
    } catch {
      toast.error('Network error saving banner.');
    } finally {
      setIsSavingBanner(false);
    }
  };

  const handleUpdateArticleStatus = async (status: string) => {
    if (!activeArticle) return;
    try {
      const res = await api.post<ContentArticle>(`/content/articles/${activeArticle.id}/status`, {
        status,
        scheduled_for: status === 'scheduled' && editScheduledFor ? editScheduledFor : undefined,
      });
      if (res.success && res.data) {
        toast.success(`Article status updated to: ${status.replace('_', ' ')}`);
        setActiveArticle(res.data);
        loadData();
      } else {
        toast.error(res.error?.message || 'Status update failed.');
      }
    } catch {
      toast.error('Network error updating status.');
    }
  };

  const handlePublishLive = async (payload: {
    permission_granted: boolean;
    channel: 'wordpress_rest' | 'shopify_blog' | 'custom_webhook';
    publish_status: 'publish' | 'draft';
    include_schema: boolean;
    upload_banner: boolean;
  }) => {
    if (!activeArticle) return { success: false, error: 'No active article.' };
    try {
      // Auto-capture & persist 1200x630 topic-graphic banner right before publish if missing
      if (payload.upload_banner && !activeArticle.banner_image_data) {
        const baseCfg = activeArticle.banner_config;
        const cfg: ArticleBannerConfig = {
          template: baseCfg?.template || brandKit?.default_banner_template || 'editorial_dark',
          graphic_theme: baseCfg?.graphic_theme || detectGraphicThemeFromTopic(`${editKeyword || activeArticle.target_keyword || ''} ${editTitle}`),
          headline: baseCfg?.headline || editTitle || activeArticle.title,
          subtitle: baseCfg?.subtitle || `Practical Guide • ${editKeyword || activeArticle.target_keyword || website.name}`,
          badge_text: baseCfg?.badge_text || (editCategory || 'SEO GUIDE').toUpperCase(),
          reading_time: baseCfg?.reading_time || `${Math.max(1, Math.ceil((activeArticle.word_count || 600) / 200))} min read`,
          brand_name: baseCfg?.brand_name || brandKit?.brand_name || website.name,
          domain: (baseCfg?.domain || website.domain).replace(/^www\./i, ''),
          logo_url: baseCfg?.logo_url ?? brandKit?.logo_url ?? null,
          logo_data_uri: baseCfg?.logo_data_uri ?? brandKit?.logo_data_uri ?? null,
          ai_artwork_url: baseCfg?.ai_artwork_url ?? null,
          primary_color: baseCfg?.primary_color || brandKit?.primary_color || '#10b981',
          accent_color: baseCfg?.accent_color || brandKit?.accent_color || '#3b82f6',
          background_color: baseCfg?.background_color || brandKit?.background_color || '#09090b',
          author_name: baseCfg?.author_name || brandKit?.author_name || `${website.name} Editorial Team`,
        };
        const autoPng = await generateBannerDataUrlOffscreen(cfg);
        if (autoPng) {
          await api.post<ContentArticle>(`/content/articles/${activeArticle.id}/banner`, {
            banner_config: cfg,
            banner_image_data: autoPng,
          });
        }
      }

      const res = await api.post<any>(`/content/articles/${activeArticle.id}/publish`, payload);
      if (res.success && res.data) {
        if (res.data.article) {
          setActiveArticle(res.data.article);
        }
        toast.success(res.data.message || 'Published directly to your website blog!');
        loadData();
        return {
          success: true,
          published_url: res.data.published_url,
          message: res.data.message,
        };
      }
      return {
        success: false,
        error: res.error?.message || 'Publishing failed.',
      };
    } catch {
      return { success: false, error: 'Network error while publishing to website.' };
    }
  };

  const handleCopyCleanMarkdown = () => {
    navigator.clipboard.writeText(editBody);
    setCopiedHtml(true);
    toast.success('Copied blog Markdown to clipboard.');
    setTimeout(() => setCopiedHtml(false), 1800);
  };

  // Tools handlers
  const handleGenerateTitleMeta = async () => {
    if (!toolTopic.trim()) return;
    setIsGeneratingTool(true);
    try {
      const res = await api.post<{ candidates: any[] }>(`/websites/${website.id}/content/generate-titles-meta`, {
        topic: toolTopic,
      });
      if (res.success && res.data) {
        setTitleMetaCandidates(res.data.candidates);
        toast.success('SEO Title & Meta Description variants generated!');
      }
    } catch {
      toast.error('Failed to generate titles.');
    } finally {
      setIsGeneratingTool(false);
    }
  };

  const handleGenerateFaq = async () => {
    if (!toolTopic.trim()) return;
    setIsGeneratingTool(true);
    try {
      const res = await api.post<{ faq: any[] }>(`/websites/${website.id}/content/generate-faq`, {
        topic: toolTopic,
      });
      if (res.success && res.data) {
        setFaqs(res.data.faq);
        toast.success('Structured FAQs generated!');
      }
    } catch {
      toast.error('Failed to generate FAQs.');
    } finally {
      setIsGeneratingTool(false);
    }
  };

  const handleAnalyzeGaps = async () => {
    setIsGeneratingTool(true);
    try {
      const res = await api.post<{ gaps: any[] }>(`/websites/${website.id}/content/gaps`);
      if (res.success && res.data) {
        setContentGaps(res.data.gaps);
        toast.success('Site content gaps analyzed!');
      }
    } catch {
      toast.error('Failed to analyze gaps.');
    } finally {
      setIsGeneratingTool(false);
    }
  };

  const filteredOpps = opportunities.filter((o) => {
    const matchesSource = sourceFilter === 'all' || o.source === sourceFilter;
    const q = searchOpp.trim().toLowerCase();
    const matchesSearch = !q || o.keyword.toLowerCase().includes(q) || o.suggested_blog_title.toLowerCase().includes(q);
    return matchesSource && matchesSearch;
  });

  const connectedChannelsCount = channels.filter((c) => c.connected).length;
  const publishedCount = articles.filter((a) => a.status === 'published').length;

  return (
    <div className="space-y-6">
      {/* Studio Top Hero Header */}
      <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2.5 flex-wrap">
            <div className="w-9 h-9 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center">
              <Sparkles className="w-5 h-5 text-emerald-400" />
            </div>
            <h2 className="text-xl font-bold text-white tracking-tight">Pro AI Content Studio &amp; Blog Publisher</h2>
            <span className="text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
              Natural SEO + Branded Banners + 1-Click Publish
            </span>
          </div>
          <p className="text-xs text-zinc-400 mt-1.5">
            Turn competitor-analyzed keywords into human-sounding SEO blog posts with company-branded cover banners, live website preview, and permission-gated 1-click publishing for <strong className="text-zinc-200">{website.name}</strong>.
          </p>
        </div>

        <div className="flex items-center gap-2.5 flex-wrap">
          <button
            type="button"
            onClick={() => {
              setKitDraft(brandKit);
              setShowBrandKitModal(true);
            }}
            className="px-3.5 py-2 rounded-xl text-xs font-semibold bg-zinc-900 border border-zinc-700 text-zinc-200 hover:bg-zinc-800 flex items-center gap-2"
          >
            {brandKit?.logo_url ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={brandKit.logo_url} alt="" className="w-4 h-4 rounded object-contain" />
            ) : (
              <Palette className="w-3.5 h-3.5 text-emerald-400" />
            )}
            Company Brand Kit
          </button>

          <button
            type="button"
            onClick={loadData}
            className="px-3 py-2 rounded-xl text-xs font-medium bg-zinc-900 border border-zinc-800 text-zinc-300 hover:bg-zinc-800 flex items-center gap-1.5"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${isLoading ? 'animate-spin' : ''}`} /> Refresh
          </button>
        </div>
      </div>

      {/* KPI Strip */}
      <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
        <div className="bg-zinc-950 border border-zinc-800/80 rounded-xl p-3.5">
          <div className="text-[11px] text-zinc-400">Researched Keywords</div>
          <div className="text-xl font-bold text-white mt-0.5">{opportunities.length}</div>
          <div className="text-[10px] text-emerald-400 mt-0.5">Competitor + KI + GSC</div>
        </div>
        <div className="bg-zinc-950 border border-zinc-800/80 rounded-xl p-3.5">
          <div className="text-[11px] text-zinc-400">SEO Briefs</div>
          <div className="text-xl font-bold text-white mt-0.5">{briefs.length}</div>
          <div className="text-[10px] text-zinc-500 mt-0.5">SERP-grounded outlines</div>
        </div>
        <div className="bg-zinc-950 border border-zinc-800/80 rounded-xl p-3.5">
          <div className="text-[11px] text-zinc-400">Blog Drafts &amp; Articles</div>
          <div className="text-xl font-bold text-white mt-0.5">{articles.length}</div>
          <div className="text-[10px] text-cyan-400 mt-0.5">{publishedCount} published live</div>
        </div>
        <div className="bg-zinc-950 border border-zinc-800/80 rounded-xl p-3.5">
          <div className="text-[11px] text-zinc-400">Company Brand Kit</div>
          <div className="text-sm font-bold text-white mt-1 truncate flex items-center gap-1.5">
            <span
              className="w-3 h-3 rounded-full shrink-0 border border-white/20"
              style={{ backgroundColor: brandKit?.primary_color || '#10b981' }}
            />
            {brandKit?.logo_url ? 'Logo Ready' : 'Set Logo'}
          </div>
          <div className="text-[10px] text-zinc-500 mt-0.5 truncate">{brandKit?.brand_name || website.name}</div>
        </div>
        <div className="bg-zinc-950 border border-zinc-800/80 rounded-xl p-3.5">
          <div className="text-[11px] text-zinc-400">Blog Publish Channels</div>
          <div className="text-xl font-bold text-white mt-0.5">{connectedChannelsCount}</div>
          <div className={`text-[10px] mt-0.5 ${connectedChannelsCount > 0 ? 'text-emerald-400' : 'text-amber-400'}`}>
            {connectedChannelsCount > 0 ? '1-Click Publish Ready' : 'Connect WP/Shopify/Webhook'}
          </div>
        </div>
      </div>

      {/* Main Navigation Tabs */}
      <div className="flex items-center gap-1.5 overflow-x-auto pb-1 border-b border-zinc-800/80">
        {[
          { id: 'pipeline', label: 'Keyword → Blog Writer', icon: Target, badge: opportunities.length },
          { id: 'workbench', label: 'Blog Studio & Live Preview', icon: Edit3, badge: articles.length },
          { id: 'briefs', label: 'SEO Briefs', icon: Layers, badge: briefs.length },
          { id: 'calendar', label: 'Content Calendar', icon: Calendar, badge: publishedCount },
          { id: 'tools', label: 'Quick SEO Tools', icon: Sparkles },
          { id: 'usage', label: 'AI Usage & Costs', icon: BarChart2 },
        ].map((tab) => {
          const Icon = tab.icon;
          const active = activeTab === tab.id;
          return (
            <button
              key={tab.id}
              type="button"
              onClick={() => setActiveTab(tab.id as any)}
              className={`px-3.5 py-2.5 rounded-xl text-xs font-semibold flex items-center gap-2 whitespace-nowrap transition-all ${
                active
                  ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/40'
                  : 'text-zinc-400 hover:text-zinc-200 hover:bg-zinc-900 border border-transparent'
              }`}
            >
              <Icon className="w-3.5 h-3.5" />
              {tab.label}
              {typeof tab.badge === 'number' && tab.badge > 0 && (
                <span className="text-[10px] px-1.5 py-0.5 rounded-full bg-zinc-900 text-zinc-300 border border-zinc-700">
                  {tab.badge}
                </span>
              )}
            </button>
          );
        })}
      </div>

      {/* =====================================================================
       * TAB 1: KEYWORD -> NATURAL BLOG PIPELINE (Competitor + KI + GSC + Custom)
       * ===================================================================== */}
      {activeTab === 'pipeline' && (
        <div className="space-y-6">
          {/* Custom Keyword 1-Click Natural Blog Writer */}
          <div className="bg-zinc-950 border border-emerald-500/30 rounded-2xl p-5 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 className="text-sm font-bold text-white flex items-center gap-2">
                  <Wand2 className="w-4 h-4 text-emerald-400" />
                  1-Click Natural SEO Blog Post Generator
                </h3>
                <p className="text-xs text-zinc-400 mt-0.5">
                  Enter any target keyword — generates a SERP-grounded brief, natural human-sounding blog post (zero AI clichés), company-branded 1200×630 banner config, and Article + FAQ Schema in one click.
                </p>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
              <div className="md:col-span-5">
                <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Target SEO Keyword / Topic</label>
                <input
                  type="text"
                  value={customKeyword}
                  onChange={(e) => setCustomKeyword(e.target.value)}
                  placeholder="e.g., home nursing care cost in dhaka"
                  className="w-full px-3.5 py-2.5 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
                />
              </div>
              <div className="md:col-span-2">
                <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Search Intent</label>
                <select
                  value={customIntent}
                  onChange={(e) => setCustomIntent(e.target.value as any)}
                  className="w-full px-3 py-2.5 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
                >
                  <option value="informational">Informational</option>
                  <option value="commercial">Commercial</option>
                  <option value="transactional">Transactional</option>
                  <option value="navigational">Navigational</option>
                </select>
              </div>
              <div className="md:col-span-2">
                <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Word Target</label>
                <select
                  value={customWordCount}
                  onChange={(e) => setCustomWordCount(Number(e.target.value))}
                  className="w-full px-3 py-2.5 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
                >
                  <option value={600}>500–700 words (Standard)</option>
                  <option value={950}>800–1,000 words</option>
                  <option value={1400}>1,200–1,500 words</option>
                  <option value={2000}>1,800–2,200 words</option>
                </select>
              </div>
              <div className="md:col-span-3 flex items-end">
                <button
                  type="button"
                  disabled={generatingKeywordId !== null}
                  onClick={() =>
                    handleGenerateFullBlog({
                      id: 'custom_kw',
                      keyword: customKeyword,
                      search_intent: customIntent,
                      target_word_count: customWordCount,
                      source_type: 'manual',
                    })
                  }
                  className="w-full py-2.5 px-4 rounded-xl text-xs font-bold bg-gradient-to-r from-emerald-500 to-teal-400 text-zinc-950 hover:opacity-95 disabled:opacity-50 flex items-center justify-center gap-1.5"
                >
                  {generatingKeywordId === 'custom_kw' ? (
                    <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                  ) : (
                    <Sparkles className="w-3.5 h-3.5" />
                  )}
                  {generatingKeywordId === 'custom_kw' ? 'Writing Natural Blog...' : 'Write Natural Blog + Banner'}
                </button>
              </div>
            </div>
          </div>

          {/* Competitor-Analyzed & Researched Keyword Opportunities Pool */}
          <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-5 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-sm font-bold text-white flex items-center gap-2">
                  <TrendingUp className="w-4 h-4 text-amber-400" />
                  Competitor-Analyzed &amp; Researched Blog Keyword Queue
                </h3>
                <p className="text-xs text-zinc-400 mt-0.5">
                  Automatically pulled from Competitor Keyword Gaps, Competitor Content Gaps, Keyword Intelligence, and GSC Striking-Distance queries. Click any keyword to write a natural blog post + branded banner.
                </p>
              </div>

              <div className="flex items-center gap-2 flex-wrap">
                <div className="relative">
                  <Search className="w-3.5 h-3.5 text-zinc-500 absolute left-3 top-1/2 -translate-y-1/2" />
                  <input
                    type="text"
                    value={searchOpp}
                    onChange={(e) => setSearchOpp(e.target.value)}
                    placeholder="Filter keywords..."
                    className="pl-8 pr-3 py-1.5 text-xs rounded-lg bg-zinc-900 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none w-44"
                  />
                </div>
                {[
                  { id: 'all', label: `All (${opportunities.length})` },
                  { id: 'competitor_keyword', label: `Competitor KWs (${oppCounts.competitor_keyword || 0})` },
                  { id: 'competitor_content_gap', label: `Content Gaps (${oppCounts.competitor_content_gap || 0})` },
                  { id: 'keyword_intelligence', label: `Keyword Intel (${oppCounts.keyword_intelligence || 0})` },
                  { id: 'gsc_refresh', label: `GSC Refresh (${oppCounts.gsc_refresh || 0})` },
                ].map((f) => (
                  <button
                    key={f.id}
                    type="button"
                    onClick={() => setSourceFilter(f.id)}
                    className={`px-2.5 py-1.5 rounded-lg text-[11px] font-medium border transition-colors ${
                      sourceFilter === f.id
                        ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-300'
                        : 'bg-zinc-900 border-zinc-800 text-zinc-400 hover:text-zinc-200'
                    }`}
                  >
                    {f.label}
                  </button>
                ))}
              </div>
            </div>

            {filteredOpps.length === 0 ? (
              <div className="p-10 text-center border border-dashed border-zinc-800 rounded-xl bg-zinc-900/20">
                <Target className="w-8 h-8 text-zinc-600 mx-auto mb-2" />
                <p className="text-xs font-semibold text-zinc-300">No researched keywords found in this filter yet</p>
                <p className="text-[11px] text-zinc-500 mt-1 max-w-md mx-auto">
                  Run a <strong>Competitor Analysis</strong> or <strong>Keyword Intelligence</strong> scan to auto-populate competitor keyword gaps here — or enter any keyword in the 1-Click Generator box above right now!
                </p>
              </div>
            ) : (
              <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
                {filteredOpps.map((opp) => {
                  const isBusy = generatingKeywordId === opp.id;
                  return (
                    <div
                      key={opp.id}
                      className="p-4 rounded-xl bg-zinc-900/50 border border-zinc-800 hover:border-zinc-700 transition-all flex flex-col justify-between gap-3"
                    >
                      <div className="space-y-2">
                        <div className="flex items-center justify-between gap-2 flex-wrap">
                          <span
                            className={`text-[10px] font-bold px-2 py-0.5 rounded-full border ${
                              SOURCE_BADGES[opp.source] || 'bg-zinc-800 text-zinc-300 border-zinc-700'
                            }`}
                          >
                            {opp.source_label}
                          </span>
                          <div className="flex items-center gap-2 text-[11px]">
                            <span className="text-emerald-400 font-bold">Score {opp.opportunity_score}</span>
                            {opp.search_volume !== null && (
                              <span className="text-zinc-400">Vol: {opp.search_volume.toLocaleString()}</span>
                            )}
                            {opp.keyword_difficulty !== null && (
                              <span className="text-zinc-400">KD: {opp.keyword_difficulty}</span>
                            )}
                          </div>
                        </div>

                        <div>
                          <div className="text-xs font-bold text-white">{opp.suggested_blog_title}</div>
                          <div className="text-[11px] text-emerald-400/90 font-mono mt-0.5">
                            Target Keyword: &quot;{opp.keyword}&quot;
                          </div>
                          <p className="text-[11px] text-zinc-400 mt-1">{opp.competitor_context}</p>
                        </div>
                      </div>

                      <div className="flex items-center justify-between gap-2 pt-2 border-t border-zinc-800/80">
                        <div className="flex items-center gap-2 text-[10px] text-zinc-500">
                          <span className="uppercase font-semibold px-2 py-0.5 rounded bg-zinc-950 border border-zinc-800">
                            {opp.search_intent}
                          </span>
                          <span>~{opp.recommended_word_count} words</span>
                          {opp.already_in_studio && (
                            <span className="text-emerald-400 flex items-center gap-0.5 font-semibold">
                              <CheckCircle2 className="w-3 h-3" /> In Studio
                            </span>
                          )}
                        </div>
                        <button
                          type="button"
                          disabled={generatingKeywordId !== null}
                          onClick={() =>
                            handleGenerateFullBlog({
                              id: opp.id,
                              keyword: opp.keyword,
                              search_intent: opp.search_intent,
                              target_word_count: opp.recommended_word_count,
                              source_type: opp.source,
                              source_metadata: opp.metadata,
                            })
                          }
                          className="px-3 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-500 hover:bg-emerald-400 text-zinc-950 disabled:opacity-50 flex items-center gap-1.5"
                        >
                          {isBusy ? <RefreshCw className="w-3 h-3 animate-spin" /> : <Sparkles className="w-3 h-3" />}
                          {isBusy ? 'Writing...' : 'Write Natural Blog'}
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        </div>
      )}

      {/* =====================================================================
       * TAB 2: BLOG STUDIO WORKBENCH (Editor + Live SEO + Banner + Live Website Preview + 1-Click Publish)
       * ===================================================================== */}
      {activeTab === 'workbench' && (
        <div className="grid grid-cols-1 xl:grid-cols-12 gap-5">
          {/* Left Rail: Articles List */}
          <div className="xl:col-span-3 bg-zinc-950 border border-zinc-800/90 rounded-2xl p-4 space-y-3 h-fit">
            <div className="flex items-center justify-between">
              <h3 className="text-xs font-bold uppercase tracking-wider text-zinc-400">Blog Posts ({articles.length})</h3>
              <button
                type="button"
                onClick={() => setActiveTab('pipeline')}
                className="text-[11px] font-semibold text-emerald-400 hover:text-emerald-300 flex items-center gap-1"
              >
                <Plus className="w-3 h-3" /> New Blog
              </button>
            </div>

            {articles.length === 0 ? (
              <div className="p-6 text-center text-xs text-zinc-500 border border-dashed border-zinc-800 rounded-xl">
                No blog posts yet. Generate your first natural blog post from the Keyword → Blog Writer tab!
              </div>
            ) : (
              <div className="space-y-2 max-h-[680px] overflow-y-auto pr-1">
                {articles.map((art) => {
                  const selected = activeArticle?.id === art.id;
                  return (
                    <button
                      key={art.id}
                      type="button"
                      onClick={() => handleSelectArticle(art)}
                      className={`w-full text-left p-3 rounded-xl border transition-all space-y-1.5 ${
                        selected
                          ? 'bg-emerald-500/10 border-emerald-500/50'
                          : 'bg-zinc-900/50 border-zinc-800 hover:border-zinc-700'
                      }`}
                    >
                      <div className="flex items-center justify-between gap-2">
                        <span
                          className={`text-[10px] font-bold uppercase px-2 py-0.5 rounded-full border ${
                            STATUS_BADGES[art.status] || STATUS_BADGES.draft
                          }`}
                        >
                          {art.status.replace('_', ' ')}
                        </span>
                        <span className="text-[10px] text-zinc-500">{art.word_count}w</span>
                      </div>
                      <div className="text-xs font-semibold text-white line-clamp-2">{art.title}</div>
                      <div className="flex items-center gap-2 text-[10px] text-zinc-400">
                        <span>SEO {art.seo_score ?? art.quality_score}/100</span>
                        <span>•</span>
                        <span>Human {art.naturalness_score ?? 90}/100</span>
                        {art.banner_image_data && (
                          <>
                            <span>•</span>
                            <span className="text-emerald-400">Banner ✓</span>
                          </>
                        )}
                      </div>
                    </button>
                  );
                })}
              </div>
            )}
          </div>

          {/* Right Main Workspace */}
          <div className="xl:col-span-9 space-y-4">
            {!activeArticle ? (
              <div className="bg-zinc-950 border border-zinc-800 rounded-2xl p-12 text-center space-y-3">
                <BookOpen className="w-10 h-10 text-zinc-600 mx-auto" />
                <p className="text-sm font-semibold text-zinc-300">Select a blog post or generate a new one</p>
                <button
                  type="button"
                  onClick={() => setActiveTab('pipeline')}
                  className="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-500 text-zinc-950"
                >
                  Open Keyword → Blog Writer
                </button>
              </div>
            ) : (
              <>
                {/* Workbench Sub-Navigation & Primary Action Bar */}
                <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-3.5 flex flex-wrap items-center justify-between gap-3">
                  <div className="flex items-center gap-1.5 flex-wrap">
                    {[
                      { id: 'editor', label: 'Write & Live SEO', icon: Edit3 },
                      { id: 'banner', label: 'Branded Banner Studio', icon: ImageIcon },
                      { id: 'preview', label: 'Live Website Preview', icon: Eye },
                      { id: 'revisions', label: `Revisions (v${activeArticle.version})`, icon: History },
                    ].map((v) => {
                      const Icon = v.icon;
                      return (
                        <button
                          key={v.id}
                          type="button"
                          onClick={() => setWorkbenchView(v.id as any)}
                          className={`px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-colors ${
                            workbenchView === v.id
                              ? 'bg-emerald-500 text-zinc-950'
                              : 'text-zinc-400 hover:text-white hover:bg-zinc-900'
                          }`}
                        >
                          <Icon className="w-3.5 h-3.5" /> {v.label}
                        </button>
                      );
                    })}
                  </div>

                  <div className="flex items-center gap-2 flex-wrap">
                    {activeArticle.published_url && (
                      <a
                        href={activeArticle.published_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 flex items-center gap-1"
                      >
                        Live Post <ExternalLink className="w-3 h-3" />
                      </a>
                    )}
                    <button
                      type="button"
                      disabled={isSavingArticle}
                      onClick={handleSaveArticle}
                      className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-zinc-900 border border-zinc-700 text-zinc-100 hover:bg-zinc-800 flex items-center gap-1.5 disabled:opacity-50"
                    >
                      <Save className="w-3.5 h-3.5" /> {isSavingArticle ? 'Saving...' : 'Save'}
                    </button>
                    <button
                      type="button"
                      onClick={() => setShowPublishModal(true)}
                      className="px-3.5 py-1.5 rounded-lg text-xs font-bold bg-gradient-to-r from-emerald-500 to-teal-400 text-zinc-950 hover:opacity-95 flex items-center gap-1.5 shadow-lg shadow-emerald-500/15"
                    >
                      <Rocket className="w-3.5 h-3.5" /> 1-Click Publish to Blog
                    </button>
                  </div>
                </div>

                {/* VIEW A: WRITE & LIVE SEO EDITOR */}
                {workbenchView === 'editor' && (
                  <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
                    {/* Editor Column */}
                    <div className="lg:col-span-8 bg-zinc-950 border border-zinc-800/90 rounded-2xl p-5 space-y-4">
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div className="md:col-span-2">
                          <label className="text-[11px] font-semibold text-zinc-400 flex justify-between mb-1">
                            <span>Blog Post Title (H1 / SEO Title)</span>
                            <span className={editTitle.length > 65 ? 'text-amber-400' : 'text-emerald-400'}>
                              {editTitle.length} chars
                            </span>
                          </label>
                          <input
                            type="text"
                            value={editTitle}
                            onChange={(e) => setEditTitle(e.target.value)}
                            className="w-full px-3.5 py-2 text-sm font-semibold rounded-xl bg-zinc-900 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
                          />
                        </div>

                        <div>
                          <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Target SEO Keyword</label>
                          <input
                            type="text"
                            value={editKeyword}
                            onChange={(e) => setEditKeyword(e.target.value)}
                            className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-emerald-300 font-mono focus:border-emerald-500 focus:outline-none"
                          />
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                          <div>
                            <label className="text-[11px] font-semibold text-zinc-400 block mb-1">URL Slug</label>
                            <input
                              type="text"
                              value={editSlug}
                              onChange={(e) => setEditSlug(e.target.value)}
                              className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-zinc-300 font-mono focus:border-emerald-500 focus:outline-none"
                            />
                          </div>
                          <div>
                            <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Category</label>
                            <input
                              type="text"
                              value={editCategory}
                              onChange={(e) => setEditCategory(e.target.value)}
                              className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-zinc-300 focus:border-emerald-500 focus:outline-none"
                            />
                          </div>
                        </div>

                        <div className="md:col-span-2">
                          <label className="text-[11px] font-semibold text-zinc-400 flex justify-between mb-1">
                            <span>Meta Description</span>
                            <span className={editMeta.length > 165 ? 'text-amber-400' : 'text-emerald-400'}>
                              {editMeta.length} / 160 chars
                            </span>
                          </label>
                          <textarea
                            rows={2}
                            value={editMeta}
                            onChange={(e) => setEditMeta(e.target.value)}
                            className="w-full px-3.5 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-zinc-200 focus:border-emerald-500 focus:outline-none"
                          />
                        </div>
                      </div>

                      {/* AI Editorial Assist Toolbar */}
                      <div className="flex flex-wrap items-center gap-2 py-2 border-y border-zinc-800/80">
                        <span className="text-[10px] font-bold uppercase tracking-wider text-zinc-500 mr-1">
                          AI Editorial Assist:
                        </span>
                        {[
                          { id: 'humanize', label: 'Humanize Natural Tone', icon: Wand2 },
                          { id: 'expand', label: 'Expand Depth & Examples', icon: Sparkles },
                          { id: 'inject_links', label: 'Inject Internal Links', icon: Link2 },
                          { id: 'add_faq', label: 'Add FAQ Section', icon: HelpCircle },
                          { id: 'regenerate_schema', label: 'Refresh Schema', icon: ShieldCheck },
                        ].map((btn) => {
                          const Icon = btn.icon;
                          const busy = assistingAction === btn.id;
                          return (
                            <button
                              key={btn.id}
                              type="button"
                              disabled={assistingAction !== null}
                              onClick={() => handleAiAssist(btn.id as any)}
                              className="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-zinc-900 border border-zinc-700/80 text-zinc-200 hover:border-emerald-500/60 hover:text-emerald-300 flex items-center gap-1.5 disabled:opacity-50"
                            >
                              {busy ? <RefreshCw className="w-3 h-3 animate-spin" /> : <Icon className="w-3 h-3 text-emerald-400" />}
                              {btn.label}
                            </button>
                          );
                        })}
                        <button
                          type="button"
                          onClick={handleCopyCleanMarkdown}
                          className="ml-auto px-2.5 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-900 border border-zinc-800 text-zinc-400 hover:text-white flex items-center gap-1"
                        >
                          {copiedHtml ? <Check className="w-3 h-3 text-emerald-400" /> : <Copy className="w-3 h-3" />}
                          {copiedHtml ? 'Copied' : 'Copy MD'}
                        </button>
                      </div>

                      {/* Markdown Editor */}
                      <div>
                        <textarea
                          rows={20}
                          value={editBody}
                          onChange={(e) => setEditBody(e.target.value)}
                          className="w-full px-4 py-3 text-xs leading-relaxed font-mono rounded-xl bg-zinc-900/70 border border-zinc-800 text-zinc-100 focus:border-emerald-500 focus:outline-none"
                        />
                      </div>

                      {/* Workflow Governance & Schedule Row */}
                      <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-zinc-800/80">
                        <div className="flex items-center gap-2 flex-wrap">
                          <span className="text-[11px] text-zinc-400">Workflow:</span>
                          {(['draft', 'in_review', 'approved', 'ready_for_publish'] as const).map((st) => (
                            <button
                              key={st}
                              type="button"
                              onClick={() => handleUpdateArticleStatus(st)}
                              className={`px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors ${
                                activeArticle.status === st
                                  ? STATUS_BADGES[st]
                                  : 'bg-zinc-900 border-zinc-800 text-zinc-500 hover:text-zinc-200'
                              }`}
                            >
                              {st.replace('_', ' ')}
                            </button>
                          ))}
                        </div>

                        <div className="flex items-center gap-2">
                          <input
                            type="datetime-local"
                            value={editScheduledFor}
                            onChange={(e) => setEditScheduledFor(e.target.value)}
                            className="px-2.5 py-1 text-[11px] rounded-lg bg-zinc-900 border border-zinc-800 text-zinc-300"
                          />
                          <button
                            type="button"
                            onClick={() => handleUpdateArticleStatus('scheduled')}
                            className="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-violet-500/15 border border-violet-500/30 text-violet-300 hover:bg-violet-500/25"
                          >
                            Schedule
                          </button>
                        </div>
                      </div>
                    </div>

                    {/* Right Live SEO & Naturalness Score Panel */}
                    <div className="lg:col-span-4 space-y-4">
                      <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-4 space-y-4">
                        <div className="flex items-center justify-between">
                          <h4 className="text-xs font-bold uppercase tracking-wider text-zinc-300">
                            Live SEO &amp; Naturalness
                          </h4>
                          <button
                            type="button"
                            disabled={isEvaluatingSeo}
                            onClick={handleEvaluateLiveSeo}
                            className="text-[11px] font-semibold text-emerald-400 hover:text-emerald-300 flex items-center gap-1"
                          >
                            <RefreshCw className={`w-3 h-3 ${isEvaluatingSeo ? 'animate-spin' : ''}`} /> Re-Score
                          </button>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                          <div className="p-3 rounded-xl bg-zinc-900/70 border border-zinc-800 text-center">
                            <div className="text-[10px] uppercase tracking-wider text-zinc-400">Live SEO Score</div>
                            <div
                              className={`text-2xl font-extrabold mt-0.5 ${
                                (liveSeoAudit?.seo_score ?? activeArticle.seo_score ?? 0) >= 80
                                  ? 'text-emerald-400'
                                  : (liveSeoAudit?.seo_score ?? activeArticle.seo_score ?? 0) >= 60
                                  ? 'text-amber-400'
                                  : 'text-rose-400'
                              }`}
                            >
                              {liveSeoAudit?.seo_score ?? activeArticle.seo_score ?? activeArticle.quality_score}
                              <span className="text-xs text-zinc-500">/100</span>
                            </div>
                          </div>

                          <div className="p-3 rounded-xl bg-zinc-900/70 border border-zinc-800 text-center">
                            <div className="text-[10px] uppercase tracking-wider text-zinc-400">Human Naturalness</div>
                            <div
                              className={`text-2xl font-extrabold mt-0.5 ${
                                (liveSeoAudit?.naturalness_score ?? activeArticle.naturalness_score ?? 90) >= 85
                                  ? 'text-cyan-400'
                                  : 'text-amber-400'
                              }`}
                            >
                              {liveSeoAudit?.naturalness_score ?? activeArticle.naturalness_score ?? 90}
                              <span className="text-xs text-zinc-500">/100</span>
                            </div>
                          </div>
                        </div>

                        {/* AI Cliché Detector Alert */}
                        {liveSeoAudit && liveSeoAudit.ai_cliches_detected.length > 0 && (
                          <div className="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-[11px] text-amber-200 space-y-1">
                            <div className="font-bold flex items-center gap-1 text-amber-300">
                              <AlertCircle className="w-3.5 h-3.5" /> Robotic AI Phrases Found
                            </div>
                            <div>{liveSeoAudit.ai_cliches_detected.join(', ')}</div>
                          </div>
                        )}

                        {/* 10-Point Checklist */}
                        {liveSeoAudit?.checklist && (
                          <div className="space-y-1.5">
                            <div className="text-[10px] font-bold uppercase tracking-wider text-zinc-500">
                              On-Page Blog Checklist
                            </div>
                            {liveSeoAudit.checklist.map((c) => (
                              <div
                                key={c.id}
                                className="flex items-start justify-between gap-2 text-[11px] p-2 rounded-lg bg-zinc-900/50 border border-zinc-800/70"
                              >
                                <div className="flex items-start gap-1.5">
                                  {c.passed ? (
                                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400 shrink-0 mt-0.5" />
                                  ) : (
                                    <AlertCircle className="w-3.5 h-3.5 text-amber-400 shrink-0 mt-0.5" />
                                  )}
                                  <div>
                                    <div className="text-zinc-200 font-medium">{c.label}</div>
                                    <div className="text-[10px] text-zinc-500">{c.detail}</div>
                                  </div>
                                </div>
                              </div>
                            ))}
                          </div>
                        )}

                        {/* Semantic / NLP Terms */}
                        {liveSeoAudit && liveSeoAudit.semantic_terms.length > 0 && (
                          <div className="space-y-2 pt-2 border-t border-zinc-800">
                            <div className="text-[10px] font-bold uppercase tracking-wider text-zinc-500 flex justify-between">
                              <span>SERP Semantic / NLP Terms</span>
                              <span className="text-emerald-400">{liveSeoAudit.semantic_coverage_pct}% covered</span>
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                              {liveSeoAudit.semantic_terms.map((t, idx) => (
                                <span
                                  key={idx}
                                  className={`text-[10px] px-2 py-0.5 rounded-full border font-medium ${
                                    t.covered
                                      ? 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'
                                      : 'bg-zinc-900 border-zinc-800 text-zinc-400'
                                  }`}
                                >
                                  {t.term} {t.count > 0 ? `(${t.count})` : ''}
                                </span>
                              ))}
                            </div>
                          </div>
                        )}
                      </div>

                      {/* Quick Banner Status Card */}
                      <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-4 space-y-2.5">
                        <div className="flex items-center justify-between">
                          <span className="text-xs font-bold text-white flex items-center gap-1.5">
                            <ImageIcon className="w-3.5 h-3.5 text-emerald-400" /> Branded Cover Banner
                          </span>
                          <button
                            type="button"
                            onClick={() => setWorkbenchView('banner')}
                            className="text-[11px] font-semibold text-emerald-400 hover:underline"
                          >
                            Customize →
                          </button>
                        </div>
                        {activeArticle.banner_image_data ? (
                          // eslint-disable-next-line @next/next/no-img-element
                          <img
                            src={activeArticle.banner_image_data}
                            alt="Blog Banner"
                            className="w-full rounded-xl border border-zinc-800 aspect-[1200/630] object-cover cursor-pointer"
                            onClick={() => setWorkbenchView('banner')}
                          />
                        ) : (
                          <button
                            type="button"
                            onClick={() => setWorkbenchView('banner')}
                            className="w-full py-6 rounded-xl border border-dashed border-zinc-700 bg-zinc-900/40 hover:border-emerald-500/60 text-xs text-zinc-400 hover:text-emerald-300 transition-colors"
                          >
                            Click to design &amp; save your Company-Branded 1200×630 Banner
                          </button>
                        )}
                      </div>
                    </div>
                  </div>
                )}

                {/* VIEW B: BRANDED BANNER DESIGNER */}
                {workbenchView === 'banner' && (
                  <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-5">
                    <BlogBannerDesigner
                      key={activeArticle.id}
                      websiteId={website.id}
                      targetKeyword={editKeyword || activeArticle.target_keyword || ''}
                      category={editCategory || activeArticle.category || ''}
                      initialConfig={
                        activeArticle.banner_config
                          ? {
                              ...activeArticle.banner_config,
                              logo_url: activeArticle.banner_config.logo_url ?? brandKit?.logo_url ?? null,
                              logo_data_uri: activeArticle.banner_config.logo_data_uri ?? brandKit?.logo_data_uri ?? null,
                            }
                          : {
                              template: brandKit?.default_banner_template || 'editorial_dark',
                              headline: editTitle || activeArticle.title,
                              subtitle: `Practical Guide • ${editKeyword || activeArticle.target_keyword || website.name}`,
                              badge_text: (editCategory || 'SEO GUIDE').toUpperCase(),
                              reading_time: `${Math.max(1, Math.ceil(editBody.split(/\s+/).length / 210))} min read`,
                              brand_name: brandKit?.brand_name || website.name,
                              domain: website.domain.replace(/^www\./i, ''),
                              logo_url: brandKit?.logo_url || null,
                              logo_data_uri: brandKit?.logo_data_uri || null,
                              primary_color: brandKit?.primary_color || '#10b981',
                              accent_color: brandKit?.accent_color || '#3b82f6',
                              background_color: brandKit?.background_color || '#09090b',
                              author_name: brandKit?.author_name || `${website.name} Editorial Team`,
                            }
                      }
                      brandKit={brandKit}
                      onBrandKitUpdated={(kit) => {
                        setBrandKit(kit);
                        setKitDraft(kit);
                      }}
                      savedImageData={activeArticle.banner_image_data}
                      isSaving={isSavingBanner}
                      onSaveBanner={handleSaveBanner}
                      onUploadLogoToBrandKit={async (logoDataUrl) => {
                        await handleSaveBrandKit({ logo_url: logoDataUrl });
                      }}
                    />
                  </div>
                )}

                {/* VIEW C: LIVE WEBSITE BLOG PREVIEW */}
                {workbenchView === 'preview' && (
                  <BlogLivePreview
                    website={website}
                    article={activeArticle}
                    title={editTitle}
                    metaDescription={editMeta}
                    body={editBody}
                    brandKit={brandKit}
                    onOpenPublishModal={() => setShowPublishModal(true)}
                  />
                )}

                {/* VIEW D: REVISIONS & PUBLISH LOGS */}
                {workbenchView === 'revisions' && (
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="bg-zinc-950 border border-zinc-800 rounded-2xl p-5 space-y-3">
                      <h4 className="text-xs font-bold uppercase tracking-wider text-zinc-400 flex items-center gap-1.5">
                        <History className="w-3.5 h-3.5 text-emerald-400" /> Editorial Revision History
                      </h4>
                      {activeArticle.revisions && activeArticle.revisions.length > 0 ? (
                        <div className="space-y-2">
                          {activeArticle.revisions.map((rev) => (
                            <div key={rev.id} className="p-3 rounded-xl bg-zinc-900/60 border border-zinc-800 text-xs">
                              <div className="flex items-center justify-between">
                                <span className="font-bold text-white">Version v{rev.version}</span>
                                <span className="text-[10px] text-zinc-500">
                                  {new Date(rev.created_at).toLocaleString()}
                                </span>
                              </div>
                              <p className="text-[11px] text-zinc-400 mt-1">{rev.change_summary || 'Revision saved'}</p>
                            </div>
                          ))}
                        </div>
                      ) : (
                        <p className="text-xs text-zinc-500">No revision snapshots recorded yet.</p>
                      )}
                    </div>

                    <div className="bg-zinc-950 border border-zinc-800 rounded-2xl p-5 space-y-3">
                      <h4 className="text-xs font-bold uppercase tracking-wider text-zinc-400 flex items-center gap-1.5">
                        <Rocket className="w-3.5 h-3.5 text-cyan-400" /> Live Publishing Audit Log
                      </h4>
                      {activeArticle.publish_logs && activeArticle.publish_logs.length > 0 ? (
                        <div className="space-y-2">
                          {activeArticle.publish_logs.map((log, i) => (
                            <div key={i} className="p-3 rounded-xl bg-zinc-900/60 border border-zinc-800 text-xs space-y-1">
                              <div className="flex items-center justify-between">
                                <span className="font-bold text-white uppercase">{log.channel}</span>
                                <span className={log.success ? 'text-emerald-400 font-bold' : 'text-rose-400 font-bold'}>
                                  {log.success ? 'SUCCESS' : 'FAILED'}
                                </span>
                              </div>
                              {log.published_url && (
                                <a
                                  href={log.published_url}
                                  target="_blank"
                                  rel="noopener noreferrer"
                                  className="text-[11px] text-emerald-400 underline block truncate"
                                >
                                  {log.published_url}
                                </a>
                              )}
                              {log.error && <div className="text-[11px] text-rose-300">{log.error}</div>}
                            </div>
                          ))}
                        </div>
                      ) : (
                        <p className="text-xs text-zinc-500">Not published to any live CMS channel yet.</p>
                      )}
                    </div>
                  </div>
                )}
              </>
            )}
          </div>
        </div>
      )}

      {/* =====================================================================
       * TAB 3: SEO BRIEFS (SERP-GROUNDED)
       * ===================================================================== */}
      {activeTab === 'briefs' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-bold text-white">SERP-Grounded Content Briefs ({briefs.length})</h3>
            <button
              type="button"
              onClick={() => setIsBriefModalOpen(true)}
              className="px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-500 hover:bg-emerald-400 text-zinc-950 flex items-center gap-1.5"
            >
              <Plus className="w-3.5 h-3.5" /> New Content Brief
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {briefs.map((b) => (
              <div
                key={b.id}
                className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-5 flex flex-col justify-between gap-4 hover:border-zinc-700"
              >
                <div className="space-y-2">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-zinc-900 border border-zinc-700 text-zinc-300">
                      {b.search_intent}
                    </span>
                    <span className="text-[11px] text-zinc-500">{b.word_count_target}w target</span>
                  </div>
                  <h4 className="text-sm font-bold text-white line-clamp-2">{b.suggested_title}</h4>
                  <div className="text-[11px] font-mono text-emerald-400">Keyword: {b.target_keyword}</div>
                  {b.semantic_terms && b.semantic_terms.length > 0 && (
                    <div className="flex flex-wrap gap-1 pt-1">
                      {b.semantic_terms.slice(0, 5).map((t, i) => (
                        <span key={i} className="text-[10px] px-1.5 py-0.5 rounded bg-zinc-900 text-zinc-400 border border-zinc-800">
                          {t}
                        </span>
                      ))}
                    </div>
                  )}
                </div>

                <div className="flex items-center gap-2 pt-3 border-t border-zinc-800">
                  <button
                    type="button"
                    onClick={() => setActiveBrief(b)}
                    className="flex-1 py-1.5 rounded-lg text-xs font-medium bg-zinc-900 border border-zinc-700 text-zinc-200 hover:bg-zinc-800"
                  >
                    Inspect Outline
                  </button>
                  <button
                    type="button"
                    disabled={isDraftingArticle}
                    onClick={() => handleDraftFromBrief(b.id)}
                    className="flex-1 py-1.5 rounded-lg text-xs font-bold bg-emerald-500 hover:bg-emerald-400 text-zinc-950 disabled:opacity-50"
                  >
                    {isDraftingArticle ? 'Drafting...' : 'Write Natural Blog'}
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* =====================================================================
       * TAB 4: CONTENT CALENDAR & PUBLISHING PIPELINE
       * ===================================================================== */}
      {activeTab === 'calendar' && (
        <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-5 space-y-4">
          <div className="flex items-center justify-between flex-wrap gap-2">
            <div>
              <h3 className="text-sm font-bold text-white flex items-center gap-2">
                <Calendar className="w-4 h-4 text-emerald-400" />
                Editorial Calendar &amp; Live Blog Publication Tracker
              </h3>
              <p className="text-xs text-zinc-400 mt-0.5">
                Track every blog post from initial draft to scheduled &amp; live publication on {website.domain}.
              </p>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse text-xs">
              <thead>
                <tr className="border-b border-zinc-800 text-[11px] uppercase tracking-wider text-zinc-500">
                  <th className="py-3 px-3">Blog Post Title &amp; Keyword</th>
                  <th className="py-3 px-3">Status</th>
                  <th className="py-3 px-3">SEO / Human</th>
                  <th className="py-3 px-3">Schedule / Published</th>
                  <th className="py-3 px-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-zinc-800/70">
                {articles.map((art) => (
                  <tr key={art.id} className="hover:bg-zinc-900/40">
                    <td className="py-3 px-3">
                      <div className="font-semibold text-white">{art.title}</div>
                      <div className="text-[11px] text-zinc-400 font-mono">{art.target_keyword || art.slug}</div>
                    </td>
                    <td className="py-3 px-3">
                      <span
                        className={`text-[10px] font-bold uppercase px-2 py-0.5 rounded-full border ${
                          STATUS_BADGES[art.status] || STATUS_BADGES.draft
                        }`}
                      >
                        {art.status.replace('_', ' ')}
                      </span>
                    </td>
                    <td className="py-3 px-3 text-zinc-300">
                      SEO <strong className="text-emerald-400">{art.seo_score ?? art.quality_score}</strong> • Human{' '}
                      <strong className="text-cyan-400">{art.naturalness_score ?? 90}</strong>
                    </td>
                    <td className="py-3 px-3 text-zinc-400">
                      {art.published_at ? (
                        <span className="text-emerald-400">Live {new Date(art.published_at).toLocaleDateString()}</span>
                      ) : art.scheduled_for ? (
                        <span className="text-violet-300">Scheduled {new Date(art.scheduled_for).toLocaleString()}</span>
                      ) : (
                        <span>Not scheduled</span>
                      )}
                    </td>
                    <td className="py-3 px-3 text-right">
                      <div className="flex items-center justify-end gap-2">
                        {art.published_url && (
                          <a
                            href={art.published_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 text-[11px] font-semibold inline-flex items-center gap-1"
                          >
                            Live <ExternalLink className="w-3 h-3" />
                          </a>
                        )}
                        <button
                          type="button"
                          onClick={() => openArticleInWorkbench(art, 'preview')}
                          className="px-2.5 py-1 rounded-lg bg-zinc-900 border border-zinc-700 text-zinc-200 text-[11px] font-medium hover:bg-zinc-800"
                        >
                          Preview / Publish
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
                {articles.length === 0 && (
                  <tr>
                    <td colSpan={5} className="py-8 text-center text-zinc-500">
                      No articles scheduled or published yet.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* =====================================================================
       * TAB 5: QUICK SEO TOOLS (Preserved)
       * ===================================================================== */}
      {activeTab === 'tools' && (
        <div className="bg-zinc-950 border border-zinc-800/90 rounded-2xl p-5 space-y-5">
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex-1 min-w-[240px]">
              <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Topic or Target Keyword</label>
              <input
                type="text"
                value={toolTopic}
                onChange={(e) => setToolTopic(e.target.value)}
                placeholder="e.g., elderly physiotherapy at home"
                className="w-full px-3.5 py-2.5 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
              />
            </div>
            <button
              type="button"
              disabled={isGeneratingTool}
              onClick={handleGenerateTitleMeta}
              className="px-4 py-2.5 rounded-xl text-xs font-bold bg-emerald-500 text-zinc-950 disabled:opacity-50"
            >
              Generate Titles &amp; Meta
            </button>
            <button
              type="button"
              disabled={isGeneratingTool}
              onClick={handleGenerateFaq}
              className="px-4 py-2.5 rounded-xl text-xs font-bold bg-zinc-900 border border-zinc-700 text-zinc-200 disabled:opacity-50"
            >
              Generate FAQs
            </button>
            <button
              type="button"
              disabled={isGeneratingTool}
              onClick={handleAnalyzeGaps}
              className="px-4 py-2.5 rounded-xl text-xs font-bold bg-zinc-900 border border-zinc-700 text-zinc-200 disabled:opacity-50"
            >
              Scan Site Content Gaps
            </button>
          </div>

          {titleMetaCandidates.length > 0 && (
            <div className="space-y-2">
              <h4 className="text-xs font-bold text-zinc-300">Title &amp; Meta Variants</h4>
              <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                {titleMetaCandidates.map((c, i) => (
                  <div key={i} className="p-3.5 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-1.5">
                    <div className="text-xs font-bold text-emerald-300">{c.title}</div>
                    <div className="text-[11px] text-zinc-400">{c.meta_description}</div>
                    <div className="text-[10px] text-zinc-500">
                      Title: {c.title_length}c • Meta: {c.meta_length}c
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {faqs.length > 0 && (
            <div className="space-y-2">
              <h4 className="text-xs font-bold text-zinc-300">Generated FAQs</h4>
              <div className="space-y-2">
                {faqs.map((f, i) => (
                  <div key={i} className="p-3.5 rounded-xl bg-zinc-900/60 border border-zinc-800">
                    <div className="text-xs font-bold text-white">{f.question}</div>
                    <div className="text-xs text-zinc-400 mt-1">{f.answer}</div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {contentGaps.length > 0 && (
            <div className="space-y-2">
              <h4 className="text-xs font-bold text-zinc-300">Site Inventory Content Gaps</h4>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                {contentGaps.map((g, i) => (
                  <div key={i} className="p-3.5 rounded-xl bg-zinc-900/60 border border-zinc-800 flex items-start justify-between gap-3">
                    <div>
                      <div className="text-xs font-bold text-white">{g.topic}</div>
                      <div className="text-[11px] text-zinc-400 mt-1">{g.reasoning}</div>
                    </div>
                    <button
                      type="button"
                      onClick={() =>
                        handleGenerateFullBlog({
                          id: `gap_${i}`,
                          keyword: g.topic,
                          search_intent: g.intent || 'informational',
                        })
                      }
                      className="px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-500 text-zinc-950 shrink-0"
                    >
                      Write Blog
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      )}

      {/* =====================================================================
       * TAB 6: AI USAGE & COSTS (Preserved)
       * ===================================================================== */}
      {activeTab === 'usage' && usageStats && (
        <div className="space-y-4">
          <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div className="bg-zinc-950 border border-zinc-800 rounded-xl p-4">
              <div className="text-[11px] text-zinc-400 flex items-center gap-1"><Cpu className="w-3.5 h-3.5" /> Total Tokens</div>
              <div className="text-xl font-bold text-white mt-1">{usageStats.summary.total_tokens.toLocaleString()}</div>
            </div>
            <div className="bg-zinc-950 border border-zinc-800 rounded-xl p-4">
              <div className="text-[11px] text-zinc-400 flex items-center gap-1"><DollarSign className="w-3.5 h-3.5" /> Estimated Cost</div>
              <div className="text-xl font-bold text-emerald-400 mt-1">${usageStats.summary.total_cost_usd.toFixed(4)}</div>
            </div>
            <div className="bg-zinc-950 border border-zinc-800 rounded-xl p-4">
              <div className="text-[11px] text-zinc-400">Successful Calls</div>
              <div className="text-xl font-bold text-white mt-1">{usageStats.summary.successful_requests}</div>
            </div>
            <div className="bg-zinc-950 border border-zinc-800 rounded-xl p-4">
              <div className="text-[11px] text-zinc-400">Failed Calls</div>
              <div className="text-xl font-bold text-rose-400 mt-1">{usageStats.summary.failed_requests}</div>
            </div>
          </div>
        </div>
      )}

      {/* =====================================================================
       * MODALS: BRAND KIT, BRIEF DETAIL, NEW BRIEF, 1-CLICK PUBLISH
       * ===================================================================== */}
      {showBrandKitModal && kitDraft && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4">
          <div className="bg-zinc-950 border border-zinc-800 rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden">
            <div className="px-6 py-4 border-b border-zinc-800 flex items-center justify-between">
              <h3 className="text-sm font-bold text-white flex items-center gap-2">
                <Palette className="w-4 h-4 text-emerald-400" /> Company Brand Kit (Logo &amp; Blog Identity)
              </h3>
              <button type="button" onClick={() => setShowBrandKitModal(false)} className="text-zinc-400 hover:text-white">
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-6 space-y-4">
              <div>
                <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Company / Brand Name</label>
                <input
                  type="text"
                  value={kitDraft.brand_name}
                  onChange={(e) => setKitDraft({ ...kitDraft, brand_name: e.target.value })}
                  className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white"
                />
              </div>

              <div>
                <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Company Logo (Upload PNG/SVG or Paste URL)</label>
                <div className="flex gap-2 items-center">
                  <input
                    type="text"
                    value={kitDraft.logo_url?.startsWith('data:') ? '(Uploaded Logo Embedded)' : (kitDraft.logo_url || '')}
                    onChange={(e) => setKitDraft({ ...kitDraft, logo_url: e.target.value || null })}
                    placeholder="https://yourdomain.com/logo.png"
                    className="flex-1 px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white"
                  />
                  <input
                    ref={logoUploadRef}
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/svg+xml"
                    onChange={handleBrandKitLogoUpload}
                    className="hidden"
                  />
                  <button
                    type="button"
                    onClick={() => logoUploadRef.current?.click()}
                    className="px-3 py-2 rounded-xl text-xs font-semibold bg-zinc-800 hover:bg-zinc-700 text-white flex items-center gap-1.5"
                  >
                    <Upload className="w-3.5 h-3.5" /> Upload
                  </button>
                </div>
                {kitDraft.logo_url && (
                  <div className="mt-2 p-2 rounded-lg bg-zinc-900 border border-zinc-800 inline-flex items-center gap-2">
                    {/* eslint-disable-next-line @next/next/no-img-element */}
                    <img src={kitDraft.logo_url} alt="Logo Preview" className="h-8 w-auto max-w-[140px] object-contain" />
                    <button
                      type="button"
                      onClick={() => setKitDraft({ ...kitDraft, logo_url: null })}
                      className="text-[10px] text-rose-400 hover:underline"
                    >
                      Remove
                    </button>
                  </div>
                )}
              </div>

              <div className="grid grid-cols-3 gap-3">
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Primary Color</label>
                  <input
                    type="color"
                    value={kitDraft.primary_color}
                    onChange={(e) => setKitDraft({ ...kitDraft, primary_color: e.target.value })}
                    className="w-full h-9 rounded-lg bg-zinc-900 border border-zinc-800 cursor-pointer"
                  />
                </div>
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Accent Color</label>
                  <input
                    type="color"
                    value={kitDraft.accent_color}
                    onChange={(e) => setKitDraft({ ...kitDraft, accent_color: e.target.value })}
                    className="w-full h-9 rounded-lg bg-zinc-900 border border-zinc-800 cursor-pointer"
                  />
                </div>
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Dark BG</label>
                  <input
                    type="color"
                    value={kitDraft.background_color}
                    onChange={(e) => setKitDraft({ ...kitDraft, background_color: e.target.value })}
                    className="w-full h-9 rounded-lg bg-zinc-900 border border-zinc-800 cursor-pointer"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Default Author Byline</label>
                  <input
                    type="text"
                    value={kitDraft.author_name}
                    onChange={(e) => setKitDraft({ ...kitDraft, author_name: e.target.value })}
                    className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white"
                  />
                </div>
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Blog Base URL Path</label>
                  <input
                    type="text"
                    value={kitDraft.blog_base_path}
                    onChange={(e) => setKitDraft({ ...kitDraft, blog_base_path: e.target.value })}
                    placeholder="/blog"
                    className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white font-mono"
                  />
                </div>
              </div>
            </div>

            <div className="px-6 py-4 border-t border-zinc-800 flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setShowBrandKitModal(false)}
                className="px-4 py-2 rounded-xl text-xs bg-zinc-900 border border-zinc-700 text-zinc-300"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={isSavingKit}
                onClick={() => handleSaveBrandKit()}
                className="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-500 text-zinc-950 disabled:opacity-50"
              >
                {isSavingKit ? 'Saving...' : 'Save Brand Kit'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* New Brief Modal */}
      {isBriefModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4">
          <div className="bg-zinc-950 border border-zinc-800 rounded-2xl max-w-md w-full p-6 space-y-4">
            <div className="flex items-center justify-between">
              <h3 className="text-sm font-bold text-white">Generate SERP-Grounded SEO Brief</h3>
              <button type="button" onClick={() => setIsBriefModalOpen(false)} className="text-zinc-400 hover:text-white">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="space-y-3">
              <div>
                <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Target Keyword / Topic</label>
                <input
                  type="text"
                  value={briefTopic}
                  onChange={(e) => setBriefTopic(e.target.value)}
                  className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Search Intent</label>
                  <select
                    value={briefIntent}
                    onChange={(e) => setBriefIntent(e.target.value as any)}
                    className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white"
                  >
                    <option value="informational">Informational</option>
                    <option value="commercial">Commercial</option>
                    <option value="transactional">Transactional</option>
                    <option value="navigational">Navigational</option>
                  </select>
                </div>
                <div>
                  <label className="text-[11px] font-semibold text-zinc-400 block mb-1">Target Word Count</label>
                  <input
                    type="number"
                    value={briefWordCount}
                    onChange={(e) => setBriefWordCount(Number(e.target.value))}
                    className="w-full px-3 py-2 text-xs rounded-xl bg-zinc-900 border border-zinc-800 text-white"
                  />
                </div>
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button
                type="button"
                onClick={() => setIsBriefModalOpen(false)}
                className="px-4 py-2 rounded-xl text-xs bg-zinc-900 text-zinc-300"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={isGeneratingBrief}
                onClick={handleCreateBrief}
                className="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-500 text-zinc-950 disabled:opacity-50"
              >
                {isGeneratingBrief ? 'Synthesizing...' : 'Generate Brief'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Brief Detail Drawer */}
      {activeBrief && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4">
          <div className="bg-zinc-950 border border-zinc-800 rounded-2xl max-w-2xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4">
            <div className="flex items-start justify-between gap-4">
              <div>
                <h3 className="text-base font-bold text-white">{activeBrief.suggested_title}</h3>
                <p className="text-xs text-emerald-400 font-mono mt-0.5">Keyword: {activeBrief.target_keyword}</p>
              </div>
              <button type="button" onClick={() => setActiveBrief(null)} className="text-zinc-400 hover:text-white">
                <X className="w-4 h-4" />
              </button>
            </div>
            <p className="text-xs text-zinc-400">{activeBrief.suggested_meta_description}</p>
            {activeBrief.outline && activeBrief.outline.length > 0 && (
              <div className="space-y-2">
                <h4 className="text-xs font-bold uppercase tracking-wider text-zinc-400">Recommended Outline</h4>
                {activeBrief.outline.map((sec, i) => (
                  <div key={i} className="p-3 rounded-xl bg-zinc-900/60 border border-zinc-800">
                    <div className="text-xs font-bold text-white">H{sec.level}: {sec.heading}</div>
                    <ul className="list-disc pl-5 mt-1 text-[11px] text-zinc-400 space-y-0.5">
                      {(sec.key_points || []).map((pt, j) => (
                        <li key={j}>{pt}</li>
                      ))}
                    </ul>
                  </div>
                ))}
              </div>
            )}
            <div className="flex justify-end gap-2 pt-3 border-t border-zinc-800">
              <button
                type="button"
                onClick={() => setActiveBrief(null)}
                className="px-4 py-2 rounded-xl text-xs bg-zinc-900 text-zinc-300"
              >
                Close
              </button>
              <button
                type="button"
                disabled={isDraftingArticle}
                onClick={() => handleDraftFromBrief(activeBrief.id)}
                className="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-500 text-zinc-950 flex items-center gap-1.5"
              >
                <Send className="w-3.5 h-3.5" /> Write Natural Blog from Brief
              </button>
            </div>
          </div>
        </div>
      )}

      {/* 1-Click Permission-Gated Publish Modal */}
      {showPublishModal && activeArticle && (
        <PublishBlogModal
          website={website}
          article={activeArticle}
          channels={channels}
          onClose={() => setShowPublishModal(false)}
          onChannelsUpdated={loadData}
          onPublish={handlePublishLive}
        />
      )}
    </div>
  );
}
