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
} from 'lucide-react';
import { ArticleBannerConfig, ContentBrandKit } from '@/types';

interface BlogBannerDesignerProps {
  initialConfig: ArticleBannerConfig;
  brandKit: ContentBrandKit | null;
  savedImageData?: string | null;
  isSaving?: boolean;
  onSaveBanner: (config: ArticleBannerConfig, dataUrl: string) => Promise<void>;
  onUploadLogoToBrandKit?: (logoDataUrl: string) => Promise<void>;
}

const TEMPLATES: Array<{ id: ArticleBannerConfig['template']; label: string; desc: string }> = [
  { id: 'editorial_dark', label: 'Editorial Dark', desc: 'Sleek dark gradient & glow' },
  { id: 'modern_split', label: 'Modern Split', desc: 'Asymmetric brand panel' },
  { id: 'bold_magazine', label: 'Bold Magazine', desc: 'Vibrant full-bleed hero' },
  { id: 'minimal_grid', label: 'Minimal Light Grid', desc: 'Crisp white studio cover' },
];

function wrapLines(ctx: CanvasRenderingContext2D, text: string, maxWidth: number, maxLines: number): string[] {
  const words = text.trim().split(/\s+/);
  const lines: string[] = [];
  let current = '';

  for (const word of words) {
    const test = current ? `${current} ${word}` : word;
    if (ctx.measureText(test).width > maxWidth && current) {
      lines.push(current);
      current = word;
      if (lines.length === maxLines - 1) break;
    } else {
      current = test;
    }
  }
  if (current) {
    lines.push(current);
  }
  return lines.slice(0, maxLines);
}

function drawRoundedRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number
) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

