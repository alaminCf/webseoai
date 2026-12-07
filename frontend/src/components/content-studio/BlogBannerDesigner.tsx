'use client';

import React, { useEffect, useRef, useState } from 'react';
import {
  Image as ImageIcon,
  Download,
  Save,
  Upload,
  Palette,
  Sparkles,
  CheckCircle2,
  RefreshCw,
  Shapes,
  Wand2,
  Globe,
  X,
} from 'lucide-react';
import { ArticleBannerConfig, ContentBrandKit } from '@/types';
import { api } from '@/lib/api';
import {
  BannerGraphicTheme,
  detectGraphicThemeFromTopic,
  getTopicPalette,
  renderBannerToCanvas,
} from './bannerCanvasRenderer';

interface BlogBannerDesignerProps {
  websiteId?: number;
  targetKeyword?: string;
  category?: string;
  initialConfig: ArticleBannerConfig;
  brandKit: ContentBrandKit | null;
  savedImageData?: string | null;
  isSaving?: boolean;
  onSaveBanner: (config: ArticleBannerConfig, dataUrl: string) => Promise<void>;
  onUploadLogoToBrandKit?: (logoDataUrl: string) => Promise<void>;
  onBrandKitUpdated?: (kit: ContentBrandKit) => void;
}

const TEMPLATES: Array<{ id: ArticleBannerConfig['template']; label: string; desc: string }> = [
  { id: 'editorial_dark', label: 'Editorial Dark', desc: 'Sleek dark gradient & glow' },
  { id: 'modern_split', label: 'Modern Split', desc: 'Asymmetric brand graphic panel' },
  { id: 'bold_magazine', label: 'Bold Magazine', desc: 'Vibrant full-bleed hero frame' },
  { id: 'minimal_grid', label: 'Minimal Light Grid', desc: 'Crisp white studio cover' },
];

const GRAPHIC_THEMES: Array<{ id: BannerGraphicTheme; label: string }> = [
  { id: 'elderly_care', label: 'Elderly Care' },
  { id: 'baby_nanny', label: 'Baby & Nanny' },
  { id: 'home_nursing', label: 'Home Nursing' },
  { id: 'medical_transport', label: 'Medical Transport' },
  { id: 'physiotherapy', label: 'Physiotherapy' },
  { id: 'healthcare', label: 'Care & Medical' },
  { id: 'pricing_guide', label: 'Pricing Guide' },
  { id: 'home_service', label: 'Home Services' },
  { id: 'real_estate', label: 'Real Estate' },
  { id: 'seo_growth', label: 'SEO & Growth' },
  { id: 'ecommerce', label: 'Product / Shop' },
  { id: 'finance', label: 'Finance' },
  { id: 'tech_ai', label: 'Tech & AI' },
  { id: 'editorial', label: 'Editorial Guide' },
];

