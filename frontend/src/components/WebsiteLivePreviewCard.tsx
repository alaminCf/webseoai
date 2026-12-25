'use client';

import React, { useEffect, useState, useRef } from 'react';
import {
  Globe,
  Lock,
  Monitor,
  Smartphone,
  Sparkles,
  ExternalLink,
  RefreshCw,
  ShieldCheck,
  Zap,
  Server,
  Code2,
  Image as ImageIcon,
  CheckCircle2,
  Cpu,
  Radio,
} from 'lucide-react';
import { api } from '@/lib/api';

export interface WebsiteLivePreviewData {
  reachable: boolean;
  url: string;
  final_url: string;
  domain: string;
  ssl: boolean;
  http_status: number | null;
  ttfb_ms: number | null;
  html_kb: number | null;
  server: string | null;
  platform_detected: string;
  iframe_allowed: boolean;
  title: string | null;
  description: string | null;
  h1: string | null;
  theme_color: string | null;
  logo_url: string | null;
  favicon_url: string | null;
  og_image: string | null;
  screenshot_url: string | null;
  mobile_screenshot_url: string | null;
  nav_items: string[];
  metrics: {
    images_count: number;
    scripts_count: number;
    stylesheets_count: number;
    has_viewport: boolean;
    has_schema_ld: boolean;
  };
  error?: string;
}

// Client-side memory cache so switching tabs or cards renders instantaneously
const previewCache = new Map<string, WebsiteLivePreviewData>();

function normalizeClientUrl(raw: string): string | null {
  const trimmed = (raw || '').trim();
  if (!trimmed || !trimmed.includes('.')) return null;
  const withProto = /^https?:\/\//i.test(trimmed) ? trimmed : `https://${trimmed}`;
  try {
    const parsed = new URL(withProto);
    if (!parsed.hostname || !parsed.hostname.includes('.') || parsed.hostname.endsWith('.')) {
      return null;
    }
    return `${parsed.protocol}//${parsed.hostname}${parsed.pathname && parsed.pathname !== '/' ? parsed.pathname : ''}`;
  } catch {
    return null;
  }
}

const CONNECT_STAGES = [
  'Resolving DNS & TLS Handshake...',
  'Rendering Live Homepage DOM...',
  'Detecting CMS, Branding & Schema...',
  'Syncing AI SEO Telemetry...',
];

const SPEED_SCAN_STAGES = [
  'Establishing TLS & TTFB Edge Probe...',
  'Rendering Desktop (1440px) & Mobile (390px) Viewports...',
  'Measuring LCP, FCP, CLS & Main-Thread TBT...',
  'Auditing Render-Blocking JS, CSS & Image Payloads...',
  'Synthesizing AI Speed Optimization Playbook...',
];

function scoreRingColor(score: number | null | undefined): string {
  if (score === null || score === undefined) return 'text-zinc-300 border-zinc-600 bg-zinc-900/80';
  if (score >= 90) return 'text-emerald-300 border-emerald-400/60 bg-emerald-950/85';
  if (score >= 50) return 'text-amber-300 border-amber-400/60 bg-amber-950/85';
  return 'text-rose-300 border-rose-400/60 bg-rose-950/85';
}

/**
 * Renders the actual live website homepage inside a scaled viewport frame:
 * 1) Live scaled <iframe> when target allows framing (instant interactive real homepage!)
 * 2) Real headless Chromium screenshot (Microlink) when site blocks iframes
 * 3) Rich live-hydrated Website Hero reconstruction from real logo/nav/og_image/H1 as zero-broken-box fallback
 */
