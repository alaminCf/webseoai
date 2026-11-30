'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Rocket,
  CheckCircle2,
  Cloud,
  Globe,
  Code2,
  RotateCcw,
  RefreshCw,
  Copy,
  ShieldCheck,
  AlertTriangle,
  Unlink,
  Sparkles,
  Zap,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { SpeedTestRun } from './types';

interface ChannelInfo {
  connected: boolean;
  enabled?: boolean;
  label: string;
  capabilities: string[];
  zone_id_hint?: string | null;
  zone_name?: string | null;
  script_url?: string;
  embed_tag?: string;
}

interface ExecutionRecord {
  id: number;
  channel: string;
  status: 'applied' | 'partial' | 'failed' | 'rolled_back';
  changes_summary: string[];
  can_rollback: boolean;
  error_message: string | null;
  rolled_back_at: string | null;
  created_at: string;
}

interface AutoOptimizeStatus {
  channels: {
    wordpress_rest: ChannelInfo;
    shopify_theme: ChannelInfo;
    cloudflare_cdn: ChannelInfo;
    custom_webhook: ChannelInfo;
    hosted_speed_script: ChannelInfo;
  };
  suggested_defaults: {
    lcp_preload_url: string;
    preconnect_origins: string[];
  };
  executions: ExecutionRecord[];
}

