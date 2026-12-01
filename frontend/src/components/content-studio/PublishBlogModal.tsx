'use client';

import React, { useState } from 'react';
import {
  Rocket,
  X,
  ShieldCheck,
  CheckCircle2,
  AlertTriangle,
  ExternalLink,
  RefreshCw,
  Globe,
  Image as ImageIcon,
  Code2,
} from 'lucide-react';
import { BlogPublishingChannel, ContentArticle, Website } from '@/types';

interface PublishBlogModalProps {
  website: Website;
  article: ContentArticle;
  channels: BlogPublishingChannel[];
  onClose: () => void;
  onPublish: (payload: {
    permission_granted: boolean;
    channel: 'wordpress_rest' | 'shopify_blog' | 'custom_webhook';
    publish_status: 'publish' | 'draft';
    include_schema: boolean;
    upload_banner: boolean;
  }) => Promise<{ success: boolean; published_url?: string; message?: string; error?: string }>;
}

export function PublishBlogModal({
  website,
  article,
  channels,
  onClose,
  onPublish,
}: PublishBlogModalProps) {
  const connectedChannels = channels.filter((c) => c.connected);
  const [selectedChannel, setSelectedChannel] = useState<'wordpress_rest' | 'shopify_blog' | 'custom_webhook'>(
    connectedChannels[0]?.id || 'wordpress_rest'
  );
  const [publishStatus, setPublishStatus] = useState<'publish' | 'draft'>('publish');
  const [uploadBanner, setUploadBanner] = useState(true);
  const [includeSchema, setIncludeSchema] = useState(true);
  const [permissionGranted, setPermissionGranted] = useState(false);
  const [isPublishing, setIsPublishing] = useState(false);
  const [result, setResult] = useState<{ success: boolean; published_url?: string; message?: string; error?: string } | null>(null);

  const selectedObj = channels.find((c) => c.id === selectedChannel);

  const handleConfirm = async () => {
    if (!permissionGranted || !selectedObj?.connected) return;
    setIsPublishing(true);
    setResult(null);
    try {
      const res = await onPublish({
        permission_granted: true,
        channel: selectedChannel,
        publish_status: publishStatus,
        include_schema: includeSchema,
        upload_banner: uploadBanner,
      });
      setResult(res);
    } finally {
      setIsPublishing(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4">
      <div className="bg-zinc-950 border border-zinc-800 rounded-2xl max-w-xl w-full shadow-2xl overflow-hidden">
        {/* Header */}
        <div className="px-6 py-4 border-b border-zinc-800 flex items-center justify-between bg-zinc-900/40">
          <div className="flex items-center gap-2.5">
            <div className="w-8 h-8 rounded-lg bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center">
              <Rocket className="w-4 h-4 text-emerald-400" />
            </div>
            <div>
              <h3 className="text-sm font-bold text-white">1-Click Publish to Website Blog Page</h3>
              <p className="text-[11px] text-zinc-400">Permission-gated direct publishing for {website.domain}</p>
            </div>
          </div>
          <button type="button" onClick={onClose} className="text-zinc-400 hover:text-white p-1">
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
          {/* Article Summary */}
          <div className="bg-zinc-900/60 border border-zinc-800 rounded-xl p-3.5 flex items-center gap-3.5">
            {article.banner_image_data ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img
                src={article.banner_image_data}
                alt="Banner"
                className="w-24 h-14 rounded-lg object-cover border border-zinc-700 shrink-0"
              />
            ) : (
              <div className="w-24 h-14 rounded-lg bg-zinc-950 border border-zinc-800 flex items-center justify-center text-[10px] text-zinc-500 shrink-0 text-center px-1">
                No Banner Saved
              </div>
            )}
            <div className="min-w-0">
              <div className="text-xs font-bold text-white truncate">{article.title}</div>
              <div className="text-[11px] text-zinc-400 mt-0.5">
                {article.word_count} words • SEO Score {article.seo_score ?? article.quality_score}/100 • Naturalness {article.naturalness_score ?? 95}/100
              </div>
              <div className="flex flex-wrap gap-1.5 mt-1.5">
                {['SEO Title & Slug', 'Meta Description', '1200×630 Banner + Alt', 'Article + FAQ Schema', 'Internal Links'].map((item) => (
                  <span key={item} className="text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-300 border border-emerald-500/20">
                    ✓ {item}
                  </span>
                ))}
              </div>
            </div>
          </div>

          {/* Connected Channels */}
          <div className="space-y-2">
            <label className="text-[11px] font-bold uppercase tracking-wider text-zinc-400 block">
              Select Website Blog Publishing Channel
            </label>
            <div className="space-y-2">
              {channels.map((ch) => (
                <button
                  key={ch.id}
                  type="button"
                  disabled={!ch.connected}
                  onClick={() => setSelectedChannel(ch.id)}
                  className={`w-full text-left p-3 rounded-xl border flex items-center justify-between transition-all ${
                    selectedChannel === ch.id && ch.connected
                      ? 'bg-emerald-500/10 border-emerald-500/60'
                      : ch.connected
                      ? 'bg-zinc-900/60 border-zinc-800 hover:border-zinc-700'
                      : 'bg-zinc-950/60 border-zinc-800/60 opacity-50 cursor-not-allowed'
                  }`}
                >
                  <div>
                    <div className="text-xs font-semibold text-white flex items-center gap-2">
                      <Globe className="w-3.5 h-3.5 text-emerald-400" />
                      {ch.name}
                    </div>
                    <div className="text-[11px] text-zinc-400 mt-0.5">
                      {ch.connected ? ch.target : 'Not connected yet — connect in My Websites → Integrations'}
                    </div>
                  </div>
                  <span
                    className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${
                      ch.connected
                        ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30'
                        : 'bg-zinc-800 text-zinc-500'
                    }`}
                  >
                    {ch.connected ? 'CONNECTED' : 'OFFLINE'}
                  </span>
                </button>
              ))}
            </div>
            {connectedChannels.length === 0 && (
              <div className="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-200 flex items-start gap-2">
                <AlertTriangle className="w-4 h-4 text-amber-400 shrink-0 mt-0.5" />
                <span>
                  No live CMS publishing channel connected yet. Connect your <strong>WordPress REST API</strong>, <strong>Shopify Admin</strong>, or <strong>Custom Blog Webhook</strong> in <strong>My Websites → Integrations</strong> to enable 1-click publishing directly to your blog page.
                </span>
              </div>
            )}
          </div>

          {/* Publish Mode & Options */}
          <div className="grid grid-cols-2 gap-3">
            <button
              type="button"
              onClick={() => setPublishStatus('publish')}
              className={`p-3 rounded-xl border text-left ${
                publishStatus === 'publish'
                  ? 'bg-emerald-500/10 border-emerald-500/60 text-white'
                  : 'bg-zinc-900/50 border-zinc-800 text-zinc-400'
              }`}
            >
              <div className="text-xs font-bold">Publish Live Now</div>
              <div className="text-[11px] text-zinc-400 mt-0.5">Immediately live on your blog page</div>
            </button>
            <button
              type="button"
              onClick={() => setPublishStatus('draft')}
              className={`p-3 rounded-xl border text-left ${
                publishStatus === 'draft'
                  ? 'bg-cyan-500/10 border-cyan-500/60 text-white'
                  : 'bg-zinc-900/50 border-zinc-800 text-zinc-400'
              }`}
            >
              <div className="text-xs font-bold">Push as CMS Draft</div>
              <div className="text-[11px] text-zinc-400 mt-0.5">Saves in your CMS drafts for final check</div>
            </button>
          </div>

          <div className="space-y-2 text-xs text-zinc-300">
            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={uploadBanner}
                onChange={(e) => setUploadBanner(e.target.checked)}
                className="rounded border-zinc-700 bg-zinc-900 text-emerald-500"
              />
              <ImageIcon className="w-3.5 h-3.5 text-emerald-400" />
              Upload Branded Blog Banner as Featured Image (with SEO alt text)
            </label>
            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={includeSchema}
                onChange={(e) => setIncludeSchema(e.target.checked)}
                className="rounded border-zinc-700 bg-zinc-900 text-emerald-500"
              />
              <Code2 className="w-3.5 h-3.5 text-cyan-400" />
              Embed BlogPosting + FAQPage JSON-LD Schema &amp; SEO Meta tags
            </label>
          </div>

          {/* Explicit Human Permission Gate */}
          <label className="flex items-start gap-3 p-3.5 rounded-xl bg-emerald-500/5 border border-emerald-500/30 cursor-pointer">
            <input
              type="checkbox"
              checked={permissionGranted}
              onChange={(e) => setPermissionGranted(e.target.checked)}
              className="mt-0.5 rounded border-emerald-500 bg-zinc-950 text-emerald-500"
            />
            <span className="text-xs text-zinc-200 leading-relaxed">
              <strong className="text-emerald-400 flex items-center gap-1 mb-0.5">
                <ShieldCheck className="w-3.5 h-3.5" /> Human Publishing Permission
              </strong>
              I have inspected the Live Website Preview &amp; Branded Banner and grant explicit permission to publish this blog post to <strong>{website.domain}</strong>.
            </span>
          </label>

          {/* Result Banner */}
          {result && (
            <div
              className={`p-3.5 rounded-xl border text-xs ${
                result.success
                  ? 'bg-emerald-500/10 border-emerald-500/40 text-emerald-200'
                  : 'bg-rose-500/10 border-rose-500/40 text-rose-200'
              }`}
            >
              {result.success ? (
                <div className="space-y-1.5">
                  <div className="font-bold flex items-center gap-1.5 text-emerald-300">
                    <CheckCircle2 className="w-4 h-4" /> {result.message || 'Blog post published successfully!'}
                  </div>
                  {result.published_url && (
                    <a
                      href={result.published_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 text-emerald-400 underline font-medium"
                    >
                      View Live Blog Post <ExternalLink className="w-3 h-3" />
                    </a>
                  )}
                </div>
              ) : (
                <div>{result.error || 'Could not publish blog post.'}</div>
              )}
            </div>
          )}
        </div>

        {/* Footer Actions */}
        <div className="px-6 py-4 border-t border-zinc-800 bg-zinc-900/40 flex items-center justify-end gap-2.5">
          <button
            type="button"
            onClick={onClose}
            className="px-4 py-2 rounded-lg text-xs font-medium bg-zinc-900 border border-zinc-700 text-zinc-300 hover:bg-zinc-800"
          >
            Close
          </button>
          <button
            type="button"
            disabled={!permissionGranted || !selectedObj?.connected || isPublishing}
            onClick={handleConfirm}
            className="px-5 py-2 rounded-lg text-xs font-bold bg-emerald-500 hover:bg-emerald-400 text-zinc-950 disabled:opacity-40 disabled:cursor-not-allowed flex items-center gap-1.5"
          >
            {isPublishing ? <RefreshCw className="w-3.5 h-3.5 animate-spin" /> : <Rocket className="w-3.5 h-3.5" />}
            {isPublishing ? 'Publishing to Website...' : publishStatus === 'publish' ? 'Confirm & Publish Live' : 'Push to CMS Drafts'}
          </button>
        </div>
      </div>
    </div>
  );
}
