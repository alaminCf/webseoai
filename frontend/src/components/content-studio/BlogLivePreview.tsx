'use client';

import React, { useMemo, useState } from 'react';
import {
  Monitor,
  Smartphone,
  Search,
  Code2,
  Globe,
  Clock,
  Calendar,
  Rocket,
  Copy,
  Check,
  Tag,
} from 'lucide-react';
import { ContentArticle, ContentBrandKit, Website } from '@/types';

interface BlogLivePreviewProps {
  website: Website;
  article: ContentArticle;
  title: string;
  metaDescription: string;
  body: string;
  brandKit: ContentBrandKit | null;
  onOpenPublishModal: () => void;
}

interface ParsedBlock {
  type: 'h2' | 'h3' | 'p' | 'ul' | 'ol' | 'quote' | 'hr';
  text?: string;
  items?: string[];
}

function parseMarkdownBlocks(md: string): ParsedBlock[] {
  const lines = md.split(/\r?\n/);
  const blocks: ParsedBlock[] = [];
  let ulItems: string[] = [];
  let olItems: string[] = [];

  const flushLists = () => {
    if (ulItems.length > 0) {
      blocks.push({ type: 'ul', items: [...ulItems] });
      ulItems = [];
    }
    if (olItems.length > 0) {
      blocks.push({ type: 'ol', items: [...olItems] });
      olItems = [];
    }
  };

  for (const raw of lines) {
    const line = raw.trim();
    if (!line) {
      flushLists();
      continue;
    }
    if (line === '---' || line === '***') {
      flushLists();
      blocks.push({ type: 'hr' });
      continue;
    }
    if (line.startsWith('# ') && !line.startsWith('## ')) {
      // H1 is rendered as hero post title above
      flushLists();
      continue;
    }
    if (line.startsWith('### ')) {
      flushLists();
      blocks.push({ type: 'h3', text: line.slice(4).trim() });
      continue;
    }
    if (line.startsWith('## ')) {
      flushLists();
      blocks.push({ type: 'h2', text: line.slice(3).trim() });
      continue;
    }
    if (line.startsWith('> ')) {
      flushLists();
      blocks.push({ type: 'quote', text: line.slice(2).trim() });
      continue;
    }
    if (/^[-*]\s+/.test(line)) {
      if (olItems.length > 0) flushLists();
      ulItems.push(line.replace(/^[-*]\s+/, ''));
      continue;
    }
    if (/^\d+\.\s+/.test(line)) {
      if (ulItems.length > 0) flushLists();
      olItems.push(line.replace(/^\d+\.\s+/, ''));
      continue;
    }
    flushLists();
    blocks.push({ type: 'p', text: line });
  }
  flushLists();
  return blocks;
}