export function LiveAutoOptimizeTab({
  website,
  activeRun,
  onAfterOptimize,
  onRetestSpeed,
}: {
  website: Website;
  activeRun: SpeedTestRun | null;
  onAfterOptimize: () => void;
  onRetestSpeed: () => void;
}) {
  const toast = useToast();
  const [status, setStatus] = useState<AutoOptimizeStatus | null>(null);
  const [loading, setLoading] = useState(true);
  const [executing, setExecuting] = useState(false);
  const [rollingBackId, setRollingBackId] = useState<number | null>(null);

  // Selected remote execution channels
  const [selectedChannels, setSelectedChannels] = useState<string[]>([]);

  // Optimization toggles
  const [preloadLcp, setPreloadLcp] = useState(true);
  const [lcpUrl, setLcpUrl] = useState('');
  const [preconnectText, setPreconnectText] = useState('');
  const [lazyImages, setLazyImages] = useState(true);
  const [lazyIframes, setLazyIframes] = useState(true);
  const [asyncDecode, setAsyncDecode] = useState(true);
  const [cfBrotli, setCfBrotli] = useState(true);
  const [cfEarlyHints, setCfEarlyHints] = useState(true);
  const [cfHttp3, setCfHttp3] = useState(true);
  const [cf0rtt, setCf0rtt] = useState(true);
  const [cfPurgeCache, setCfPurgeCache] = useState(true);

  // Inline Cloudflare connect form
  const [showCfForm, setShowCfForm] = useState(false);
  const [cfToken, setCfToken] = useState('');
  const [cfZoneId, setCfZoneId] = useState('');
  const [savingCf, setSavingCf] = useState(false);

  const loadStatus = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<AutoOptimizeStatus>(`/websites/${website.id}/speed/auto-optimize/status`);
      if (res.success && res.data) {
        setStatus(res.data);
        const ch = res.data.channels;
        const autoSelected: string[] = [];
        if (ch.wordpress_rest.connected) autoSelected.push('wordpress_rest');
        if (ch.shopify_theme.connected) autoSelected.push('shopify_theme');
        if (ch.cloudflare_cdn.connected) autoSelected.push('cloudflare_cdn');
        if (ch.custom_webhook.connected) autoSelected.push('custom_webhook');
        autoSelected.push('hosted_speed_script');
        setSelectedChannels(autoSelected);

        if (!lcpUrl && res.data.suggested_defaults.lcp_preload_url) {
          setLcpUrl(res.data.suggested_defaults.lcp_preload_url);
        }
        if (!preconnectText && res.data.suggested_defaults.preconnect_origins?.length) {
          setPreconnectText(res.data.suggested_defaults.preconnect_origins.join(', '));
        }
      }
    } finally {
      setLoading(false);
    }
  }, [website.id, lcpUrl, preconnectText]);

  useEffect(() => {
    loadStatus();
  }, [loadStatus]);

  const toggleChannel = (key: string) => {
    setSelectedChannels((prev) =>
      prev.includes(key) ? prev.filter((c) => c !== key) : [...prev, key]
    );
  };

  const handleConnectCloudflare = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!cfToken.trim() || !cfZoneId.trim()) {
      toast.error('Enter both Cloudflare API Token and Zone ID.');
      return;
    }
    setSavingCf(true);
    try {
      const res = await api.post(`/websites/${website.id}/speed/auto-optimize/cloudflare`, {
        api_token: cfToken.trim(),
        zone_id: cfZoneId.trim(),
      });
      if (res.success) {
        toast.success('Cloudflare Edge CDN verified & connected! You can now apply 1-click Brotli, HTTP/3, Early Hints & Cache optimizations.');
        setCfToken('');
        setCfZoneId('');
        setShowCfForm(false);
        await loadStatus();
      } else {
        toast.error(res.error?.message || 'Cloudflare verification failed.');
      }
    } finally {
      setSavingCf(false);
    }
  };

  const handleDisconnectCloudflare = async () => {
    const res = await api.delete(`/websites/${website.id}/speed/auto-optimize/cloudflare`);
    if (res.success) {
      toast.info('Cloudflare CDN disconnected.');
      loadStatus();
    }
  };

  const handleExecuteLive = async () => {
    if (selectedChannels.length === 0) {
      toast.error('Select at least one connected optimization channel.');
      return;
    }
    setExecuting(true);
    try {
      const origins = preconnectText
        .split(/[\n,]+/)
        .map((s) => s.trim())
        .filter(Boolean);

      const res = await api.post<{ any_applied: boolean; executions: ExecutionRecord[] }>(
        `/websites/${website.id}/speed/auto-optimize/execute`,
        {
          speed_test_run_id: activeRun?.id,
          channels: selectedChannels,
          preload_lcp: preloadLcp,
          lcp_preload_url: lcpUrl.trim() || undefined,
          preconnect_origins: origins,
          lazy_load_images: lazyImages,
          lazy_load_iframes: lazyIframes,
          async_decode_images: asyncDecode,
          cf_brotli: cfBrotli,
          cf_early_hints: cfEarlyHints,
          cf_http3: cfHttp3,
          cf_0rtt: cf0rtt,
          cf_browser_cache_ttl: 31536000,
          cf_purge_cache: cfPurgeCache,
        }
      );

      if (res.success && res.data) {
        if (res.data.any_applied) {
          toast.success('Live Speed Optimizations applied directly to your connected channel(s) with full Rollback Snapshot saved!');
        } else {
          toast.error('Execution completed with errors. Check the execution log below.');
        }
        await loadStatus();
        onAfterOptimize();
      } else {
        toast.error(res.error?.message || 'Live optimization failed.');
      }
    } finally {
      setExecuting(false);
    }
  };

  const handleRollback = async (execId: number) => {
    setRollingBackId(execId);
    try {
      const res = await api.post(`/websites/${website.id}/speed/auto-optimize/executions/${execId}/rollback`);
      if (res.success) {
        toast.info('Rolled back cleanly to the exact pre-optimization snapshot!');
        await loadStatus();
      } else {
        toast.error(res.error?.message || 'Rollback failed.');
      }
    } finally {
      setRollingBackId(null);
    }
  };

  if (loading || !status) {
    return <div className="p-8 text-center text-xs text-zinc-500">Loading connected live optimization channels...</div>;
  }

  const ch = status.channels;
  const channelList: Array<{ key: keyof AutoOptimizeStatus['channels']; icon: React.ReactNode }> = [
    { key: 'wordpress_rest', icon: <Globe className="w-4 h-4 text-sky-400" /> },
    { key: 'shopify_theme', icon: <Zap className="w-4 h-4 text-emerald-400" /> },
    { key: 'cloudflare_cdn', icon: <Cloud className="w-4 h-4 text-amber-400" /> },
    { key: 'custom_webhook', icon: <Code2 className="w-4 h-4 text-violet-400" /> },
    { key: 'hosted_speed_script', icon: <Rocket className="w-4 h-4 text-emerald-400" /> },
  ];

  return (
    <div className="space-y-6 text-xs">
      {/* Banner */}
      <div className="bg-emerald-950/20 border border-emerald-500/30 rounded-2xl p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div className="space-y-1">
          <div className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <Rocket className="w-4 h-4 text-emerald-400" />
            Direct In-Platform Live Speed Auto-Optimizer
            <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
              SNAPSHOT + 1-CLICK ROLLBACK
            </span>
          </div>
          <p className="text-zinc-300">
            Apply live speed optimizations directly from Web SEO AI to your connected <strong>WordPress Admin</strong>, <strong>Shopify Theme</strong>, <strong>Cloudflare Edge CDN</strong>, <strong>Webhook</strong>, or <strong>Hosted Speed Script</strong> — with automatic Before Snapshots &amp; instant rollback.
          </p>
        </div>
        <button
          type="button"
          onClick={onRetestSpeed}
          className="shrink-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-zinc-100 font-semibold"
        >
          <RefreshCw className="w-3.5 h-3.5" /> Re-Test Speed (Verify Gain)
        </button>
      </div>

      {/* Connected Remote Channels Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {channelList.map(({ key, icon }) => {
          const info = ch[key];
          const isChecked = selectedChannels.includes(key);
          return (
            <div
              key={key}
              className={`p-4 rounded-2xl border space-y-2.5 transition ${
                info.connected
                  ? isChecked
                    ? 'bg-emerald-950/15 border-emerald-500/40'
                    : 'bg-zinc-900/70 border-zinc-800'
                  : 'bg-zinc-950/60 border-zinc-800/70 opacity-85'
              }`}
            >
              <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2 font-bold text-zinc-100">
                  {icon}
                  <span>{info.label}</span>
                </div>
                {info.connected ? (
                  <label className="inline-flex items-center gap-1.5 cursor-pointer text-[11px] font-semibold text-emerald-400">
                    <input
                      type="checkbox"
                      checked={isChecked}
                      onChange={() => toggleChannel(key)}
                      className="accent-emerald-500"
                    />
                    <span>Active</span>
                  </label>
                ) : (
                  <span className="text-[10px] px-2 py-0.5 rounded bg-zinc-800 text-zinc-400">Not Connected</span>
                )}
              </div>

              <ul className="space-y-1 text-[11px] text-zinc-400">
                {info.capabilities.slice(0, 3).map((cap, idx) => (
                  <li key={idx} className="flex items-center gap-1.5">
                    <CheckCircle2 className="w-3 h-3 text-emerald-500 shrink-0" />
                    <span>{cap}</span>
                  </li>
                ))}
              </ul>

              {key === 'cloudflare_cdn' && (
                <div className="pt-1">
                  {info.connected ? (
                    <div className="flex items-center justify-between text-[11px]">
                      <span className="text-emerald-400 font-mono">Zone: {info.zone_name || info.zone_id_hint}</span>
                      <button
                        type="button"
                        onClick={handleDisconnectCloudflare}
                        className="inline-flex items-center gap-1 text-rose-400 hover:underline"
                      >
                        <Unlink className="w-3 h-3" /> Disconnect
                      </button>
                    </div>
                  ) : (
                    <button
                      type="button"
                      onClick={() => setShowCfForm(!showCfForm)}
                      className="text-[11px] font-semibold text-amber-400 hover:underline"
                    >
                      {showCfForm ? 'Hide Cloudflare Form' : '+ Connect Cloudflare CDN (Works on Custom Sites!)'}
                    </button>
                  )}
                </div>
              )}

              {key === 'hosted_speed_script' && info.embed_tag && (
                <div className="pt-1 space-y-1">
                  <div className="flex items-center justify-between">
                    <span className="text-[10px] uppercase font-bold text-zinc-400">1-Line Embed Tag (Any Website)</span>
                    <button
                      type="button"
                      onClick={() => {
                        navigator.clipboard.writeText(info.embed_tag!);
                        toast.success('Live Speed Boost <script> tag copied! Paste once in <head> — then control everything from here.');
                      }}
                      className="inline-flex items-center gap-1 text-[10px] text-emerald-400 hover:underline"
                    >
                      <Copy className="w-3 h-3" /> Copy Tag
                    </button>
                  </div>
                  <div className="p-2 rounded-lg bg-black border border-zinc-800 font-mono text-[10px] text-emerald-300 truncate">
                    {info.embed_tag}
                  </div>
                </div>
              )}
            </div>
          );
        })}
      </div>

      {/* Inline Cloudflare Connect Form */}
      {showCfForm && !ch.cloudflare_cdn.connected && (
        <form onSubmit={handleConnectCloudflare} className="bg-zinc-900/80 border border-amber-500/30 rounded-2xl p-5 space-y-3">
          <div className="text-sm font-bold text-amber-300 flex items-center gap-2">
            <Cloud className="w-4 h-4" /> Connect Cloudflare Edge CDN (1-Click Live Speed Boost for Any Site)
          </div>
          <p className="text-zinc-400 text-[11px]">
            Create a scoped Cloudflare API Token with <strong>Zone.Zone Settings: Edit</strong> and <strong>Zone.Cache Purge: Purge</strong>, then paste your Token &amp; Zone ID below.
          </p>
          <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
            <div className="md:col-span-5">
              <label className="block text-[11px] text-zinc-400 mb-1">Cloudflare API Token</label>
              <input
                type="password"
                required
                value={cfToken}
                onChange={(e) => setCfToken(e.target.value)}
                placeholder="Cloudflare Scoped API Token"
                className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100 font-mono"
              />
            </div>
            <div className="md:col-span-4">
              <label className="block text-[11px] text-zinc-400 mb-1">Zone ID</label>
              <input
                type="text"
                required
                value={cfZoneId}
                onChange={(e) => setCfZoneId(e.target.value)}
                placeholder="32-char Cloudflare Zone ID"
                className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100 font-mono"
              />
            </div>
            <div className="md:col-span-3 flex items-end">
              <button
                type="submit"
                disabled={savingCf}
                className="w-full py-2 px-4 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold disabled:opacity-50"
              >
                {savingCf ? 'Verifying...' : 'Verify & Connect'}
              </button>
            </div>
          </div>
        </form>
      )}

      {/* Interactive Optimization Controls + Execute Button */}
      <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div className="text-sm font-bold text-zinc-100 flex items-center gap-2">
          <ShieldCheck className="w-4 h-4 text-emerald-400" />
          Choose Live Speed Optimizations to Apply Now
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="space-y-2.5">
            <div className="text-[10px] font-bold uppercase text-zinc-400">Media, LCP &amp; Rendering Optimizations</div>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={preloadLcp} onChange={(e) => setPreloadLcp(e.target.checked)} className="accent-emerald-500" />
              <span>Preload Hero LCP Image (`fetchpriority=&quot;high&quot;`)</span>
            </label>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={lazyImages} onChange={(e) => setLazyImages(e.target.checked)} className="accent-emerald-500" />
              <span>Lazy-Load All Below-the-Fold Images (`loading=&quot;lazy&quot;`)</span>
            </label>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={lazyIframes} onChange={(e) => setLazyIframes(e.target.checked)} className="accent-emerald-500" />
              <span>Lazy-Load Embedded YouTube &amp; Google Maps Iframes</span>
            </label>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={asyncDecode} onChange={(e) => setAsyncDecode(e.target.checked)} className="accent-emerald-500" />
              <span>Enforce Non-Blocking Image Decoding (`decoding=&quot;async&quot;`)</span>
            </label>
          </div>

          <div className="space-y-2.5">
            <div className="text-[10px] font-bold uppercase text-zinc-400">Cloudflare Edge CDN Optimizations</div>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={cfBrotli} onChange={(e) => setCfBrotli(e.target.checked)} className="accent-emerald-500" />
              <span>Enable Brotli Compression</span>
            </label>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={cfEarlyHints} onChange={(e) => setCfEarlyHints(e.target.checked)} className="accent-emerald-500" />
              <span>Enable HTTP 103 Early Hints Preloading</span>
            </label>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={cfHttp3} onChange={(e) => setCfHttp3(e.target.checked)} className="accent-emerald-500" />
              <span>Enable HTTP/3 (QUIC) &amp; 0-RTT Connection Resumption</span>
            </label>
            <label className="flex items-center gap-2 text-zinc-200 cursor-pointer">
              <input type="checkbox" checked={cfPurgeCache} onChange={(e) => setCfPurgeCache(e.target.checked)} className="accent-emerald-500" />
              <span>Set 1-Year Browser Cache TTL &amp; Purge Edge Cache Immediately</span>
            </label>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Hero LCP Image URL to Preload (Auto-detected if found)</label>
            <input
              value={lcpUrl}
              onChange={(e) => setLcpUrl(e.target.value)}
              placeholder={`https://${website.domain}/images/hero.webp`}
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100 font-mono text-[11px]"
            />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Preconnect Third-Party Origins (comma-separated)</label>
            <input
              value={preconnectText}
              onChange={(e) => setPreconnectText(e.target.value)}
              placeholder="https://fonts.googleapis.com, https://www.googletagmanager.com"
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100 font-mono text-[11px]"
            />
          </div>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-zinc-800">
          <div className="text-[11px] text-zinc-400">
            Active targets: <strong className="text-emerald-400">{selectedChannels.length} channel(s)</strong> selected. Full pre-change snapshot saved automatically.
          </div>
          <button
            type="button"
            disabled={executing}
            onClick={handleExecuteLive}
            className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold shadow-lg shadow-emerald-950/40"
          >
            {executing ? <RefreshCw className="w-4 h-4 animate-spin" /> : <Sparkles className="w-4 h-4" />}
            {executing ? 'Applying Live Optimizations...' : 'Apply Live Speed Optimizations Now'}
          </button>
        </div>
      </div>

      {/* Live Execution Log & 1-Click Rollback */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden">
        <div className="px-5 py-3 border-b border-zinc-800 font-bold uppercase text-zinc-300">
          Live Optimization Execution History &amp; Rollback ({status.executions.length})
        </div>
        {status.executions.length === 0 ? (
          <div className="p-8 text-center text-zinc-500">
            No live speed optimizations executed yet. Click &ldquo;Apply Live Speed Optimizations Now&rdquo; above!
          </div>
        ) : (
          <div className="divide-y divide-zinc-800/70">
            {status.executions.map((ex) => (
              <div key={ex.id} className="p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div className="space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-mono font-bold text-zinc-100 uppercase">{ex.channel.replace(/_/g, ' ')}</span>
                    <span
                      className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${
                        ex.status === 'applied'
                          ? 'bg-emerald-500/15 text-emerald-400'
                          : ex.status === 'rolled_back'
                            ? 'bg-zinc-800 text-zinc-400'
                            : ex.status === 'partial'
                              ? 'bg-amber-500/15 text-amber-400'
                              : 'bg-rose-500/15 text-rose-400'
                      }`}
                    >
                      {ex.status.replace(/_/g, ' ')}
                    </span>
                    <span className="text-[11px] text-zinc-500">{new Date(ex.created_at).toLocaleString()}</span>
                  </div>
                  {ex.changes_summary.map((line, idx) => (
                    <div key={idx} className="text-zinc-300 text-[11px]">• {line}</div>
                  ))}
                  {ex.error_message && (
                    <div className="text-rose-400 text-[11px] flex items-center gap-1">
                      <AlertTriangle className="w-3.5 h-3.5 shrink-0" /> {ex.error_message}
                    </div>
                  )}
                </div>

                {ex.can_rollback && (
                  <button
                    type="button"
                    disabled={rollingBackId === ex.id}
                    onClick={() => handleRollback(ex.id)}
                    className="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-zinc-800 hover:bg-rose-600/80 text-zinc-200 font-semibold transition"
                  >
                    <RotateCcw className="w-3.5 h-3.5" />
                    {rollingBackId === ex.id ? 'Rolling back...' : '1-Click Rollback'}
                  </button>
                )}
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