export function BlogBannerDesigner({
  initialConfig,
  brandKit,
  savedImageData,
  isSaving = false,
  onSaveBanner,
  onUploadLogoToBrandKit,
}: BlogBannerDesignerProps) {
  const canvasRef = useRef<HTMLCanvasElement | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);

  const [config, setConfig] = useState<ArticleBannerConfig>(() => ({
    template: initialConfig.template || brandKit?.default_banner_template || 'editorial_dark',
    headline: initialConfig.headline || 'Your Blog Post Headline',
    subtitle: initialConfig.subtitle || 'Practical Insights & Step-by-Step Guide',
    badge_text: initialConfig.badge_text || 'SEO GUIDE',
    reading_time: initialConfig.reading_time || '6 min read',
    brand_name: initialConfig.brand_name || brandKit?.brand_name || 'Your Brand',
    domain: initialConfig.domain || '',
    logo_url: initialConfig.logo_url ?? brandKit?.logo_url ?? null,
    primary_color: initialConfig.primary_color || brandKit?.primary_color || '#10b981',
    accent_color: initialConfig.accent_color || brandKit?.accent_color || '#3b82f6',
    background_color: initialConfig.background_color || brandKit?.background_color || '#09090b',
    author_name: initialConfig.author_name || brandKit?.author_name || 'Editorial Team',
  }));

  const [loadedLogo, setLoadedLogo] = useState<HTMLImageElement | null>(null);
  const [logoStatus, setLogoStatus] = useState<'none' | 'loaded' | 'cors_fallback'>('none');
  const [lastSavedAt, setLastSavedAt] = useState<string | null>(savedImageData ? 'Saved' : null);

  // Sync if article changes
  useEffect(() => {
    setConfig((prev) => ({
      ...prev,
      ...initialConfig,
      logo_url: initialConfig.logo_url ?? brandKit?.logo_url ?? prev.logo_url ?? null,
    }));
  }, [initialConfig.headline, initialConfig.domain]);

  // Load company logo image safely for Canvas compositing
  useEffect(() => {
    if (!config.logo_url) {
      setLoadedLogo(null);
      setLogoStatus('none');
      return;
    }

    const img = new window.Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => {
      setLoadedLogo(img);
      setLogoStatus('loaded');
    };
    img.onerror = () => {
      setLoadedLogo(null);
      setLogoStatus('cors_fallback');
    };
    img.src = config.logo_url;
  }, [config.logo_url]);

  // Render 1200x630 Branded Blog Banner on Canvas whenever config or logo changes
  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const W = 1200;
    const H = 630;
    const primary = config.primary_color || '#10b981';
    const accent = config.accent_color || '#3b82f6';
    const bgDark = config.background_color || '#09090b';
    const isLight = config.template === 'minimal_grid';

    ctx.clearRect(0, 0, W, H);

    // 1. Background by Template
    if (config.template === 'editorial_dark') {
      const grad = ctx.createLinearGradient(0, 0, W, H);
      grad.addColorStop(0, bgDark);
      grad.addColorStop(1, '#111827');
      ctx.fillStyle = grad;
      ctx.fillRect(0, 0, W, H);

      // Ambient brand glow orbs
      const orb1 = ctx.createRadialGradient(W * 0.85, H * 0.2, 10, W * 0.85, H * 0.2, 420);
      orb1.addColorStop(0, primary + '55');
      orb1.addColorStop(1, 'transparent');
      ctx.fillStyle = orb1;
      ctx.fillRect(0, 0, W, H);

      const orb2 = ctx.createRadialGradient(W * 0.12, H * 0.9, 10, W * 0.12, H * 0.9, 360);
      orb2.addColorStop(0, accent + '40');
      orb2.addColorStop(1, 'transparent');
      ctx.fillStyle = orb2;
      ctx.fillRect(0, 0, W, H);

      // Subtle architectural grid lines
      ctx.strokeStyle = 'rgba(255,255,255,0.04)';
      ctx.lineWidth = 1;
      for (let x = 0; x < W; x += 60) {
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x, H);
        ctx.stroke();
      }
      for (let y = 0; y < H; y += 60) {
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.lineTo(W, y);
        ctx.stroke();
      }

      // Left vertical brand accent bar
      ctx.fillStyle = primary;
      ctx.fillRect(0, 0, 12, H);
    } else if (config.template === 'modern_split') {
      ctx.fillStyle = bgDark;
      ctx.fillRect(0, 0, W, H);

      // Right angled brand showcase panel
      ctx.save();
      ctx.beginPath();
      ctx.moveTo(W * 0.72, 0);
      ctx.lineTo(W, 0);
      ctx.lineTo(W, H);
      ctx.lineTo(W * 0.62, H);
      ctx.closePath();
      const splitGrad = ctx.createLinearGradient(W * 0.62, 0, W, H);
      splitGrad.addColorStop(0, primary);
      splitGrad.addColorStop(1, accent);
      ctx.fillStyle = splitGrad;
      ctx.fill();
      ctx.restore();

      // Decorative translucent rings on right panel
      ctx.strokeStyle = 'rgba(255,255,255,0.18)';
      ctx.lineWidth = 2;
      ctx.beginPath();
      ctx.arc(W * 0.86, H * 0.5, 160, 0, Math.PI * 2);
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(W * 0.86, H * 0.5, 230, 0, Math.PI * 2);
      ctx.stroke();
    } else if (config.template === 'bold_magazine') {
      const grad = ctx.createLinearGradient(0, 0, W, H);
      grad.addColorStop(0, primary);
      grad.addColorStop(0.55, bgDark);
      grad.addColorStop(1, accent);
      ctx.fillStyle = grad;
      ctx.fillRect(0, 0, W, H);

      // Inner dark glass frame
      drawRoundedRect(ctx, 44, 44, W - 88, H - 88, 28);
      ctx.fillStyle = 'rgba(9, 9, 11, 0.78)';
      ctx.fill();
      ctx.strokeStyle = 'rgba(255,255,255,0.16)';
      ctx.lineWidth = 2;
      ctx.stroke();
    } else {
      // minimal_grid (Light Editorial Studio)
      ctx.fillStyle = '#f8fafc';
      ctx.fillRect(0, 0, W, H);

      ctx.strokeStyle = 'rgba(15,23,42,0.06)';
      ctx.lineWidth = 1;
      for (let x = 0; x < W; x += 48) {
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x, H);
        ctx.stroke();
      }
      for (let y = 0; y < H; y += 48) {
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.lineTo(W, y);
        ctx.stroke();
      }

      // Top brand accent strip
      const stripGrad = ctx.createLinearGradient(0, 0, W, 0);
      stripGrad.addColorStop(0, primary);
      stripGrad.addColorStop(1, accent);
      ctx.fillStyle = stripGrad;
      ctx.fillRect(0, 0, W, 14);
    }

    const padX = config.template === 'bold_magazine' ? 92 : 76;
    const textMaxW = config.template === 'modern_split' ? 670 : W - padX * 2;
    const textMain = isLight ? '#0f172a' : '#ffffff';
    const textMuted = isLight ? '#475569' : '#cbd5e1';

    // 2. Top Brand Row: Company Logo + Brand Name + Category Pill
    const topY = config.template === 'bold_magazine' ? 92 : 72;
    let brandX = padX;

    if (loadedLogo) {
      const boxH = 54;
      const ratio = loadedLogo.width / Math.max(1, loadedLogo.height);
      const drawW = Math.min(180, Math.max(44, boxH * ratio));
      const drawH = drawW / Math.max(0.2, ratio);

      // Subtle logo plate for crisp contrast
      drawRoundedRect(ctx, brandX, topY - 4, drawW + 18, 62, 14);
      ctx.fillStyle = isLight ? 'rgba(15,23,42,0.06)' : 'rgba(255,255,255,0.10)';
      ctx.fill();
      ctx.drawImage(loadedLogo, brandX + 9, topY + (54 - Math.min(48, drawH)) / 2, drawW, Math.min(48, drawH));
      brandX += drawW + 32;
    } else {
      // Stylized Brand Monogram Avatar when no logo uploaded yet
      drawRoundedRect(ctx, brandX, topY, 52, 52, 14);
      ctx.fillStyle = primary;
      ctx.fill();
      ctx.fillStyle = '#ffffff';
      ctx.font = 'bold 26px system-ui, -apple-system, sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText((config.brand_name || 'W').charAt(0).toUpperCase(), brandX + 26, topY + 27);
      ctx.textAlign = 'left';
      ctx.textBaseline = 'alphabetic';
      brandX += 68;
    }

    ctx.fillStyle = textMain;
    ctx.font = '700 24px system-ui, -apple-system, sans-serif';
    ctx.fillText(config.brand_name || 'Your Brand', brandX, topY + 24);
    if (config.domain) {
      ctx.fillStyle = textMuted;
      ctx.font = '500 16px system-ui, -apple-system, sans-serif';
      ctx.fillText(config.domain, brandX, topY + 46);
    }

    // Category Badge Pill
    const badge = (config.badge_text || 'SEO GUIDE').toUpperCase();
    ctx.font = '700 15px system-ui, -apple-system, sans-serif';
    const badgeW = Math.min(280, ctx.measureText(badge).width + 36);
    const badgeY = topY + 86;
    drawRoundedRect(ctx, padX, badgeY, badgeW, 36, 18);
    ctx.fillStyle = isLight ? primary + '22' : primary + '30';
    ctx.fill();
    ctx.strokeStyle = primary;
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.fillStyle = isLight ? primary : '#ecfdf5';
    ctx.fillText(badge, padX + 18, badgeY + 23);

    // 3. Main Topic Headline (auto-wrapped up to 3 lines)
    const headlineY = badgeY + 94;
    ctx.fillStyle = textMain;
    ctx.font = '800 50px system-ui, -apple-system, sans-serif';
    const headlineLines = wrapLines(ctx, config.headline || 'Blog Post Title', textMaxW, 3);
    headlineLines.forEach((line, idx) => {
      ctx.fillText(line, padX, headlineY + idx * 62);
    });

    // 4. Subtitle / Key Topic Line
    const subY = headlineY + headlineLines.length * 62 + 16;
    if (config.subtitle) {
      ctx.fillStyle = textMuted;
      ctx.font = '500 22px system-ui, -apple-system, sans-serif';
      const subLines = wrapLines(ctx, config.subtitle, textMaxW, 2);
      subLines.forEach((line, idx) => {
        ctx.fillText(line, padX, subY + idx * 32);
      });
    }

    // 5. Right-panel Brand Showcase Badge for `modern_split`
    if (config.template === 'modern_split') {
      drawRoundedRect(ctx, W * 0.74, H * 0.34, 240, 190, 22);
      ctx.fillStyle = 'rgba(9, 9, 11, 0.35)';
      ctx.fill();
      ctx.strokeStyle = 'rgba(255,255,255,0.28)';
      ctx.lineWidth = 1.5;
      ctx.stroke();

      ctx.fillStyle = '#ffffff';
      ctx.font = '700 18px system-ui, -apple-system, sans-serif';
      ctx.fillText('OFFICIAL BLOG', W * 0.74 + 26, H * 0.34 + 46);
      ctx.font = '800 32px system-ui, -apple-system, sans-serif';
      ctx.fillText(config.reading_time || '6 min read', W * 0.74 + 26, H * 0.34 + 102);
      ctx.fillStyle = 'rgba(255,255,255,0.85)';
      ctx.font = '500 16px system-ui, -apple-system, sans-serif';
      ctx.fillText((config.domain || config.brand_name || '').slice(0, 22), W * 0.74 + 26, H * 0.34 + 148);
    }

    // 6. Footer Bar: Author + Reading Time + Brand Strip
    const footerY = H - (config.template === 'bold_magazine' ? 78 : 56);
    ctx.strokeStyle = isLight ? 'rgba(15,23,42,0.12)' : 'rgba(255,255,255,0.14)';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(padX, footerY - 26);
    ctx.lineTo(config.template === 'modern_split' ? W * 0.6 : W - padX, footerY - 26);
    ctx.stroke();

    ctx.fillStyle = textMuted;
    ctx.font = '600 18px system-ui, -apple-system, sans-serif';
    const footerLeft = [config.author_name, config.reading_time].filter(Boolean).join('  •  ');
    ctx.fillText(footerLeft, padX, footerY + 4);

    if (config.template !== 'modern_split' && config.domain) {
      ctx.textAlign = 'right';
      ctx.fillStyle = primary;
      ctx.font = '700 18px system-ui, -apple-system, sans-serif';
      ctx.fillText(config.domain, W - padX, footerY + 4);
      ctx.textAlign = 'left';
    }
  }, [config, loadedLogo]);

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
        setConfig((prev) => ({ ...prev, logo_url: dataUri }));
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
            Company-Branded Blog Cover Banner Designer (1200×630)
          </h4>
          <p className="text-xs text-zinc-400 mt-0.5">
            Auto-styled with your company logo, brand colors, and blog topic. Automatically uploads as Featured Image on publish.
          </p>
        </div>
        <div className="flex items-center gap-2">
          {lastSavedAt && (
            <span className="text-[11px] text-emerald-400 flex items-center gap-1 bg-emerald-500/10 border border-emerald-500/20 px-2.5 py-1 rounded-full">
              <CheckCircle2 className="w-3 h-3" /> {lastSavedAt === 'Saved' ? 'Banner Saved' : `Saved ${lastSavedAt}`}
            </span>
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

      {/* Live 1200x630 Canvas Preview */}
      <div className="rounded-2xl overflow-hidden border border-zinc-800 bg-zinc-950 shadow-2xl">
        <canvas
          ref={canvasRef}
          width={1200}
          height={630}
          className="w-full h-auto block aspect-[1200/630]"
        />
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
              Company Logo (Upload PNG/SVG or Paste URL)
            </label>
            <div className="flex gap-2">
              <input
                type="text"
                placeholder="https://yourdomain.com/logo.png"
                value={config.logo_url?.startsWith('data:') ? '(Uploaded Company Logo)' : (config.logo_url || '')}
                onChange={(e) => setConfig((prev) => ({ ...prev, logo_url: e.target.value || null }))}
                className="flex-1 px-3 py-2 text-xs rounded-lg bg-zinc-950 border border-zinc-800 text-white focus:border-emerald-500 focus:outline-none"
              />
              <input
                ref={fileInputRef}
                type="file"
                accept="image/png,image/jpeg,image/webp,image/svg+xml"
                onChange={handleLogoFileChange}
                className="hidden"
              />
              <button
                type="button"
                onClick={() => fileInputRef.current?.click()}
                className="px-3 py-2 text-xs font-medium rounded-lg bg-zinc-800 hover:bg-zinc-700 text-zinc-100 flex items-center gap-1.5 shrink-0"
              >
                <Upload className="w-3.5 h-3.5" /> Upload Logo
              </button>
            </div>
            {logoStatus === 'cors_fallback' && (
              <p className="text-[11px] text-amber-400 mt-1">
                External logo URL blocks cross-origin canvas export. Click &quot;Upload Logo&quot; above to embed it cleanly in high-res PNG!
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