export function BlogBannerDesigner({
  websiteId,
  targetKeyword,
  category,
  initialConfig,
  brandKit,
  savedImageData,
  isSaving = false,
  onSaveBanner,
  onUploadLogoToBrandKit,
  onBrandKitUpdated,
}: BlogBannerDesignerProps) {
  const canvasRef = useRef<HTMLCanvasElement | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  const detectedTheme =
    initialConfig.graphic_theme ||
    detectGraphicThemeFromTopic(`${targetKeyword || ''} ${initialConfig.headline || ''} ${category || ''}`);
  const defaultPalette = getTopicPalette(detectedTheme);

  const [config, setConfig] = useState<ArticleBannerConfig>(() => ({
    template: initialConfig.template || brandKit?.default_banner_template || 'editorial_dark',
    graphic_theme: detectedTheme,
    headline: initialConfig.headline || 'Your Blog Post Headline',
    subtitle: initialConfig.subtitle || 'Practical Insights & Step-by-Step Guide',
    badge_text: initialConfig.badge_text || (category || 'SEO GUIDE').toUpperCase(),
    reading_time: initialConfig.reading_time || '3 min read',
    brand_name: initialConfig.brand_name || brandKit?.brand_name || 'Your Brand',
    domain: (initialConfig.domain || '').replace(/^www\./i, ''),
    logo_url: initialConfig.logo_url ?? brandKit?.logo_url ?? null,
    logo_data_uri: initialConfig.logo_data_uri ?? brandKit?.logo_data_uri ?? null,
    ai_artwork_url: initialConfig.ai_artwork_url ?? null,
    primary_color: initialConfig.primary_color || defaultPalette.primary,
    accent_color: initialConfig.accent_color || defaultPalette.accent,
    background_color: initialConfig.background_color || defaultPalette.background,
    author_name: initialConfig.author_name || brandKit?.author_name || 'Editorial Team',
  }));

  const [loadedLogo, setLoadedLogo] = useState<HTMLImageElement | null>(null);
  const [loadedArtwork, setLoadedArtwork] = useState<HTMLImageElement | null>(null);
  const [logoStatus, setLogoStatus] = useState<'none' | 'loaded' | 'cors_fallback'>('none');
  const [lastSavedAt, setLastSavedAt] = useState<string | null>(savedImageData ? 'Saved' : null);
  const [isGeneratingAiArt, setIsGeneratingAiArt] = useState(false);
  const [isFetchingLogo, setIsFetchingLogo] = useState(false);
  const [aiArtNotice, setAiArtNotice] = useState<string | null>(null);

  // Sync newly resolved CORS-free logo_data_uri from brandKit automatically
  useEffect(() => {
    if (brandKit?.logo_data_uri && !config.logo_data_uri) {
      setConfig((prev) => ({
        ...prev,
        logo_url: brandKit.logo_url || prev.logo_url,
        logo_data_uri: brandKit.logo_data_uri || prev.logo_data_uri,
      }));
    }
  }, [brandKit?.logo_data_uri, brandKit?.logo_url, config.logo_data_uri]);

  const effectiveLogoSrc = config.logo_data_uri || config.logo_url || null;

  useEffect(() => {
    if (!effectiveLogoSrc) {
      setLoadedLogo(null);
      setLogoStatus('none');
      return;
    }
    let cancelled = false;
    const img = new window.Image();
    if (!effectiveLogoSrc.startsWith('data:')) {
      img.crossOrigin = 'anonymous';
    }
    img.onload = () => {
      if (!cancelled) {
        setLoadedLogo(img);
        setLogoStatus('loaded');
      }
    };
    img.onerror = () => {
      if (!cancelled) {
        setLoadedLogo(null);
        setLogoStatus('cors_fallback');
      }
    };
    img.src = effectiveLogoSrc;
    return () => {
      cancelled = true;
    };
  }, [effectiveLogoSrc]);

  useEffect(() => {
    if (!config.ai_artwork_url) {
      setLoadedArtwork(null);
      return;
    }
    let cancelled = false;
    const img = new window.Image();
    if (!config.ai_artwork_url.startsWith('data:')) {
      img.crossOrigin = 'anonymous';
    }
    img.onload = () => {
      if (!cancelled) setLoadedArtwork(img);
    };
    img.onerror = () => {
      if (!cancelled) setLoadedArtwork(null);
    };
    img.src = config.ai_artwork_url;
    return () => {
      cancelled = true;
    };
  }, [config.ai_artwork_url]);

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    renderBannerToCanvas(canvas, config, effectiveLogoSrc ? loadedLogo : null, loadedArtwork);
  }, [config, loadedLogo, loadedArtwork, effectiveLogoSrc]);

  const exportBannerDataUrl = (): string => {
    const canvas = canvasRef.current;
    if (!canvas) return '';
    try {
      return canvas.toDataURL('image/png', 0.92);
    } catch {
      return '';
    }
  };

  const handleSave = async () => {
    const dataUrl = exportBannerDataUrl();
    await onSaveBanner(config, dataUrl);
    setLastSavedAt(new Date().toLocaleTimeString());
  };

  const handleGenerateAiTopicBanner = async () => {
    if (!websiteId) return;
    setIsGeneratingAiArt(true);
    setAiArtNotice(null);
    try {
      const res = await api.post<{
        artwork_data_uri: string | null;
        source: 'gemini_ai' | 'vector_scene';
        graphic_theme: BannerGraphicTheme;
        palette: { primary: string; accent: string; background: string };
      }>(`/websites/${websiteId}/content/generate-banner-artwork`, {
        title: config.headline,
        keyword: targetKeyword || config.subtitle || config.headline,
        category: category || config.badge_text || '',
      });
      if (res.success && res.data) {
        const { artwork_data_uri, source, graphic_theme, palette } = res.data;
        setConfig((prev) => ({
          ...prev,
          graphic_theme: graphic_theme || prev.graphic_theme,
          ai_artwork_url: artwork_data_uri || null,
          primary_color: palette?.primary || prev.primary_color,
          accent_color: palette?.accent || prev.accent_color,
          background_color: palette?.background || prev.background_color,
        }));
        setAiArtNotice(
          source === 'gemini_ai'
            ? 'Custom AI topic visual generated! Click "Save Banner to Post" to lock it in.'
            : 'Applied topic-matched palette & bespoke editorial scene for this keyword.'
        );
      } else {
        setAiArtNotice(res.error?.message || 'Could not generate AI artwork right now.');
      }
    } catch {
      setAiArtNotice('Network error while generating AI topic banner.');
    } finally {
      setIsGeneratingAiArt(false);
    }
  };

  const handleAutoFetchSiteLogo = async () => {
    if (!websiteId) return;
    setIsFetchingLogo(true);
    try {
      const res = await api.post<ContentBrandKit>(`/websites/${websiteId}/content/refresh-brand-logo`, {});
      if (res.success && res.data) {
        setConfig((prev) => ({
          ...prev,
          logo_url: res.data?.logo_url ?? prev.logo_url,
          logo_data_uri: res.data?.logo_data_uri ?? prev.logo_data_uri,
        }));
        if (onBrandKitUpdated) {
          onBrandKitUpdated(res.data);
        }
      }
    } finally {
      setIsFetchingLogo(false);
    }
  };

  const handleDownload = () => {
    const dataUrl = exportBannerDataUrl();
    if (!dataUrl) return;
    const a = document.createElement('a');
    a.href = dataUrl;
    a.download = `${(config.headline || 'blog-banner').toLowerCase().replace(/[^a-z0-9]+/g, '-').slice(0, 48)}-1200x630.png`;
    a.click();
  };

  const handleLogoFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = async () => {
      const dataUri = String(reader.result || '');
      if (dataUri) {
        setConfig((prev) => ({ ...prev, logo_url: dataUri, logo_data_uri: dataUri }));
        if (onUploadLogoToBrandKit) {
          await onUploadLogoToBrandKit(dataUri);
        }
      }
    };
    reader.readAsDataURL(file);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h4 className="text-sm font-bold text-white flex items-center gap-2">
            <ImageIcon className="w-4 h-4 text-emerald-400" />
            AI Topic-Graphic Branded Blog Banner Designer (1200×630)
          </h4>
          <p className="text-xs text-zinc-400 mt-0.5">
            Designs a unique visual tailored to this blog&apos;s topic with your original Website Logo. Auto-uploads as Featured Image on publish.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {lastSavedAt && (
            <span className="text-[11px] text-emerald-400 flex items-center gap-1 bg-emerald-500/10 border border-emerald-500/20 px-2.5 py-1 rounded-full">
              <CheckCircle2 className="w-3 h-3" /> {lastSavedAt === 'Saved' ? 'Banner Saved' : `Saved ${lastSavedAt}`}
            </span>
          )}
          {websiteId && (
            <button
              type="button"
              disabled={isGeneratingAiArt}
              onClick={handleGenerateAiTopicBanner}
              className="px-3 py-2 text-xs font-semibold rounded-lg bg-indigo-500/20 border border-indigo-400/40 text-indigo-200 hover:bg-indigo-500/30 flex items-center gap-1.5 disabled:opacity-60"
            >
              {isGeneratingAiArt ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <Wand2 className="w-3.5 h-3.5" />}
              {isGeneratingAiArt ? 'Designing AI Visual...' : 'AI Design Banner for Topic'}
            </button>
          )}
          <button
            type="button"
            onClick={handleDownload}
            className="px-3 py-2 text-xs font-medium rounded-lg bg-zinc-900 border border-zinc-700 text-zinc-200 hover:bg-zinc-800 flex items-center gap-1.5"
          >
            <Download className="w-3.5 h-3.5" /> Download PNG
          </button>
          <button
            type="button"
            disabled={isSaving}
            onClick={handleSave}
            className="px-3.5 py-2 text-xs font-semibold rounded-lg bg-emerald-500 hover:bg-emerald-400 text-zinc-950 flex items-center gap-1.5 disabled:opacity-60"
          >
            {isSaving ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <Save className="w-3.5 h-3.5" />}
            Save Banner to Post
          </button>
        </div>
      </div>

      {aiArtNotice && (
        <div className="flex items-center justify-between gap-2 text-xs text-indigo-200 bg-indigo-500/10 border border-indigo-500/30 rounded-xl px-3.5 py-2">
          <span>{aiArtNotice}</span>
          {config.ai_artwork_url && (
            <button
              type="button"
              onClick={() => setConfig((prev) => ({ ...prev, ai_artwork_url: null }))}
              className="text-[11px] text-zinc-300 hover:text-white flex items-center gap-1 shrink-0"
            >
              <X className="w-3 h-3" /> Switch to Vector Scene
            </button>
          )}
        </div>
      )}

      {/* Live 1200x630 Canvas Preview */}
      <div className="rounded-2xl overflow-hidden border border-zinc-800 bg-zinc-950 shadow-2xl">
        <canvas
          ref={canvasRef}
          width={1200}
          height={630}
          className="w-full h-auto block aspect-[1200/630]"
        />
      </div>

      {/* Topic Graphic Illustration Selector */}
      <div className="bg-zinc-900/50 border border-zinc-800/80 rounded-xl p-3.5 space-y-2">
        <div className="flex items-center justify-between gap-2">
          <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-400 flex items-center gap-1.5">
            <Shapes className="w-3.5 h-3.5 text-emerald-400" /> Topic Scene &amp; Color Palette (Auto-Matched to Blog Topic)
          </div>
          {config.ai_artwork_url && (
            <span className="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded-full bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
              AI Custom Artwork Active
            </span>
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          {GRAPHIC_THEMES.map((g) => (
            <button
              key={g.id}
              type="button"
              onClick={() => {
                const pal = getTopicPalette(g.id);
                setConfig((prev) => ({
                  ...prev,
                  graphic_theme: g.id,
                  ai_artwork_url: null,
                  primary_color: pal.primary,
                  accent_color: pal.accent,
                  background_color: pal.background,
                }));
              }}
              className={`px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all ${
                config.graphic_theme === g.id && !config.ai_artwork_url
                  ? 'bg-emerald-500/15 border-emerald-500/60 text-emerald-300'
                  : 'bg-zinc-950 border-zinc-800 text-zinc-400 hover:text-zinc-200'
              }`}
            >
              {g.label}
            </button>
          ))}
        </div>
      </div>

      {/* Template Switcher */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-2.5">
        {TEMPLATES.map((tpl) => (
          <button
            key={tpl.id}
            type="button"
            onClick={() => setConfig((prev) => ({ ...prev, template: tpl.id }))}
            className={`text-left p-3 rounded-xl border transition-all ${
              config.template === tpl.id
                ? 'bg-emerald-500/10 border-emerald-500/60 text-white'
                : 'bg-zinc-900/60 border-zinc-800 text-zinc-400 hover:border-zinc-700'
            }`}
          >
            <div className="text-xs font-semibold flex items-center justify-between">
              {tpl.label}
              {config.template === tpl.id && <Sparkles className="w-3 h-3 text-emerald-400" />}
            </div>
            <div className="text-[11px] text-zinc-500 mt-0.5">{tpl.desc}</div>
          </button>
        ))}
      </div>

      {/* Controls Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 bg-zinc-900/50 border border-zinc-800/80 rounded-xl p-4">
        <div className="space-y-3">
          <div>
            <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
              Banner Headline
            </label>
            <input
              type="text"
              value={config.headline}
              onChange={(e) => setConfig((prev) => ({ ...prev, headline: e.target.value }))}
              className="w-full px-3 py-2 text-xs rounded-lg bg-zinc-950 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
            />
          </div>
          <div>
            <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
              Topic Subtitle
            </label>
            <input
              type="text"
              value={config.subtitle || ''}
              onChange={(e) => setConfig((prev) => ({ ...prev, subtitle: e.target.value }))}
              className="w-full px-3 py-2 text-xs rounded-lg bg-zinc-950 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
                Category Pill
              </label>
              <input
                type="text"
                value={config.badge_text || ''}
                onChange={(e) => setConfig((prev) => ({ ...prev, badge_text: e.target.value }))}
                className="w-full px-3 py-2 text-xs rounded-lg bg-zinc-950 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
              />
            </div>
            <div>
              <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
                Author / Byline
              </label>
              <input
                type="text"
                value={config.author_name || ''}
                onChange={(e) => setConfig((prev) => ({ ...prev, author_name: e.target.value }))}
                className="w-full px-3 py-2 text-xs rounded-lg bg-zinc-950 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
              />
            </div>
          </div>
        </div>

        <div className="space-y-3">
          <div>
            <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
              Original Website Logo (Auto-Fetched or Upload PNG/SVG)
            </label>
            <div className="flex flex-wrap gap-2">
              <input
                type="text"
                placeholder="https://yourdomain.com/images/logo.png"
                value={config.logo_url?.startsWith('data:') ? '(Uploaded Company Logo)' : (config.logo_url || '')}
                onChange={(e) => setConfig((prev) => ({ ...prev, logo_url: e.target.value || null, logo_data_uri: null }))}
                className="flex-1 min-w-[160px] px-3 py-2 text-xs rounded-lg bg-zinc-950 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
              />
              <input
                ref={fileInputRef}
                type="file"
                accept="image/png,image/jpeg,image/webp,image/svg+xml"
                onChange={handleLogoFileChange}
                className="hidden"
              />
              {websiteId && (
                <button
                  type="button"
                  disabled={isFetchingLogo}
                  onClick={handleAutoFetchSiteLogo}
                  className="px-3 py-2 text-xs font-medium rounded-lg bg-emerald-500/15 border border-emerald-500/40 hover:bg-emerald-500/25 text-emerald-300 flex items-center gap-1.5 shrink-0 disabled:opacity-60"
                >
                  {isFetchingLogo ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <Globe className="w-3.5 h-3.5" />}
                  Fetch Site Logo
                </button>
              )}
              <button
                type="button"
                onClick={() => fileInputRef.current?.click()}
                className="px-3 py-2 text-xs font-medium rounded-lg bg-zinc-800 hover:bg-zinc-700 text-zinc-100 flex items-center gap-1.5 shrink-0"
              >
                <Upload className="w-3.5 h-3.5" /> Upload
              </button>
            </div>
            {logoStatus === 'loaded' && (
              <p className="text-[11px] text-emerald-400 mt-1 flex items-center gap-1">
                <CheckCircle2 className="w-3 h-3" /> Original website logo embedded cleanly (CORS-free high-res PNG).
              </p>
            )}
            {logoStatus === 'cors_fallback' && (
              <p className="text-[11px] text-amber-400 mt-1">
                External logo URL blocks direct browser access. Click &quot;Fetch Site Logo&quot; to proxy it server-side or upload PNG.
              </p>
            )}
          </div>

          <div className="grid grid-cols-3 gap-3">
            <div>
              <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 flex items-center gap-1 mb-1">
                <Palette className="w-3 h-3" /> Primary
              </label>
              <div className="flex items-center gap-2 bg-zinc-950 border border-zinc-800 rounded-lg p-1.5">
                <input
                  type="color"
                  value={config.primary_color || '#10b981'}
                  onChange={(e) => setConfig((prev) => ({ ...prev, primary_color: e.target.value }))}
                  className="w-7 h-6 rounded bg-transparent cursor-pointer border-0"
                />
                <span className="text-[11px] text-zinc-300 font-mono">{config.primary_color}</span>
              </div>
            </div>
            <div>
              <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
                Accent
              </label>
              <div className="flex items-center gap-2 bg-zinc-950 border border-zinc-800 rounded-lg p-1.5">
                <input
                  type="color"
                  value={config.accent_color || '#3b82f6'}
                  onChange={(e) => setConfig((prev) => ({ ...prev, accent_color: e.target.value }))}
                  className="w-7 h-6 rounded bg-transparent cursor-pointer border-0"
                />
                <span className="text-[11px] text-zinc-300 font-mono">{config.accent_color}</span>
              </div>
            </div>
            <div>
              <label className="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 block mb-1">
                Background
              </label>
              <div className="flex items-center gap-2 bg-zinc-950 border border-zinc-800 rounded-lg p-1.5">
                <input
                  type="color"
                  value={config.background_color || '#09090b'}
                  onChange={(e) => setConfig((prev) => ({ ...prev, background_color: e.target.value }))}
                  className="w-7 h-6 rounded bg-transparent cursor-pointer border-0"
                />
                <span className="text-[11px] text-zinc-300 font-mono">{config.background_color}</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