function ScaledHomepageFrame({
  preview,
  device,
  scanning,
  interactive = false,
  compact = false,
}: {
  preview: WebsiteLivePreviewData | null;
  device: 'desktop' | 'mobile';
  scanning: boolean;
  interactive?: boolean;
  compact?: boolean;
}) {
  const containerRef = useRef<HTMLDivElement | null>(null);
  const [scale, setScale] = useState<number>(device === 'desktop' ? 0.45 : 0.65);
  const [iframeLoaded, setIframeLoaded] = useState(false);
  const [shotFailed, setShotFailed] = useState(false);

  const logicalW = device === 'desktop' ? 1440 : 390;
  const logicalH = device === 'desktop' ? 900 : 780;

  // Reset iframe load state ONLY when target URL changes (NOT on Desktop <-> Mobile toggle,
  // so switching to Mobile resizes the already-loaded live viewport instantaneously with zero hang!)
  useEffect(() => {
    setIframeLoaded(false);
    setShotFailed(false);
  }, [preview?.final_url, preview?.screenshot_url]);

  // Safety timeout: if an iframe loads silently without firing onLoad, reveal it cleanly after 4s
  useEffect(() => {
    if (!preview?.reachable || !preview?.iframe_allowed || iframeLoaded) return;
    const t = setTimeout(() => setIframeLoaded(true), 4000);
    return () => clearTimeout(t);
  }, [preview?.reachable, preview?.iframe_allowed, preview?.final_url, iframeLoaded]);

  useEffect(() => {
    const el = containerRef.current;
    if (!el) return;
    const updateScale = () => {
      const rect = el.getBoundingClientRect();
      if (rect.width > 0) {
        setScale(rect.width / logicalW);
      }
    };
    updateScale();
    const ro = new ResizeObserver(updateScale);
    ro.observe(el);
    return () => ro.disconnect();
  }, [logicalW]);

  const useLiveIframe = Boolean(preview?.reachable && preview?.iframe_allowed && preview?.final_url);
  const useScreenshot = Boolean(!useLiveIframe && preview?.screenshot_url && !shotFailed);

  return (
    <div
      ref={containerRef}
      className="relative w-full h-full overflow-hidden bg-[#060a14] select-none"
    >
      {/* Layer 1: Live Interactive Scaled Iframe (real live website!) */}
      {useLiveIframe && preview && (
        <iframe
          src={preview.final_url}
          title={`${preview.domain} live homepage preview`}
          onLoad={() => setIframeLoaded(true)}
          sandbox="allow-same-origin allow-scripts"
          referrerPolicy="no-referrer"
          style={{
            width: `${logicalW}px`,
            height: `${logicalH}px`,
            transform: `scale(${scale})`,
            transformOrigin: 'top left',
          }}
          className={`absolute top-0 left-0 border-0 bg-white transition-all duration-300 ${
            iframeLoaded ? 'opacity-100' : 'opacity-0'
          } ${interactive && !scanning ? 'pointer-events-auto' : 'pointer-events-none'}`}
        />
      )}

      {/* Layer 2: Real Rendered Screenshot (when site sends X-Frame-Options / CSP frame-ancestors) */}
      {useScreenshot && preview?.screenshot_url && (
        <img
          src={preview.screenshot_url}
          alt={`${preview.domain} homepage snapshot`}
          onError={() => setShotFailed(true)}
          className="w-full h-full object-cover object-top block"
        />
      )}

      {/* Layer 3: Hydrated Live Homepage Visual Card (shown while iframe loads or if both blocked) */}
      {((!useLiveIframe && !useScreenshot) || (useLiveIframe && !iframeLoaded)) && (
        <div className="absolute inset-0 flex flex-col bg-gradient-to-br from-[#07111f] via-[#0b1628] to-[#060b14] text-zinc-100 overflow-hidden">
          {preview?.og_image && (
            <img
              src={preview.og_image}
              alt=""
              className="absolute inset-0 w-full h-full object-cover opacity-25 blur-[1px] scale-105"
            />
          )}
          <div className="absolute inset-0 bg-gradient-to-t from-[#050912] via-[#07111f]/75 to-[#07111f]/80" />

          {/* Simulated Site Navbar from Real Logo + Real Nav Links */}
          <div className={`relative z-10 flex items-center justify-between border-b border-white/10 ${compact ? 'px-3 py-2' : 'px-4 py-2.5'}`}>
            <div className="flex items-center gap-2 min-w-0">
              {preview?.logo_url ? (
                <div className="bg-white/95 rounded-md px-1.5 py-0.5 shrink-0">
                  <img
                    src={preview.logo_url}
                    alt={preview.domain}
                    className={compact ? 'h-3.5 w-auto max-w-[78px] object-contain' : 'h-4.5 w-auto max-w-[110px] object-contain'}
                  />
                </div>
              ) : preview?.favicon_url ? (
                <img src={preview.favicon_url} alt="" className="w-4 h-4 rounded shrink-0" />
              ) : (
                <Globe className="w-4 h-4 text-emerald-400 shrink-0" />
              )}
              <span className="text-[10px] font-semibold text-zinc-200 truncate">
                {preview?.domain || 'Connecting...'}
              </span>
            </div>
            {!compact && preview?.nav_items && preview.nav_items.length > 0 && (
              <div className="hidden sm:flex items-center gap-2.5 text-[9px] text-zinc-300/80">
                {preview.nav_items.slice(0, 4).map((item) => (
                  <span key={item} className="truncate max-w-[70px]">{item}</span>
                ))}
              </div>
            )}
          </div>

          {/* Real Homepage Hero Headline + Description */}
          <div className={`relative z-10 flex-1 flex flex-col justify-center ${compact ? 'p-3.5' : 'p-5'}`}>
            {preview ? (
              <>
                <div className="inline-flex items-center gap-1.5 w-fit px-2 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-[9px] font-semibold text-emerald-300 mb-2">
                  <span className="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse" />
                  {useLiveIframe ? 'Loading Live Interactive Viewport...' : 'Live Homepage Snapshot'}
                </div>
                <div className={`${compact ? 'text-xs' : 'text-sm sm:text-base'} font-bold text-white leading-snug line-clamp-2`}>
                  {preview.h1 || preview.title || preview.domain}
                </div>
                {!compact && preview.description && (
                  <p className="text-[11px] text-zinc-300/85 mt-1.5 line-clamp-2 leading-relaxed max-w-md">
                    {preview.description}
                  </p>
                )}
              </>
            ) : (
              <div className="flex flex-col items-center justify-center text-center gap-2 py-4">
                <div className="w-8 h-8 rounded-full border-2 border-cyan-400/40 border-t-emerald-400 animate-spin" />
                <span className="text-[11px] font-mono text-cyan-300/90">
                  Fetching live homepage...
                </span>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Futuristic AI Laser Scan Overlay (Active while connecting or speed scanning!) */}
      {scanning && (
        <div className="absolute inset-0 pointer-events-none z-20 overflow-hidden">
          {/* Subtle cyber scan grid */}
          <div
            className="absolute inset-0 opacity-25"
            style={{
              backgroundImage:
                'linear-gradient(to right, rgba(34,211,238,0.18) 1px, transparent 1px), linear-gradient(to bottom, rgba(16,185,129,0.16) 1px, transparent 1px)',
              backgroundSize: '28px 28px',
            }}
          />

          {/* Sweeping Neon Laser Beam */}
          <div
            className={`absolute left-0 right-0 h-20 ${
              device === 'mobile' ? 'ai-scan-beam-delayed' : 'ai-scan-beam'
            }`}
            style={{
              background:
                'linear-gradient(180deg, rgba(16,185,129,0) 0%, rgba(16,185,129,0.22) 55%, rgba(34,211,238,0.75) 95%, rgba(255,255,255,0.95) 100%)',
              boxShadow: '0 4px 24px rgba(34, 211, 238, 0.55)',
            }}
          />

          {/* Holographic HUD Corner Brackets */}
          <div className="absolute top-2.5 left-2.5 w-4 h-4 border-t-2 border-l-2 border-cyan-400/90 ai-hud-pulse" />
          <div className="absolute top-2.5 right-2.5 w-4 h-4 border-t-2 border-r-2 border-emerald-400/90 ai-hud-pulse" />
          <div className="absolute bottom-2.5 left-2.5 w-4 h-4 border-b-2 border-l-2 border-emerald-400/90 ai-hud-pulse" />
          <div className="absolute bottom-2.5 right-2.5 w-4 h-4 border-b-2 border-r-2 border-cyan-400/90 ai-hud-pulse" />

          {/* Live AI Scanning Pill */}
          <div className="absolute top-3 left-1/2 -translate-x-1/2 flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#040914]/90 border border-cyan-400/50 backdrop-blur-md shadow-lg">
            <Radio className="w-3 h-3 text-cyan-300 animate-ping" />
            <span className="text-[10px] font-mono font-bold tracking-wider uppercase text-cyan-200">
              AI SCANNING {device === 'mobile' ? 'MOBILE' : 'DESKTOP'}
            </span>
          </div>
        </div>
      )}
    </div>
  );
}

interface WebsiteLivePreviewCardProps {
  url: string;
  variant?: 'connect' | 'hero' | 'compact' | 'speed_dual';
  scanning?: boolean;
  scanLabel?: string;
  mobileScore?: number | null;
  desktopScore?: number | null;
  mobileLcpMs?: number | null;
  desktopLcpMs?: number | null;
  onPreviewLoaded?: (data: WebsiteLivePreviewData) => void;
  className?: string;
}

export function WebsiteLivePreviewCard({
  url,
  variant = 'hero',
  scanning = false,
  scanLabel,
  mobileScore,
  desktopScore,
  mobileLcpMs,
  desktopLcpMs,
  onPreviewLoaded,
  className = '',
}: WebsiteLivePreviewCardProps) {
  const normalized = normalizeClientUrl(url);
  const [preview, setPreview] = useState<WebsiteLivePreviewData | null>(() =>
    normalized ? previewCache.get(normalized) ?? null : null
  );
  const [isProbing, setIsProbing] = useState(false);
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
  const [stageIdx, setStageIdx] = useState(0);
  const onLoadedRef = useRef(onPreviewLoaded);
  onLoadedRef.current = onPreviewLoaded;

  // Cycle futuristic telemetry stage labels while scanning
  useEffect(() => {
    if (!scanning && !isProbing) return;
    const stages = variant === 'speed_dual' ? SPEED_SCAN_STAGES : CONNECT_STAGES;
    const timer = setInterval(() => {
      setStageIdx((prev) => (prev + 1) % stages.length);
    }, 2200);
    return () => clearInterval(timer);
  }, [scanning, isProbing, variant]);

  // Debounced live website probe
  useEffect(() => {
    if (!normalized) {
      setPreview(null);
      setIsProbing(false);
      return;
    }

    const cached = previewCache.get(normalized);
    if (cached) {
      setPreview(cached);
      onLoadedRef.current?.(cached);
      return;
    }

    let cancelled = false;
    const delay = variant === 'connect' ? 450 : 50;
    const timer = setTimeout(async () => {
      setIsProbing(true);
      try {
        const res = await api.get<WebsiteLivePreviewData>(
          `/websites/preview?url=${encodeURIComponent(normalized)}`
        );
        if (!cancelled && res.success && res.data) {
          previewCache.set(normalized, res.data);
          setPreview(res.data);
          onLoadedRef.current?.(res.data);
        }
      } catch {
        // Keep graceful fallback
      } finally {
        if (!cancelled) setIsProbing(false);
      }
    }, delay);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [normalized, variant]);

  const handleForceRefresh = async () => {
    if (!normalized) return;
    setIsProbing(true);
    try {
      const res = await api.get<WebsiteLivePreviewData>(
        `/websites/preview?url=${encodeURIComponent(normalized)}&refresh=1`
      );
      if (res.success && res.data) {
        previewCache.set(normalized, res.data);
        setPreview(res.data);
        onLoadedRef.current?.(res.data);
      }
    } finally {
      setIsProbing(false);
    }
  };

  if (!normalized) {
    return null;
  }

  const activeScanning = scanning || (variant === 'connect' && isProbing);
  const currentStage =
    scanLabel ||
    (variant === 'speed_dual'
      ? SPEED_SCAN_STAGES[stageIdx % SPEED_SCAN_STAGES.length]
      : CONNECT_STAGES[stageIdx % CONNECT_STAGES.length]);

  /* ==========================================================================
   * VARIANT 1: COMPACT LIVE HOMEPAGE THUMBNAIL (My Websites Registry Cards)
   * ========================================================================== */
  if (variant === 'compact') {
    return (
      <div
        className={`always-dark relative rounded-xl overflow-hidden border border-zinc-800/90 bg-[#050912] shadow-lg ${className}`}
      >
        {/* Mini Browser Chrome Bar */}
        <div className="h-7 px-2.5 bg-[#090f1d] border-b border-white/10 flex items-center justify-between gap-2">
          <div className="flex items-center gap-1.5">
            <span className="w-2 h-2 rounded-full bg-rose-500/80" />
            <span className="w-2 h-2 rounded-full bg-amber-400/80" />
            <span className="w-2 h-2 rounded-full bg-emerald-400/80" />
          </div>
          <div className="flex-1 max-w-[200px] mx-auto px-2 py-0.5 rounded-md bg-white/5 border border-white/10 flex items-center justify-center gap-1 text-[10px] font-mono text-zinc-300 truncate">
            <Lock className="w-2.5 h-2.5 text-emerald-400 shrink-0" />
            <span className="truncate">{preview?.domain || normalized.replace(/^https?:\/\//i, '')}</span>
          </div>
          <div className="flex items-center gap-1 text-[9px] font-mono text-emerald-400">
            {preview?.ttfb_ms ? `${preview.ttfb_ms}ms` : isProbing ? '...' : 'LIVE'}
          </div>
        </div>

        {/* 16:9 Live Scaled Homepage Viewport */}
        <div className="aspect-[16/9] w-full relative">
          <ScaledHomepageFrame preview={preview} device="desktop" scanning={isProbing} compact />
        </div>
      </div>
    );
  }

  /* ==========================================================================
   * VARIANT 2: DUAL-DEVICE SPEED SCANNER (Desktop Monitor + Mobile Phone!)
   * ========================================================================== */
  if (variant === 'speed_dual') {
    const fmtLcp = (ms: number | null | undefined) =>
      ms === null || ms === undefined ? null : ms >= 1000 ? `${(ms / 1000).toFixed(2)}s` : `${Math.round(ms)}ms`;

    return (
      <div
        className={`always-dark relative overflow-hidden rounded-2xl border ${
          activeScanning
            ? 'border-cyan-500/50 shadow-[0_0_40px_rgba(6,182,212,0.16)]'
            : 'border-zinc-800/90 shadow-xl'
        } bg-gradient-to-br from-[#060c18] via-[#081224] to-[#050912] p-4 sm:p-5 transition-all duration-500 ${className}`}
      >
        {/* Ambient AI Glow */}
        <div className="pointer-events-none absolute -top-24 -right-24 w-72 h-72 rounded-full bg-emerald-500/10 blur-3xl" />
        <div className="pointer-events-none absolute -bottom-24 -left-24 w-72 h-72 rounded-full bg-cyan-500/10 blur-3xl" />

        {/* Scanner Top Status Header */}
        <div className="relative z-10 flex flex-wrap items-center justify-between gap-3 mb-4 pb-3 border-b border-white/10">
          <div className="flex items-center gap-2.5 min-w-0">
            <div
              className={`w-8 h-8 rounded-xl flex items-center justify-center border ${
                activeScanning
                  ? 'bg-cyan-500/15 border-cyan-400/50 text-cyan-300'
                  : 'bg-emerald-500/15 border-emerald-400/40 text-emerald-300'
              }`}
            >
              {activeScanning ? <Cpu className="w-4 h-4 animate-spin" /> : <Zap className="w-4 h-4" />}
            </div>
            <div className="min-w-0">
              <div className="text-xs font-bold text-white flex items-center gap-2">
                <span>AI Dual-Viewport Live Speed Scanner</span>
                <span
                  className={`text-[9px] font-mono font-bold uppercase tracking-wider px-2 py-0.5 rounded-full border ${
                    activeScanning
                      ? 'bg-cyan-500/20 text-cyan-200 border-cyan-400/50 animate-pulse'
                      : 'bg-emerald-500/15 text-emerald-300 border-emerald-400/40'
                  }`}
                >
                  {activeScanning ? 'LIVE SCANNING' : 'VIEWPORT READY'}
                </span>
              </div>
              <div className="text-[11px] font-mono text-zinc-400 truncate mt-0.5">
                {activeScanning ? currentStage : `${preview?.final_url || normalized}`}
              </div>
            </div>
          </div>

          {/* Live Edge Telemetry Pills */}
          <div className="flex flex-wrap items-center gap-2 text-[10px] font-mono">
            {preview?.ssl && (
              <span className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-300">
                <ShieldCheck className="w-3 h-3" /> HTTPS
              </span>
            )}
            {preview?.ttfb_ms !== null && preview?.ttfb_ms !== undefined && (
              <span className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white/5 border border-white/10 text-zinc-200">
                <Zap className="w-3 h-3 text-cyan-400" /> TTFB {preview.ttfb_ms}ms
              </span>
            )}
            {preview?.html_kb !== null && preview?.html_kb !== undefined && (
              <span className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white/5 border border-white/10 text-zinc-300">
                <Code2 className="w-3 h-3 text-violet-400" /> {preview.html_kb} KB
              </span>
            )}
            {preview?.metrics && (
              <span className="hidden sm:inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white/5 border border-white/10 text-zinc-300">
                <ImageIcon className="w-3 h-3 text-amber-400" /> {preview.metrics.images_count} imgs • {preview.metrics.scripts_count} js
              </span>
            )}
          </div>
        </div>

        {/* Dual-Device Stage: Desktop Monitor (Left 8 cols) + Mobile Phone Frame (Right 4 cols) */}
        <div className="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
          {/* Desktop 1440px Live Browser Viewport */}
          <div className="lg:col-span-8 flex flex-col rounded-xl overflow-hidden border border-white/15 bg-[#050912] shadow-2xl">
            <div className="h-9 px-3 bg-[#0c1426] border-b border-white/10 flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <div className="flex items-center gap-1.5">
                  <span className="w-2.5 h-2.5 rounded-full bg-rose-500/80" />
                  <span className="w-2.5 h-2.5 rounded-full bg-amber-400/80" />
                  <span className="w-2.5 h-2.5 rounded-full bg-emerald-400/80" />
                </div>
                <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-zinc-300 ml-1">
                  <Monitor className="w-3 h-3 text-cyan-400" /> Desktop 1440×900
                </span>
              </div>

              <div className="hidden sm:flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-white/5 border border-white/10 text-[10px] font-mono text-zinc-300 max-w-[260px] truncate">
                <Lock className="w-2.5 h-2.5 text-emerald-400 shrink-0" />
                <span className="truncate">{preview?.domain || normalized.replace(/^https?:\/\//i, '')}</span>
              </div>

              {desktopScore !== null && desktopScore !== undefined ? (
                <span
                  className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold border ${scoreRingColor(
                    desktopScore
                  )}`}
                >
                  Score: {desktopScore}/100
                  {fmtLcp(desktopLcpMs) && <span className="opacity-80">• LCP {fmtLcp(desktopLcpMs)}</span>}
                </span>
              ) : (
                <a
                  href={preview?.final_url || normalized}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="text-[10px] text-zinc-400 hover:text-cyan-300 inline-flex items-center gap-1"
                >
                  Live <ExternalLink className="w-2.5 h-2.5" />
                </a>
              )}
            </div>

            <div className="aspect-[16/10] w-full relative">
              <ScaledHomepageFrame preview={preview} device="desktop" scanning={activeScanning} />
            </div>
          </div>

          {/* Mobile 390px Live Phone Frame */}
          <div className="lg:col-span-4 flex flex-col items-center justify-center">
            <div className="w-full max-w-[240px] rounded-[26px] p-2 bg-gradient-to-b from-zinc-700/80 via-zinc-900 to-zinc-800 border border-white/15 shadow-2xl">
              {/* Phone Notch Header */}
              <div className="rounded-[20px] overflow-hidden bg-[#050912] border border-white/10">
                <div className="h-7 px-3 bg-[#0c1426] border-b border-white/10 flex items-center justify-between">
                  <span className="inline-flex items-center gap-1 text-[9px] font-semibold text-zinc-300">
                    <Smartphone className="w-2.5 h-2.5 text-emerald-400" /> Mobile
                  </span>
                  <div className="w-12 h-2.5 rounded-full bg-black/80" />
                  {mobileScore !== null && mobileScore !== undefined ? (
                    <span
                      className={`px-1.5 py-0.5 rounded text-[9px] font-mono font-bold border ${scoreRingColor(
                        mobileScore
                      )}`}
                    >
                      {mobileScore}
                    </span>
                  ) : (
                    <span className="text-[9px] font-mono text-zinc-400">390px</span>
                  )}
                </div>

                <div className="aspect-[9/14] w-full relative">
                  <ScaledHomepageFrame preview={preview} device="mobile" scanning={activeScanning} />
                </div>

                {fmtLcp(mobileLcpMs) && (
                  <div className="px-2.5 py-1.5 bg-[#0a1120] border-t border-white/10 flex items-center justify-between text-[9px] font-mono text-zinc-300">
                    <span>Mobile LCP</span>
                    <span className="text-emerald-300 font-bold">{fmtLcp(mobileLcpMs)}</span>
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>

        {/* Live Progress Strip during active scan */}
        {activeScanning && (
          <div className="relative z-10 mt-4 pt-3 border-t border-white/10 flex items-center justify-between gap-3 text-[11px]">
            <div className="flex items-center gap-2 text-cyan-200 font-mono">
              <Sparkles className="w-3.5 h-3.5 text-emerald-400 animate-pulse" />
              <span>{currentStage}</span>
            </div>
            <div className="w-32 sm:w-48 h-1.5 rounded-full bg-white/10 overflow-hidden">
              <div className="h-full w-2/3 rounded-full bg-gradient-to-r from-emerald-400 via-cyan-400 to-indigo-400 animate-pulse" />
            </div>
          </div>
        )}
      </div>
    );
  }

  /* ==========================================================================
   * VARIANT 3: CONNECT / HERO LIVE BROWSER VIEWPORT (Onboarding + Overview)
   * ========================================================================== */
  const isConnect = variant === 'connect';

  return (
    <div
      className={`always-dark relative overflow-hidden rounded-2xl border ${
        activeScanning
          ? 'border-cyan-500/50 shadow-[0_0_32px_rgba(16,185,129,0.16)]'
          : 'border-zinc-800/90 shadow-xl'
      } bg-[#060b16] transition-all duration-300 ${className}`}
    >
      {/* Sleek AI Browser Bezel */}
      <div className="px-3.5 py-2.5 bg-[#0a1222] border-b border-white/10 flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2 min-w-0">
          <div className="flex items-center gap-1.5 shrink-0">
            <span className="w-2.5 h-2.5 rounded-full bg-rose-500/80" />
            <span className="w-2.5 h-2.5 rounded-full bg-amber-400/80" />
            <span className="w-2.5 h-2.5 rounded-full bg-emerald-400/80" />
          </div>

          <div className="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/5 border border-white/10 text-[11px] font-mono text-zinc-200 max-w-[240px] sm:max-w-[320px] truncate">
            <Lock className={`w-3 h-3 shrink-0 ${preview?.ssl === false ? 'text-amber-400' : 'text-emerald-400'}`} />
            <span className="truncate">{preview?.final_url || normalized}</span>
          </div>
        </div>

        <div className="flex items-center gap-1.5">
          {/* Desktop / Mobile Viewport Toggle */}
          {!isConnect && (
            <div className="inline-flex items-center p-0.5 rounded-lg bg-white/5 border border-white/10">
              <button
                type="button"
                onClick={() => setDevice('desktop')}
                className={`p-1 rounded-md transition ${
                  device === 'desktop' ? 'bg-emerald-500/20 text-emerald-300' : 'text-zinc-400 hover:text-zinc-200'
                }`}
                title="Desktop Viewport"
              >
                <Monitor className="w-3.5 h-3.5" />
              </button>
              <button
                type="button"
                onClick={() => setDevice('mobile')}
                className={`p-1 rounded-md transition ${
                  device === 'mobile' ? 'bg-emerald-500/20 text-emerald-300' : 'text-zinc-400 hover:text-zinc-200'
                }`}
                title="Mobile Viewport"
              >
                <Smartphone className="w-3.5 h-3.5" />
              </button>
            </div>
          )}

          <button
            type="button"
            onClick={handleForceRefresh}
            disabled={isProbing}
            className="p-1.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-zinc-300 transition"
            title="Refresh live homepage preview"
          >
            <RefreshCw className={`w-3 h-3 ${isProbing ? 'animate-spin text-cyan-300' : ''}`} />
          </button>

          <a
            href={preview?.final_url || normalized}
            target="_blank"
            rel="noopener noreferrer"
            className="p-1.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-zinc-300 hover:text-emerald-300 transition"
            title="Open live website"
          >
            <ExternalLink className="w-3 h-3" />
          </a>
        </div>
      </div>

      {/* Live Website Homepage Viewport */}
      <div className={`relative w-full flex justify-center bg-[#040812] ${device === 'mobile' ? 'py-3' : ''}`}>
        <div
          className={
            device === 'mobile'
              ? 'w-[220px] aspect-[9/14] rounded-2xl overflow-hidden border border-white/15 shadow-2xl'
              : isConnect
                ? 'w-full aspect-[16/9]'
                : 'w-full aspect-[16/10]'
          }
        >
          <ScaledHomepageFrame
            preview={preview}
            device={device}
            scanning={activeScanning}
            interactive={!isConnect}
          />
        </div>
      </div>

      {/* Live Telemetry Footer Bar */}
      <div className="px-3.5 py-2.5 bg-[#09101f] border-t border-white/10 flex flex-wrap items-center justify-between gap-2 text-[10px] font-mono">
        <div className="flex items-center gap-2 min-w-0">
          {activeScanning ? (
            <span className="inline-flex items-center gap-1.5 text-cyan-300">
              <Sparkles className="w-3 h-3 animate-pulse" />
              <span className="truncate">{currentStage}</span>
            </span>
          ) : preview?.reachable ? (
            <span className="inline-flex items-center gap-1.5 text-emerald-400">
              <CheckCircle2 className="w-3.5 h-3.5 shrink-0" />
              <span className="truncate">
                HTTP {preview.http_status} • Live Homepage Active
              </span>
            </span>
          ) : (
            <span className="text-amber-300 truncate">
              {preview?.error || 'Live preview ready'}
            </span>
          )}
        </div>

        <div className="flex flex-wrap items-center gap-2 text-zinc-300">
          {preview?.ttfb_ms !== null && preview?.ttfb_ms !== undefined && (
            <span className="px-2 py-0.5 rounded bg-white/5 border border-white/10 text-cyan-300">
              {preview.ttfb_ms}ms
            </span>
          )}
          {preview?.platform_detected && (
            <span className="px-2 py-0.5 rounded bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 font-semibold">
              {preview.platform_detected}
            </span>
          )}
          {preview?.server && (
            <span className="hidden sm:inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white/5 border border-white/10 text-zinc-400">
              <Server className="w-2.5 h-2.5" /> {preview.server}
            </span>
          )}
        </div>
      </div>
    </div>
  );
}