function renderInlineMarkdown(text: string): React.ReactNode {
  const parts = text.split(/(\[[^\]]+\]\([^\)]+\)|\*\*[^\*]+\*\*|\*[^\*]+\*|`[^`]+`)/g);
  return parts.map((part, idx) => {
    const linkMatch = part.match(/^\[([^\]]+)\]\(([^\)]+)\)$/);
    if (linkMatch) {
      return (
        <a
          key={idx}
          href={linkMatch[2]}
          target="_blank"
          rel="noopener noreferrer"
          className="text-emerald-600 underline decoration-emerald-400/60 hover:text-emerald-700 font-medium"
        >
          {linkMatch[1]}
        </a>
      );
    }
    if (part.startsWith('**') && part.endsWith('**')) {
      return <strong key={idx} className="font-semibold text-slate-900">{part.slice(2, -2)}</strong>;
    }
    if (part.startsWith('*') && part.endsWith('*')) {
      return <em key={idx} className="italic">{part.slice(1, -1)}</em>;
    }
    if (part.startsWith('`') && part.endsWith('`')) {
      return <code key={idx} className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-800 text-[0.9em] font-mono">{part.slice(1, -1)}</code>;
    }
    return <React.Fragment key={idx}>{part}</React.Fragment>;
  });
}

export function BlogLivePreview({
  website,
  article,
  title,
  metaDescription,
  body,
  brandKit,
  onOpenPublishModal,
}: BlogLivePreviewProps) {
  const [viewMode, setViewMode] = useState<'desktop' | 'mobile' | 'serp' | 'schema'>('desktop');
  const [copiedSchema, setCopiedSchema] = useState(false);

  const blocks = useMemo(() => parseMarkdownBlocks(body), [body]);
  const wordCount = useMemo(() => body.trim().split(/\s+/).filter(Boolean).length, [body]);
  const readMins = Math.max(1, Math.ceil(wordCount / 210));

  const brandName = brandKit?.brand_name || website.name;
  const logoUrl = article.banner_config?.logo_url || brandKit?.logo_url;
  const primaryColor = article.banner_config?.primary_color || brandKit?.primary_color || '#10b981';
  const blogBase = brandKit?.blog_base_path || '/blog';
  const slug = article.slug || title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  const fullPreviewUrl = `https://${website.domain}${blogBase}/${slug}`;

  const copySchema = () => {
    if (!article.json_ld_schema) return;
    navigator.clipboard.writeText(`<script type="application/ld+json">\n${article.json_ld_schema}\n</script>`);
    setCopiedSchema(true);
    setTimeout(() => setCopiedSchema(false), 1800);
  };

  return (
    <div className="space-y-4">
      {/* Preview Toolbar */}
      <div className="flex flex-wrap items-center justify-between gap-3 bg-zinc-900/70 border border-zinc-800 rounded-xl p-3">
        <div className="flex items-center gap-1.5">
          {[
            { id: 'desktop', label: 'Website Desktop', icon: Monitor },
            { id: 'mobile', label: 'Mobile View', icon: Smartphone },
            { id: 'serp', label: 'Google SERP & OG', icon: Search },
            { id: 'schema', label: 'JSON-LD Schema', icon: Code2 },
          ].map((tab) => {
            const Icon = tab.icon;
            return (
              <button
                key={tab.id}
                type="button"
                onClick={() => setViewMode(tab.id as any)}
                className={`px-3 py-1.5 rounded-lg text-xs font-medium flex items-center gap-1.5 transition-colors ${
                  viewMode === tab.id
                    ? 'bg-emerald-500 text-zinc-950 font-semibold'
                    : 'text-zinc-400 hover:text-zinc-200 hover:bg-zinc-800'
                }`}
              >
                <Icon className="w-3.5 h-3.5" /> {tab.label}
              </button>
            );
          })}
        </div>

        <button
          type="button"
          onClick={onOpenPublishModal}
          className="px-4 py-2 rounded-lg text-xs font-bold bg-gradient-to-r from-emerald-500 to-teal-400 text-zinc-950 hover:opacity-95 flex items-center gap-1.5 shadow-lg shadow-emerald-500/20"
        >
          <Rocket className="w-3.5 h-3.5" />
          Approve &amp; Publish to Website Blog
        </button>
      </div>

      {/* Desktop / Mobile Live Website Blog Frame */}
      {(viewMode === 'desktop' || viewMode === 'mobile') && (
        <div className={`mx-auto transition-all duration-300 ${viewMode === 'mobile' ? 'max-w-[390px]' : 'w-full'}`}>
          <div className="rounded-2xl overflow-hidden border border-zinc-700/80 shadow-2xl bg-white text-slate-900">
            {/* Simulated Browser Address Bar */}
            <div className="bg-zinc-900 px-4 py-2.5 flex items-center gap-3 border-b border-zinc-800">
              <div className="flex items-center gap-1.5">
                <span className="w-2.5 h-2.5 rounded-full bg-rose-500/80" />
                <span className="w-2.5 h-2.5 rounded-full bg-amber-400/80" />
                <span className="w-2.5 h-2.5 rounded-full bg-emerald-500/80" />
              </div>
              <div className="flex-1 bg-zinc-950 border border-zinc-800 rounded-md px-3 py-1 text-[11px] text-zinc-400 font-mono truncate flex items-center gap-1.5">
                <Globe className="w-3 h-3 text-emerald-400 shrink-0" />
                {fullPreviewUrl}
              </div>
            </div>

            {/* Simulated Client Website Header */}
            <header className="border-b border-slate-200 px-6 py-4 flex items-center justify-between bg-white">
              <div className="flex items-center gap-2.5">
                {logoUrl ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={logoUrl} alt={brandName} className="h-8 w-auto max-w-[130px] object-contain" />
                ) : (
                  <div
                    className="w-8 h-8 rounded-lg flex items-center justify-center text-white font-bold text-sm"
                    style={{ backgroundColor: primaryColor }}
                  >
                    {brandName.charAt(0).toUpperCase()}
                  </div>
                )}
                <span className="font-bold text-slate-900 text-sm tracking-tight">{brandName}</span>
              </div>
              {viewMode === 'desktop' && (
                <nav className="flex items-center gap-5 text-xs font-medium text-slate-500">
                  <span>Home</span>
                  <span>Services</span>
                  <span style={{ color: primaryColor }} className="font-semibold">Blog</span>
                  <span>Contact</span>
                </nav>
              )}
            </header>

            {/* Simulated Live Blog Article Body */}
            <article className={`${viewMode === 'mobile' ? 'px-5 py-6' : 'max-w-3xl mx-auto px-8 py-10'}`}>
              {/* Breadcrumb */}
              <div className="text-xs text-slate-500 mb-4 flex items-center gap-1.5 flex-wrap">
                <span>Home</span>
                <span>/</span>
                <span>Blog</span>
                <span>/</span>
                <span style={{ color: primaryColor }} className="font-semibold">
                  {article.category || 'Guides & Insights'}
                </span>
              </div>

              {/* Post Title (H1) */}
              <h1 className={`${viewMode === 'mobile' ? 'text-2xl' : 'text-4xl'} font-extrabold text-slate-900 tracking-tight leading-tight`}>
                {title}
              </h1>

              {/* Author + Date + Reading Time */}
              <div className="mt-4 flex flex-wrap items-center gap-4 text-xs text-slate-500 border-b border-slate-200 pb-5">
                <div className="flex items-center gap-2">
                  <div
                    className="w-7 h-7 rounded-full flex items-center justify-center text-white font-bold text-[11px]"
                    style={{ backgroundColor: primaryColor }}
                  >
                    {(brandKit?.author_name || brandName).charAt(0).toUpperCase()}
                  </div>
                  <span className="font-semibold text-slate-800">{brandKit?.author_name || `${brandName} Editorial Team`}</span>
                </div>
                <span className="flex items-center gap-1">
                  <Calendar className="w-3.5 h-3.5" />
                  {new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}
                </span>
                <span className="flex items-center gap-1">
                  <Clock className="w-3.5 h-3.5" /> {readMins} min read ({wordCount} words)
                </span>
              </div>

              {/* Branded Featured Banner */}
              <div className="my-6 rounded-2xl overflow-hidden border border-slate-200 shadow-md">
                {article.banner_image_data ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img
                    src={article.banner_image_data}
                    alt={title}
                    className="w-full h-auto block aspect-[1200/630] object-cover"
                  />
                ) : (
                  <div
                    className="aspect-[1200/630] w-full flex flex-col justify-between p-8 text-white"
                    style={{
                      background: `linear-gradient(135deg, ${brandKit?.background_color || '#09090b'} 0%, ${primaryColor} 100%)`,
                    }}
                  >
                    <div className="flex items-center gap-2.5">
                      {logoUrl && (
                        // eslint-disable-next-line @next/next/no-img-element
                        <img src={logoUrl} alt={brandName} className="h-7 w-auto object-contain bg-white/10 rounded px-2 py-1" />
                      )}
                      <span className="text-sm font-bold">{brandName}</span>
                    </div>
                    <div>
                      <span className="inline-block text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-white/20 mb-2">
                        {article.category || 'SEO GUIDE'}
                      </span>
                      <div className={`${viewMode === 'mobile' ? 'text-lg' : 'text-3xl'} font-extrabold leading-tight`}>
                        {title}
                      </div>
                    </div>
                    <div className="text-xs text-white/80 flex items-center justify-between">
                      <span>{brandKit?.author_name || brandName} • {readMins} min read</span>
                      <span>{website.domain}</span>
                    </div>
                  </div>
                )}
              </div>

              {/* Rendered Article Typography */}
              <div className="space-y-4 text-slate-700 leading-relaxed text-[15px]">
                {blocks.map((b, i) => {
                  if (b.type === 'h2') {
                    return (
                      <h2 key={i} className="text-xl font-bold text-slate-900 pt-4 pb-1 border-b border-slate-100">
                        {renderInlineMarkdown(b.text || '')}
                      </h2>
                    );
                  }
                  if (b.type === 'h3') {
                    return (
                      <h3 key={i} className="text-base font-bold text-slate-900 pt-2">
                        {renderInlineMarkdown(b.text || '')}
                      </h3>
                    );
                  }
                  if (b.type === 'quote') {
                    return (
                      <blockquote
                        key={i}
                        className="border-l-4 pl-4 py-1 italic text-slate-600 bg-slate-50 rounded-r-lg"
                        style={{ borderColor: primaryColor }}
                      >
                        {renderInlineMarkdown(b.text || '')}
                      </blockquote>
                    );
                  }
                  if (b.type === 'ul') {
                    return (
                      <ul key={i} className="list-disc pl-6 space-y-1.5">
                        {(b.items || []).map((item, k) => (
                          <li key={k}>{renderInlineMarkdown(item)}</li>
                        ))}
                      </ul>
                    );
                  }
                  if (b.type === 'ol') {
                    return (
                      <ol key={i} className="list-decimal pl-6 space-y-1.5">
                        {(b.items || []).map((item, k) => (
                          <li key={k}>{renderInlineMarkdown(item)}</li>
                        ))}
                      </ol>
                    );
                  }
                  if (b.type === 'hr') {
                    return <hr key={i} className="border-slate-200 my-6" />;
                  }
                  return <p key={i}>{renderInlineMarkdown(b.text || '')}</p>;
                })}
              </div>

              {/* Tags Footer */}
              {article.tags && article.tags.length > 0 && (
                <div className="mt-8 pt-5 border-t border-slate-200 flex items-center gap-2 flex-wrap">
                  <Tag className="w-3.5 h-3.5 text-slate-400" />
                  {article.tags.map((t, i) => (
                    <span key={i} className="text-xs bg-slate-100 text-slate-700 px-2.5 py-1 rounded-full font-medium">
                      #{t}
                    </span>
                  ))}
                </div>
              )}
            </article>
          </div>
        </div>
      )}

      {/* Google SERP & Social OG Card Preview */}
      {viewMode === 'serp' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
          <div className="bg-white text-slate-900 rounded-2xl p-6 border border-zinc-800 space-y-3">
            <div className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Google Organic Search Preview
            </div>
            <div className="flex items-center gap-2.5">
              {logoUrl ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={logoUrl} alt="" className="w-6 h-6 rounded-full object-contain border border-slate-200 p-0.5" />
              ) : (
                <div className="w-6 h-6 rounded-full bg-slate-200 flex items-center justify-center text-[10px] font-bold text-slate-700">
                  {brandName.charAt(0)}
                </div>
              )}
              <div>
                <div className="text-xs font-medium text-slate-800">{brandName}</div>
                <div className="text-[11px] text-slate-500">{fullPreviewUrl}</div>
              </div>
            </div>
            <div className="text-lg font-medium text-[#1a0dab] hover:underline cursor-pointer leading-snug">
              {title.slice(0, 62)}{title.length > 62 ? '...' : ''}
            </div>
            <p className="text-xs text-slate-600 leading-relaxed">
              {(metaDescription || 'Add a compelling 140–160 character meta description to maximize Google CTR.').slice(0, 162)}
            </p>
          </div>

          <div className="bg-zinc-900 rounded-2xl p-6 border border-zinc-800 space-y-3">
            <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-400">
              Social Share Card (Facebook / LinkedIn / X)
            </div>
            <div className="rounded-xl overflow-hidden border border-zinc-700 bg-zinc-950">
              {article.banner_image_data ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={article.banner_image_data} alt={title} className="w-full aspect-[1200/630] object-cover" />
              ) : (
                <div className="aspect-[1200/630] bg-zinc-900 flex items-center justify-center text-xs text-zinc-500">
                  Save your Branded Banner in &quot;Banner Studio&quot; to preview the OG image here
                </div>
              )}
              <div className="p-3.5 border-t border-zinc-800">
                <div className="text-[10px] uppercase tracking-wider text-zinc-500">{website.domain}</div>
                <div className="text-sm font-bold text-white mt-0.5 line-clamp-1">{title}</div>
                <div className="text-xs text-zinc-400 mt-1 line-clamp-2">{metaDescription}</div>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* JSON-LD Schema Tab */}
      {viewMode === 'schema' && (
        <div className="bg-zinc-950 border border-zinc-800 rounded-2xl p-5 space-y-3">
          <div className="flex items-center justify-between">
            <div>
              <h4 className="text-xs font-bold text-white">Auto-Generated BlogPosting + FAQPage JSON-LD Schema</h4>
              <p className="text-[11px] text-zinc-400">Automatically embedded when publishing live to boost Google Rich Results eligibility.</p>
            </div>
            <button
              type="button"
              onClick={copySchema}
              className="px-3 py-1.5 rounded-lg text-xs font-medium bg-zinc-900 border border-zinc-700 text-zinc-200 hover:bg-zinc-800 flex items-center gap-1.5"
            >
              {copiedSchema ? <Check className="w-3.5 h-3.5 text-emerald-400" /> : <Copy className="w-3.5 h-3.5" />}
              {copiedSchema ? 'Copied!' : 'Copy Script Tag'}
            </button>
          </div>
          <pre className="text-[11px] text-emerald-300 font-mono bg-zinc-900/70 p-4 rounded-xl overflow-x-auto max-h-[380px] border border-zinc-800">
            {article.json_ld_schema || '{}'}
          </pre>
        </div>
      )}
    </div>
  );
}
