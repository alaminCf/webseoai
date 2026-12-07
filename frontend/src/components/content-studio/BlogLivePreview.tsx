'use client';

import React, { useEffect, useMemo, useState } from 'react';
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
  CheckCircle2,
  Share2,
  List,
  ChevronDown,
  ChevronUp,
  ArrowRight,
} from 'lucide-react';
import { ArticleBannerConfig, ContentArticle, ContentBrandKit, Website } from '@/types';
import { detectGraphicThemeFromTopic, generateBannerDataUrlOffscreen } from './bannerCanvasRenderer';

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
  id?: string;
}

function parseMarkdownBlocks(md: string): ParsedBlock[] {
  const lines = (md || '').split(/\r?\n/);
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

  let h2Idx = 0;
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
      h2Idx++;
      blocks.push({ type: 'h2', text: line.slice(3).trim(), id: `sec-${h2Idx}` });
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
  const [autoBannerUrl, setAutoBannerUrl] = useState<string>('');
  const [openFaqIdx, setOpenFaqIdx] = useState<number | null>(0);

  const blocks = useMemo(() => parseMarkdownBlocks(body), [body]);
  const tocHeadings = useMemo(() => blocks.filter((b) => b.type === 'h2'), [blocks]);
  const wordCount = useMemo(() => body.trim().split(/\s+/).filter(Boolean).length, [body]);
  const readMins = Math.max(1, Math.ceil(wordCount / 200));

  const brandName = brandKit?.brand_name || website.name;
  const logoUrl =
    article.banner_config?.logo_data_uri ||
    brandKit?.logo_data_uri ||
    article.banner_config?.logo_url ||
    brandKit?.logo_url;
  const primaryColor = article.banner_config?.primary_color || brandKit?.primary_color || '#10b981';
  const accentColor = article.banner_config?.accent_color || brandKit?.accent_color || '#3b82f6';
  const blogBase = brandKit?.blog_base_path || '/blog';
  const slug = article.slug || title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  const fullPreviewUrl = `https://${website.domain}${blogBase}/${slug}`;

  // Split main prose blocks vs FAQ Q&A pairs for realistic interactive FAQ accordion on live blog page!
  const { mainBlocks, faqPairs } = useMemo(() => {
    const faqStart = blocks.findIndex(
      (b) => b.type === 'h2' && /frequently asked|faq/i.test(b.text || '')
    );
    if (faqStart === -1) {
      return { mainBlocks: blocks, faqPairs: [] as Array<{ q: string; a: string }> };
    }
    const before = blocks.slice(0, faqStart);
    const after = blocks.slice(faqStart + 1);
    const pairs: Array<{ q: string; a: string }> = [];
    for (let i = 0; i < after.length; i++) {
      const cur = after[i];
      if (cur.type === 'h3' && cur.text) {
        const nextP = after[i + 1];
        if (nextP && nextP.type === 'p' && nextP.text) {
          pairs.push({ q: cur.text, a: nextP.text });
          i++;
        }
      }
    }
    return { mainBlocks: before, faqPairs: pairs };
  }, [blocks]);

  // Auto-render crisp 1200x630 Topic-Graphic Banner live if user hasn't manually saved one yet
  useEffect(() => {
    if (article.banner_image_data) {
      return;
    }
    let cancelled = false;
    const cfg: ArticleBannerConfig = {
      template: article.banner_config?.template || brandKit?.default_banner_template || 'editorial_dark',
      graphic_theme:
        article.banner_config?.graphic_theme ||
        detectGraphicThemeFromTopic(`${article.target_keyword || ''} ${title}`),
      headline: title || article.title,
      subtitle: `Practical Guide • ${article.target_keyword || brandName}`,
      badge_text: (article.category || 'SEO GUIDE').toUpperCase(),
      reading_time: `${readMins} min read`,
      brand_name: brandName,
      domain: website.domain.replace(/^www\./i, ''),
      logo_url: article.banner_config?.logo_url || brandKit?.logo_url || null,
      logo_data_uri: article.banner_config?.logo_data_uri || brandKit?.logo_data_uri || null,
      ai_artwork_url: article.banner_config?.ai_artwork_url || null,
      primary_color: primaryColor,
      accent_color: accentColor,
      background_color: brandKit?.background_color || '#09090b',
      author_name: brandKit?.author_name || `${brandName} Editorial Team`,
    };
    generateBannerDataUrlOffscreen(cfg).then((url) => {
      if (!cancelled && url) setAutoBannerUrl(url);
    });
    return () => {
      cancelled = true;
    };
  }, [article.banner_image_data, article.banner_config, article.target_keyword, article.category, article.title, title, brandName, website.domain, logoUrl, primaryColor, accentColor, brandKit, readMins]);

  const effectiveBanner = article.banner_image_data || autoBannerUrl;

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
        <div className="flex items-center gap-1.5 flex-wrap">
          {[
            { id: 'desktop', label: 'Website Blog Page (Desktop)', icon: Monitor },
            { id: 'mobile', label: 'Mobile View', icon: Smartphone },
            { id: 'serp', label: 'Google SERP & Social Card', icon: Search },
            { id: 'schema', label: 'SEO JSON-LD Schema', icon: Code2 },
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

      {/* Desktop / Mobile Realistic Published Website Blog Page */}
      {(viewMode === 'desktop' || viewMode === 'mobile') && (
        <div className={`mx-auto transition-all duration-300 ${viewMode === 'mobile' ? 'max-w-[395px]' : 'w-full'}`}>
          <div className="rounded-2xl overflow-hidden border border-zinc-700/80 shadow-2xl bg-slate-50 text-slate-900">
            {/* Realistic Browser Chrome */}
            <div className="bg-zinc-900 px-4 py-2.5 flex items-center gap-3 border-b border-zinc-800">
              <div className="flex items-center gap-1.5">
                <span className="w-2.5 h-2.5 rounded-full bg-rose-500/80" />
                <span className="w-2.5 h-2.5 rounded-full bg-amber-400/80" />
                <span className="w-2.5 h-2.5 rounded-full bg-emerald-500/80" />
              </div>
              <div className="flex-1 bg-zinc-950 border border-zinc-800 rounded-md px-3 py-1 text-[11px] text-zinc-300 font-mono truncate flex items-center gap-1.5">
                <Globe className="w-3 h-3 text-emerald-400 shrink-0" />
                {fullPreviewUrl}
              </div>
              <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 hidden sm:inline">
                LIVE BLOG PREVIEW
              </span>
            </div>

            {/* Realistic Client Website Navbar */}
            <header className="border-b border-slate-200 px-6 py-4 flex items-center justify-between bg-white sticky top-0 z-10">
              <div className="flex items-center gap-2.5">
                {logoUrl ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={logoUrl} alt={brandName} className="h-8 w-auto max-w-[140px] object-contain" />
                ) : (
                  <div
                    className="w-8 h-8 rounded-lg flex items-center justify-center text-white font-bold text-sm"
                    style={{ backgroundColor: primaryColor }}
                  >
                    {brandName.charAt(0).toUpperCase()}
                  </div>
                )}
                <span className="font-extrabold text-slate-900 text-sm tracking-tight">{brandName}</span>
              </div>

              {viewMode === 'desktop' && (
                <div className="flex items-center gap-6">
                  <nav className="flex items-center gap-5 text-xs font-medium text-slate-600">
                    <span>Home</span>
                    <span>Services</span>
                    <span style={{ color: primaryColor }} className="font-bold border-b-2 pb-0.5" >Blog</span>
                    <span>About</span>
                    <span>Contact</span>
                  </nav>
                  <span
                    className="px-3.5 py-1.5 rounded-full text-xs font-bold text-white shadow-sm"
                    style={{ backgroundColor: primaryColor }}
                  >
                    Get Started
                  </span>
                </div>
              )}
            </header>

            {/* Full Blog Page Body */}
            <div className={`${viewMode === 'mobile' ? 'px-4 py-6' : 'max-w-5xl mx-auto px-8 py-10'}`}>
              {/* Breadcrumb + Category Pill */}
              <div className="flex items-center justify-between flex-wrap gap-2 mb-4">
                <div className="text-xs text-slate-500 flex items-center gap-1.5 flex-wrap">
                  <span>Home</span>
                  <span>›</span>
                  <span>Blog</span>
                  <span>›</span>
                  <span style={{ color: primaryColor }} className="font-semibold">
                    {article.category || 'Guides & Insights'}
                  </span>
                </div>
                <span className="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center gap-1">
                  <CheckCircle2 className="w-3 h-3" /> SEO Score {article.seo_score ?? 90}/100
                </span>
              </div>

              {/* Hero H1 Title & Meta Byline */}
              <h1 className={`${viewMode === 'mobile' ? 'text-2xl' : 'text-4xl'} font-extrabold text-slate-900 tracking-tight leading-tight max-w-4xl`}>
                {title}
              </h1>

              <div className="mt-4 flex flex-wrap items-center justify-between gap-4 text-xs text-slate-500 pb-6">
                <div className="flex flex-wrap items-center gap-4">
                  <div className="flex items-center gap-2">
                    <div
                      className="w-8 h-8 rounded-full flex items-center justify-center text-white font-bold text-xs shadow-sm"
                      style={{ backgroundColor: primaryColor }}
                    >
                      {(brandKit?.author_name || brandName).charAt(0).toUpperCase()}
                    </div>
                    <div>
                      <div className="font-bold text-slate-900">{brandKit?.author_name || `${brandName} Editorial Team`}</div>
                      <div className="text-[11px] text-slate-400">Verified Editorial Author</div>
                    </div>
                  </div>
                  <span className="flex items-center gap-1">
                    <Calendar className="w-3.5 h-3.5" />
                    {new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}
                  </span>
                  <span className="flex items-center gap-1">
                    <Clock className="w-3.5 h-3.5" /> {readMins} min read • {wordCount} words
                  </span>
                </div>
                <div className="flex items-center gap-1.5 text-slate-400">
                  <Share2 className="w-3.5 h-3.5" />
                  <span className="text-[11px]">Share Article</span>
                </div>
              </div>

              {/* Topic-Graphic Branded Hero Banner (1200x630) */}
              <div className="mb-8 rounded-2xl overflow-hidden border border-slate-200 shadow-lg bg-zinc-950">
                {effectiveBanner ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img
                    src={effectiveBanner}
                    alt={title}
                    className="w-full h-auto block aspect-[1200/630] object-cover"
                  />
                ) : (
                  <div className="aspect-[1200/630] w-full flex items-center justify-center text-xs text-zinc-400">
                    Rendering 1200×630 topic-graphic banner...
                  </div>
                )}
              </div>

              {/* 2-Column Published Blog Layout on Desktop */}
              <div className={`grid gap-8 ${viewMode === 'desktop' ? 'grid-cols-12' : 'grid-cols-1'}`}>
                {/* Main Blog Article Column */}
                <article className={`${viewMode === 'desktop' ? 'col-span-8' : 'col-span-1'} bg-white rounded-2xl p-6 md:p-8 border border-slate-200/80 shadow-sm space-y-5`}>
                  <div className="space-y-4 text-slate-700 leading-[1.8] text-[15.5px]">
                    {mainBlocks.map((b, i) => {
                      if (b.type === 'h2') {
                        return (
                          <h2 key={i} id={b.id} className="text-xl font-extrabold text-slate-900 pt-4 pb-1.5 border-b border-slate-100">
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
                            className="border-l-4 pl-4 py-2 italic text-slate-700 bg-slate-50 rounded-r-xl"
                            style={{ borderColor: primaryColor }}
                          >
                            {renderInlineMarkdown(b.text || '')}
                          </blockquote>
                        );
                      }
                      if (b.type === 'ul') {
                        return (
                          <ul key={i} className="space-y-2.5 my-3 bg-slate-50/80 p-4 rounded-xl border border-slate-100">
                            {(b.items || []).map((item, k) => (
                              <li key={k} className="flex items-start gap-2.5">
                                <CheckCircle2
                                  className="w-4 h-4 shrink-0 mt-1"
                                  style={{ color: primaryColor }}
                                />
                                <span>{renderInlineMarkdown(item)}</span>
                              </li>
                            ))}
                          </ul>
                        );
                      }
                      if (b.type === 'ol') {
                        return (
                          <ol key={i} className="list-decimal pl-6 space-y-2 my-3">
                            {(b.items || []).map((item, k) => (
                              <li key={k}>{renderInlineMarkdown(item)}</li>
                            ))}
                          </ol>
                        );
                      }
                      if (b.type === 'hr') {
                        return <hr key={i} className="border-slate-200 my-6" />;
                      }
                      return (
                        <p key={i} className={i === 0 ? 'text-[16.5px] text-slate-800 font-normal leading-[1.85]' : ''}>
                          {renderInlineMarkdown(b.text || '')}
                        </p>
                      );
                    })}
                  </div>

                  {/* Interactive FAQ Accordion (renders Schema-backed FAQs!) */}
                  {faqPairs.length > 0 && (
                    <div className="pt-6 border-t border-slate-200 space-y-3">
                      <h2 className="text-xl font-extrabold text-slate-900">Frequently Asked Questions</h2>
                      <div className="space-y-2.5">
                        {faqPairs.map((item, idx) => {
                          const isOpen = openFaqIdx === idx;
                          return (
                            <div key={idx} className="rounded-xl border border-slate-200 overflow-hidden">
                              <button
                                type="button"
                                onClick={() => setOpenFaqIdx(isOpen ? null : idx)}
                                className="w-full px-4 py-3.5 text-left flex items-center justify-between gap-3 bg-slate-50/70 hover:bg-slate-50 font-semibold text-sm text-slate-900"
                              >
                                <span>{item.q}</span>
                                {isOpen ? (
                                  <ChevronUp className="w-4 h-4 text-slate-500 shrink-0" />
                                ) : (
                                  <ChevronDown className="w-4 h-4 text-slate-500 shrink-0" />
                                )}
                              </button>
                              {isOpen && (
                                <div className="px-4 py-3.5 text-sm text-slate-600 leading-relaxed bg-white border-t border-slate-100">
                                  {renderInlineMarkdown(item.a)}
                                </div>
                              )}
                            </div>
                          );
                        })}
                      </div>
                    </div>
                  )}

                  {/* Brand Conversion CTA Box inside Blog Post */}
                  <div
                    className="rounded-2xl p-6 text-white flex flex-wrap items-center justify-between gap-4 mt-6"
                    style={{
                      background: `linear-gradient(135deg, #0f172a 0%, ${primaryColor} 100%)`,
                    }}
                  >
                    <div className="space-y-1 max-w-md">
                      <div className="text-xs font-bold uppercase tracking-wider text-white/80">{brandName}</div>
                      <div className="text-lg font-extrabold leading-snug">
                        Need trusted help with {article.target_keyword || 'your next step'}?
                      </div>
                      <p className="text-xs text-white/85">
                        Speak directly with the {brandName} team for personalized guidance and transparent options.
                      </p>
                    </div>
                    <span className="px-4 py-2.5 rounded-xl bg-white text-slate-900 text-xs font-extrabold inline-flex items-center gap-1.5 shadow-md">
                      Contact {brandName} <ArrowRight className="w-3.5 h-3.5" />
                    </span>
                  </div>

                  {/* Tags Footer */}
                  {article.tags && article.tags.length > 0 && (
                    <div className="pt-5 border-t border-slate-200 flex items-center gap-2 flex-wrap">
                      <Tag className="w-3.5 h-3.5 text-slate-400" />
                      {article.tags.map((t, i) => (
                        <span key={i} className="text-xs bg-slate-100 text-slate-700 px-2.5 py-1 rounded-full font-medium">
                          #{t}
                        </span>
                      ))}
                    </div>
                  )}
                </article>

                {/* Right Editorial Sidebar (Desktop) */}
                {viewMode === 'desktop' && (
                  <aside className="col-span-4 space-y-5">
                    {/* Table of Contents */}
                    {tocHeadings.length > 0 && (
                      <div className="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm space-y-3">
                        <div className="text-xs font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
                          <List className="w-3.5 h-3.5" style={{ color: primaryColor }} /> In This Guide
                        </div>
                        <ul className="space-y-2 text-xs text-slate-600">
                          {tocHeadings.map((h, i) => (
                            <li key={i} className="flex items-start gap-2">
                              <span
                                className="w-1.5 h-1.5 rounded-full mt-1.5 shrink-0"
                                style={{ backgroundColor: primaryColor }}
                              />
                              <span className="hover:text-slate-900 font-medium">{h.text}</span>
                            </li>
                          ))}
                        </ul>
                      </div>
                    )}

                    {/* Brand Trust Card */}
                    <div className="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm space-y-3">
                      <div className="flex items-center gap-2.5">
                        {logoUrl ? (
                          // eslint-disable-next-line @next/next/no-img-element
                          <img src={logoUrl} alt={brandName} className="h-7 w-auto object-contain" />
                        ) : (
                          <div
                            className="w-8 h-8 rounded-lg flex items-center justify-center text-white font-bold text-xs"
                            style={{ backgroundColor: primaryColor }}
                          >
                            {brandName.charAt(0)}
                          </div>
                        )}
                        <div>
                          <div className="text-xs font-extrabold text-slate-900">{brandName}</div>
                          <div className="text-[11px] text-slate-500">{website.domain}</div>
                        </div>
                      </div>
                      <p className="text-xs text-slate-600 leading-relaxed">
                        Published directly via Web SEO AI with verified on-page SEO metadata, branded 1200×630 cover graphic, and BlogPosting + FAQPage JSON-LD schema.
                      </p>
                    </div>
                  </aside>
                )}
              </div>
            </div>

            {/* Simulated Client Website Footer */}
            <footer className="bg-slate-900 text-slate-400 px-8 py-6 text-xs flex flex-wrap items-center justify-between gap-2">
              <div className="font-semibold text-white">{brandName}</div>
              <div>© {new Date().getFullYear()} {brandName} ({website.domain}). All rights reserved.</div>
            </footer>
          </div>
        </div>
      )}

      {/* Google SERP & Social OG Card Preview */}
      {viewMode === 'serp' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
          <div className="bg-white text-slate-900 rounded-2xl p-6 border border-zinc-800 space-y-3">
            <div className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Google Organic Search Result Preview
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
              {(metaDescription || 'Add a compelling 135–158 character meta description to maximize Google CTR.').slice(0, 162)}
            </p>
          </div>

          <div className="bg-zinc-900 rounded-2xl p-6 border border-zinc-800 space-y-3">
            <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-400">
              Social Share Card (Facebook / LinkedIn / X)
            </div>
            <div className="rounded-xl overflow-hidden border border-zinc-700 bg-zinc-950">
              {effectiveBanner ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={effectiveBanner} alt={title} className="w-full aspect-[1200/630] object-cover" />
              ) : (
                <div className="aspect-[1200/630] bg-zinc-900 flex items-center justify-center text-xs text-zinc-500">
                  Rendering cover image...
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
              <p className="text-[11px] text-zinc-400">Automatically embedded on publish to boost Google Rich Results eligibility.</p>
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
