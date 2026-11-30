'use client';

import React, { useState } from 'react';
import {
  Zap,
  Copy,
  Download,
  Image as ImageIcon,
  Upload,
  CheckCircle2,
  History,
  FileCode2,
  Globe,
} from 'lucide-react';
import { useToast } from '@/context/ToastContext';
import { SpeedTestRun } from './types';

/* ============================================================================
 * TAB 3: PLATFORM-AWARE 1-CLICK SPEED OPTIMIZATION KIT
 * ============================================================================ */
export function OptimizationKitTab({ run }: { run: SpeedTestRun | null }) {
  const toast = useToast();
  const [selectedKit, setSelectedKit] = useState<string>('wordpress');

  if (!run || !run.optimization_kit) {
    return (
      <div className="p-10 text-center bg-zinc-900/50 border border-zinc-800 rounded-2xl text-xs text-zinc-400">
        Run a Speed Test first to auto-generate a tailored 1-Click Speed Optimization Kit for your website.
      </div>
    );
  }

  const kit = run.optimization_kit;

  const kits = [
    {
      id: 'wordpress',
      label: 'WordPress 1-File Plugin',
      filename: 'webseoai-speed-boost.php',
      instructions: 'Upload this single file to wp-content/mu-plugins/webseoai-speed-boost.php (automatically activates — defers non-critical JS, preloads your detected LCP image, preconnects external origins & removes WP emoji bloat).',
      code: kit.wordpress_mu_plugin,
    },
    {
      id: 'head',
      label: 'HTML <head> Preloads',
      filename: 'speed-head-preloads.html',
      instructions: 'Paste right after <head> in your website layout to preload your exact LCP image & preconnect detected third-party origins.',
      code: kit.head_preload_snippet,
    },
    {
      id: 'htaccess',
      label: 'Apache .htaccess',
      filename: '.htaccess',
      instructions: 'Append to your Apache web root .htaccess to enable Gzip compression and 1-year immutable browser caching.',
      code: kit.apache_htaccess,
    },
    {
      id: 'nginx',
      label: 'Nginx Config',
      filename: 'nginx-speed.conf',
      instructions: 'Include inside your Nginx server { ... } block and run `nginx -t && systemctl reload nginx`.',
      code: kit.nginx_config,
    },
    {
      id: 'nextjs',
      label: 'Next.js Config',
      filename: 'next.config.ts',
      instructions: 'Merge into next.config.ts to enforce AVIF/WebP image optimization, compression, and immutable asset cache headers.',
      code: kit.nextjs_config,
    },
    {
      id: 'shopify',
      label: 'Shopify Liquid',
      filename: 'speed-preload.liquid',
      instructions: 'Save as snippets/speed-preload.liquid and add `{% render "speed-preload" %}` inside theme.liquid <head>.',
      code: kit.shopify_liquid,
    },
  ];

  const activeKit = kits.find((k) => k.id === selectedKit) || kits[0];

  const handleCopy = async (text: string) => {
    try {
      await navigator.clipboard.writeText(text);
      toast.success(`${activeKit.label} copied to clipboard!`);
    } catch {
      toast.error('Copy failed.');
    }
  };

  const handleDownload = (content: string, filename: string) => {
    const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
    toast.success(`Downloaded ${filename}!`);
  };

  return (
    <div className="space-y-6 text-xs">
      <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
              <Zap className="w-4 h-4 text-emerald-400" />
              Tailored 1-Click Speed Optimization Kit for {run.domain}
            </h3>
            <p className="text-zinc-400 mt-0.5">
              Auto-configured using your live audit&apos;s exact LCP image, render-blocking scripts, and third-party origins. Detected stack:{' '}
              <strong className="text-emerald-400 uppercase">{kit.detected_platform}</strong>.
            </p>
          </div>
        </div>

        <div className="flex flex-wrap gap-1.5">
          {kits.map((k) => (
            <button
              key={k.id}
              onClick={() => setSelectedKit(k.id)}
              className={`px-3 py-1.5 rounded-xl font-semibold border transition ${
                selectedKit === k.id
                  ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                  : 'bg-zinc-950 text-zinc-400 border-zinc-800 hover:text-zinc-200'
              }`}
            >
              {k.label}
            </button>
          ))}
        </div>

        <div className="p-3 rounded-xl bg-emerald-950/20 border border-emerald-500/25 text-zinc-200">
          <strong>How to apply:</strong> {activeKit.instructions}
        </div>

        <div className="flex flex-wrap items-center justify-between gap-2">
          <span className="font-mono text-[11px] text-zinc-400 flex items-center gap-1.5">
            <FileCode2 className="w-3.5 h-3.5 text-emerald-400" /> {activeKit.filename}
          </span>
          <div className="flex items-center gap-2">
            <button
              onClick={() => handleCopy(activeKit.code)}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-zinc-100 font-semibold"
            >
              <Copy className="w-3.5 h-3.5" /> Copy Code
            </button>
            <button
              onClick={() => handleDownload(activeKit.code, activeKit.filename)}
              className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold"
            >
              <Download className="w-3.5 h-3.5" /> Download {activeKit.filename}
            </button>
          </div>
        </div>

        <pre className="p-4 rounded-xl bg-black border border-zinc-800 text-[11px] font-mono text-emerald-300 overflow-x-auto leading-relaxed max-h-96">
          {activeKit.code}
        </pre>
      </div>

      {/* Cloudflare Edge Speed Checklist */}
      {kit.cloudflare_checklist && kit.cloudflare_checklist.length > 0 && (
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-2.5">
          <div className="text-xs font-bold uppercase text-amber-400">
            Cloudflare Edge CDN Instant Speed Checklist (Drops TTFB &lt; 200ms)
          </div>
          <ul className="space-y-1.5 text-zinc-300">
            {kit.cloudflare_checklist.map((item, idx) => (
              <li key={idx} className="flex items-start gap-2">
                <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
                <span>{item}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}

/* ============================================================================
 * TAB 4: BUILT-IN IMAGE COMPRESSOR & WEBP CONVERTER (IN-PLATFORM OPTIMIZER)
 * ============================================================================ */
interface CompressedImageItem {
  name: string;
  originalKb: number;
  optimizedKb: number;
  savedPct: number;
  width: number;
  height: number;
  downloadUrl: string;
  outputName: string;
}

export function ImageCompressorTab() {
  const toast = useToast();
  const [format, setFormat] = useState<'image/webp' | 'image/jpeg'>('image/webp');
  const [quality, setQuality] = useState<number>(80);
  const [maxWidth, setMaxWidth] = useState<number>(1600);
  const [processing, setProcessing] = useState(false);
  const [results, setResults] = useState<CompressedImageItem[]>([]);

  const handleFiles = async (files: FileList | null) => {
    if (!files || files.length === 0) return;
    setProcessing(true);
    const out: CompressedImageItem[] = [];

    try {
      for (const file of Array.from(files).slice(0, 15)) {
        if (!file.type.startsWith('image/')) continue;
        const dataUrl = await new Promise<string>((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(String(reader.result));
          reader.onerror = reject;
          reader.readAsDataURL(file);
        });

        const img = await new Promise<HTMLImageElement>((resolve, reject) => {
          const el = new window.Image();
          el.onload = () => resolve(el);
          el.onerror = reject;
          el.src = dataUrl;
        });

        const scale = maxWidth > 0 && img.width > maxWidth ? maxWidth / img.width : 1;
        const targetW = Math.round(img.width * scale);
        const targetH = Math.round(img.height * scale);

        const canvas = document.createElement('canvas');
        canvas.width = targetW;
        canvas.height = targetH;
        const ctx = canvas.getContext('2d');
        if (!ctx) continue;
        ctx.drawImage(img, 0, 0, targetW, targetH);

        const blob = await new Promise<Blob | null>((resolve) =>
          canvas.toBlob((b) => resolve(b), format, quality / 100)
        );
        if (!blob) continue;

        const origKb = Math.round((file.size / 1024) * 10) / 10;
        const optKb = Math.round((blob.size / 1024) * 10) / 10;
        const savedPct = origKb > 0 ? Math.max(0, Math.round(((origKb - optKb) / origKb) * 100)) : 0;
        const ext = format === 'image/webp' ? 'webp' : 'jpg';
        const baseName = file.name.replace(/\.[^/.]+$/, '');

        out.push({
          name: file.name,
          originalKb: origKb,
          optimizedKb: optKb,
          savedPct,
          width: targetW,
          height: targetH,
          downloadUrl: URL.createObjectURL(blob),
          outputName: `${baseName}-optimized.${ext}`,
        });
      }

      if (out.length > 0) {
        setResults((prev) => [...out, ...prev]);
        toast.success(`Optimized ${out.length} image(s) to ${format === 'image/webp' ? 'WebP' : 'JPEG'}!`);
      }
    } catch {
      toast.error('Image optimization failed for one or more files.');
    } finally {
      setProcessing(false);
    }
  };

  return (
    <div className="space-y-6 text-xs">
      <div className="bg-zinc-900/75 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <ImageIcon className="w-4 h-4 text-emerald-400" />
            Built-In Image Compressor &amp; Next-Gen WebP Converter
          </h3>
          <p className="text-zinc-400 mt-0.5">
            Shrink heavy PNG/JPEG hero banners &amp; product photos by 50–80% right inside your browser (zero server upload delay) and replace them on your site to crush LCP!
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Output Format</label>
            <select
              value={format}
              onChange={(e) => setFormat(e.target.value as 'image/webp' | 'image/jpeg')}
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            >
              <option value="image/webp">WebP (Recommended — smallest)</option>
              <option value="image/jpeg">Compressed JPEG</option>
            </select>
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Quality: {quality}%</label>
            <input
              type="range"
              min={50}
              max={95}
              value={quality}
              onChange={(e) => setQuality(Number(e.target.value))}
              className="w-full accent-emerald-500 mt-2"
            />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Max Width</label>
            <select
              value={maxWidth}
              onChange={(e) => setMaxWidth(Number(e.target.value))}
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            >
              <option value={1200}>1200px (Blog / Content)</option>
              <option value={1600}>1600px (Hero Banners)</option>
              <option value={1920}>1920px (Full HD)</option>
              <option value={0}>Keep Original Width</option>
            </select>
          </div>
        </div>

        <label className="block border-2 border-dashed border-zinc-700 hover:border-emerald-500/50 rounded-2xl p-8 text-center cursor-pointer transition bg-zinc-950/60">
          <Upload className="w-7 h-7 text-emerald-400 mx-auto mb-2" />
          <div className="text-sm font-semibold text-zinc-200">
            {processing ? 'Compressing images...' : 'Click to upload PNG / JPG / WebP images (up to 15 at once)'}
          </div>
          <div className="text-[11px] text-zinc-500 mt-1">Instant WebP conversion &amp; exact KB savings preview</div>
          <input
            type="file"
            accept="image/*"
            multiple
            className="hidden"
            onChange={(e) => handleFiles(e.target.files)}
          />
        </label>
      </div>

      {results.length > 0 && (
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden">
          <div className="px-5 py-3 border-b border-zinc-800 font-bold uppercase text-zinc-300">
            Optimized Images Ready for Upload ({results.length})
          </div>
          <div className="divide-y divide-zinc-800/70">
            {results.map((r, idx) => (
              <div key={idx} className="px-5 py-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                  <div className="font-semibold text-zinc-100">{r.outputName}</div>
                  <div className="text-[11px] text-zinc-400">
                    {r.width}×{r.height}px • Before: <span className="font-mono text-rose-400">{r.originalKb} KB</span> → After:{' '}
                    <span className="font-mono text-emerald-400 font-bold">{r.optimizedKb} KB</span>{' '}
                    <span className="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-300 font-bold ml-1">
                      -{r.savedPct}%
                    </span>
                  </div>
                </div>
                <a
                  href={r.downloadUrl}
                  download={r.outputName}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold"
                >
                  <Download className="w-3.5 h-3.5" /> Download
                </a>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

/* ============================================================================
 * TAB 5 & 6: HEAVY ASSETS / THIRD-PARTY AUDIT + BEFORE/AFTER HISTORY
 * ============================================================================ */
export function AssetsAuditTab({ run }: { run: SpeedTestRun | null }) {
  if (!run || !run.offending_assets) {
    return (
      <div className="p-10 text-center bg-zinc-900/50 border border-zinc-800 rounded-2xl text-xs text-zinc-400">
        Run a Speed Test first to inspect Heavy Images, Render-Blocking Scripts, Unused JS/CSS &amp; Third-Party Providers.
      </div>
    );
  }

  const a = run.offending_assets;

  return (
    <div className="space-y-5 text-xs">
      {/* Third-Party Script Impact */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden">
        <div className="px-5 py-3 border-b border-zinc-800 font-bold uppercase text-zinc-300 flex items-center gap-2">
          <Globe className="w-4 h-4 text-sky-400" /> Third-Party Script Impact ({a.third_parties?.length ?? 0})
        </div>
        {!a.third_parties?.length ? (
          <div className="p-5 text-zinc-500">No heavy third-party script bottlenecks flagged.</div>
        ) : (
          <table className="w-full">
            <thead className="bg-zinc-950/80 text-zinc-400 border-b border-zinc-800">
              <tr>
                <th className="text-left px-4 py-2">Provider</th>
                <th className="text-right px-3 py-2">Transfer KB</th>
                <th className="text-right px-4 py-2">Main-Thread Blocking</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-zinc-800/60">
              {a.third_parties.map((tp, idx) => (
                <tr key={idx}>
                  <td className="px-4 py-2.5 font-semibold text-zinc-100">{tp.entity}</td>
                  <td className="px-3 py-2.5 text-right font-mono text-zinc-300">{tp.transfer_kb} KB</td>
                  <td className="px-4 py-2.5 text-right font-mono text-rose-400">{tp.blocking_ms}ms</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>

      {/* Heavy Images */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden">
        <div className="px-5 py-3 border-b border-zinc-800 font-bold uppercase text-zinc-300">
          Heavy / Unoptimized Images ({a.heavy_images?.length ?? 0})
        </div>
        {!a.heavy_images?.length ? (
          <div className="p-5 text-emerald-400">All detected images are well-compressed!</div>
        ) : (
          <div className="divide-y divide-zinc-800/60">
            {a.heavy_images.map((img, idx) => (
              <div key={idx} className="px-4 py-2.5 flex items-center justify-between gap-3">
                <a href={img.url} target="_blank" rel="noreferrer" className="font-mono text-[11px] text-sky-300 hover:underline truncate">
                  {img.url}
                </a>
                <span className="font-mono text-amber-400 shrink-0">
                  {img.total_kb} KB (Save {img.wasted_kb} KB)
                </span>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Render-Blocking & Unused JS/CSS */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-2">
          <div className="font-bold uppercase text-zinc-300">Render-Blocking Files ({a.render_blocking?.length ?? 0})</div>
          {!a.render_blocking?.length ? (
            <div className="text-emerald-400">Zero render-blocking files!</div>
          ) : (
            a.render_blocking.map((rb, idx) => (
              <div key={idx} className="flex justify-between gap-2 font-mono text-[11px] py-1 border-b border-zinc-800/50">
                <span className="text-zinc-300 truncate">{rb.url}</span>
                <span className="text-rose-400 shrink-0">-{rb.wasted_ms}ms</span>
              </div>
            ))
          )}
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-2">
          <div className="font-bold uppercase text-zinc-300">Unused JS Bundles ({a.unused_js?.length ?? 0})</div>
          {!a.unused_js?.length ? (
            <div className="text-emerald-400">No major unused JavaScript bundles!</div>
          ) : (
            a.unused_js.map((js, idx) => (
              <div key={idx} className="flex justify-between gap-2 font-mono text-[11px] py-1 border-b border-zinc-800/50">
                <span className="text-zinc-300 truncate">{js.url}</span>
                <span className="text-amber-400 shrink-0">Save {js.wasted_kb} KB</span>
              </div>
            ))
          )}
        </div>
      </div>
    </div>
  );
}

export function SpeedHistoryTab({
  runs,
  activeRunId,
  onSelectRun,
}: {
  runs: SpeedTestRun[];
  activeRunId: number | null;
  onSelectRun: (runId: number) => void;
}) {
  return (
    <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl overflow-hidden text-xs">
      <div className="px-5 py-3 border-b border-zinc-800 font-bold uppercase text-zinc-300 flex items-center gap-2">
        <History className="w-4 h-4 text-emerald-400" />
        Before &amp; After Speed Test History ({runs.length})
      </div>
      {runs.length === 0 ? (
        <div className="p-8 text-center text-zinc-500">No speed test runs recorded yet.</div>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead className="bg-zinc-950/70 text-zinc-400 border-b border-zinc-800">
              <tr>
                <th className="text-left px-4 py-2.5">Date</th>
                <th className="text-left px-3 py-2.5">URL</th>
                <th className="text-center px-3 py-2.5">Mobile</th>
                <th className="text-center px-3 py-2.5">Desktop</th>
                <th className="text-center px-3 py-2.5">Grade</th>
                <th className="text-right px-4 py-2.5">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-zinc-800/60">
              {runs.map((r) => (
                <tr key={r.id} className={r.id === activeRunId ? 'bg-emerald-500/5' : 'hover:bg-zinc-800/30'}>
                  <td className="px-4 py-2.5 text-zinc-400">{new Date(r.tested_at).toLocaleString()}</td>
                  <td className="px-3 py-2.5 font-mono text-zinc-200 max-w-xs truncate">{r.url}</td>
                  <td className="px-3 py-2.5 text-center font-mono font-bold text-emerald-400">{r.mobile_score ?? '—'}</td>
                  <td className="px-3 py-2.5 text-center font-mono font-bold text-sky-400">{r.desktop_score ?? '—'}</td>
                  <td className="px-3 py-2.5 text-center font-mono font-bold text-zinc-100">{r.overall_speed_grade}</td>
                  <td className="px-4 py-2.5 text-right">
                    <button
                      onClick={() => onSelectRun(r.id)}
                      className="px-3 py-1 rounded-lg bg-zinc-800 hover:bg-emerald-600 text-zinc-100 font-semibold transition"
                    >
                      {r.id === activeRunId ? 'Viewing' : 'Open Report'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
