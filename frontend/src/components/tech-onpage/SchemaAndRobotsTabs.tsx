'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Code2,
  Bot,
  Copy,
  Check,
  Trash2,
  RefreshCw,
  CheckCircle2,
  XCircle,
  Sparkles,
  Plus,
  Globe,
  ShieldCheck,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { SchemaMarkupTemplate } from './types';

/* ============================================================================
 * SECTION 5: UNIVERSAL SCHEMA.ORG BUILDER & LIVE URL VALIDATOR
 * ============================================================================ */
export function UniversalSchemaTab({
  website,
  supportedTypes,
  onRefreshOverview,
}: {
  website: Website;
  supportedTypes: string[];
  onRefreshOverview: () => void;
}) {
  const toast = useToast();
  const [schemaType, setSchemaType] = useState<string>('FAQPage');
  const [templateName, setTemplateName] = useState('');
  const [targetUrl, setTargetUrl] = useState(website.target_url || `https://${website.domain}`);

  // Dynamic fields covering all 8 Schema types
  const [titleOrName, setTitleOrName] = useState(website.name);
  const [description, setDescription] = useState('');
  const [authorOrBrand, setAuthorOrBrand] = useState(website.name);
  const [imageUrl, setImageUrl] = useState('');
  const [price, setPrice] = useState('');
  const [currency, setCurrency] = useState('USD');
  const [areaServed, setAreaServed] = useState('');
  const [phone, setPhone] = useState('');
  const [faqRows, setFaqRows] = useState<Array<{ question: string; answer: string }>>([
    { question: '', answer: '' },
    { question: '', answer: '' },
  ]);
  const [stepsText, setStepsText] = useState('');
  const [crumbsText, setCrumbsText] = useState(`Home | https://${website.domain}\nServices | https://${website.domain}/services`);

  const [generatedScript, setGeneratedScript] = useState('');
  const [copied, setCopied] = useState(false);
  const [generating, setGenerating] = useState(false);

  const [savedTemplates, setSavedTemplates] = useState<SchemaMarkupTemplate[]>([]);
  const [validateUrl, setValidateUrl] = useState(website.target_url || `https://${website.domain}`);
  const [validating, setValidating] = useState(false);
  const [validationResult, setValidationResult] = useState<{
    url: string;
    fetched: boolean;
    total_schemas?: number;
    all_valid?: boolean;
    error?: string | null;
    schemas_found: Array<{ type: string; valid: boolean; missing_fields: string[] }>;
  } | null>(null);

  const loadTemplates = useCallback(async () => {
    const res = await api.get<{ items: SchemaMarkupTemplate[] }>(`/websites/${website.id}/tech-onpage/schemas`);
    if (res.success && res.data) {
      setSavedTemplates(res.data.items);
    }
  }, [website.id]);

  useEffect(() => {
    loadTemplates();
  }, [loadTemplates]);

  const handleGenerate = async (e: React.FormEvent) => {
    e.preventDefault();
    setGenerating(true);
    try {
      const payload: Record<string, unknown> = {
        name: titleOrName.trim() || website.name,
        headline: titleOrName.trim() || website.name,
        description: description.trim() || undefined,
        url: targetUrl.trim() || undefined,
        image: imageUrl.trim() || undefined,
        author_name: authorOrBrand.trim() || website.name,
        publisher_name: website.name,
        brand: authorOrBrand.trim() || website.name,
        provider_name: website.name,
        service_type: titleOrName.trim() || undefined,
        area_served: areaServed.trim() || undefined,
        phone: phone.trim() || undefined,
        date_published: new Date().toISOString().slice(0, 10),
        date_modified: new Date().toISOString().slice(0, 10),
      };

      if (schemaType === 'Product' && price !== '') {
        payload.price = Number(price);
        payload.currency = currency;
      }
      if (schemaType === 'FAQPage') {
        payload.questions = faqRows.filter((r) => r.question.trim() && r.answer.trim());
      }
      if (schemaType === 'HowTo') {
        payload.steps = stepsText
          .split('\n')
          .map((line) => line.trim())
          .filter(Boolean)
          .map((text, idx) => ({ name: `Step ${idx + 1}`, text }));
      }
      if (schemaType === 'BreadcrumbList') {
        payload.items = crumbsText
          .split('\n')
          .map((line) => line.split('|').map((s) => s.trim()))
          .filter((parts) => parts.length >= 2 && parts[0] && parts[1])
          .map(([name, url]) => ({ name, url }));
      }

      const res = await api.post<{ script_tag: string }>(`/websites/${website.id}/tech-onpage/schemas/generate`, {
        schema_type: schemaType,
        name: templateName.trim() || `${schemaType} — ${titleOrName.trim() || website.name}`,
        target_url: targetUrl.trim() || undefined,
        payload,
        save: true,
      });

      if (res.success && res.data) {
        setGeneratedScript(res.data.script_tag);
        toast.success(`Generated & saved valid ${schemaType} JSON-LD!`);
        await loadTemplates();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Schema generation failed.');
      }
    } finally {
      setGenerating(false);
    }
  };

  const handleValidateLive = async (e: React.FormEvent) => {
    e.preventDefault();
    setValidating(true);
    try {
      const res = await api.post<{
        url: string;
        fetched: boolean;
        total_schemas?: number;
        all_valid?: boolean;
        error?: string | null;
        schemas_found: Array<{ type: string; valid: boolean; missing_fields: string[] }>;
      }>(`/websites/${website.id}/tech-onpage/schemas/validate-url`, {
        url: validateUrl.trim() || undefined,
      });
      if (res.success && res.data) {
        setValidationResult(res.data);
        toast.success(`Found ${res.data.schemas_found.length} JSON-LD schema block(s) on live page.`);
      } else {
        toast.error(res.error?.message || 'Validation failed.');
      }
    } finally {
      setValidating(false);
    }
  };

  const handleDeleteTemplate = async (id: number) => {
    const res = await api.delete(`/websites/${website.id}/tech-onpage/schemas/${id}`);
    if (res.success) {
      toast.info('Schema template deleted.');
      loadTemplates();
      onRefreshOverview();
    }
  };

  const handleCopy = async (text: string) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
      toast.success('JSON-LD script copied!');
      setTimeout(() => setCopied(false), 2000);
    } catch {
      toast.error('Copy failed.');
    }
  };

  return (
    <div className="space-y-6">
      {/* Live URL Schema Validator */}
      <form onSubmit={handleValidateLive} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-3">
        <div className="text-sm font-bold text-zinc-100 flex items-center gap-2">
          <ShieldCheck className="w-4 h-4 text-emerald-400" />
          Live URL Schema.org Rich Results Inspector
        </div>
        <div className="flex flex-col sm:flex-row gap-2.5 text-xs">
          <input
            value={validateUrl}
            onChange={(e) => setValidateUrl(e.target.value)}
            placeholder={`https://${website.domain}`}
            className="flex-1 px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
          />
          <button
            type="submit"
            disabled={validating}
            className="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 disabled:opacity-50 text-white font-bold"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${validating ? 'animate-spin' : ''}`} />
            {validating ? 'Inspecting...' : 'Validate Live Schemas'}
          </button>
        </div>

        {validationResult && (
          <div className="pt-2 space-y-2 text-xs">
            {validationResult.error && (
              <div className="p-2.5 rounded-xl bg-amber-950/30 border border-amber-500/30 text-amber-300">
                {validationResult.error}
              </div>
            )}
            {validationResult.schemas_found.length === 0 ? (
              <div className="p-3 rounded-xl bg-rose-950/20 border border-rose-500/30 text-rose-300">
                No JSON-LD structured data detected on {validationResult.url}. Build and deploy one below!
              </div>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                {validationResult.schemas_found.map((s, idx) => (
                  <div
                    key={idx}
                    className={`p-3 rounded-xl border ${
                      s.valid
                        ? 'bg-emerald-950/20 border-emerald-500/30 text-emerald-300'
                        : 'bg-rose-950/20 border-rose-500/30 text-rose-300'
                    }`}
                  >
                    <div className="flex items-center justify-between font-bold">
                      <span>@type: {s.type}</span>
                      {s.valid ? <CheckCircle2 className="w-4 h-4" /> : <XCircle className="w-4 h-4" />}
                    </div>
                    {s.missing_fields.length > 0 && (
                      <div className="text-[11px] mt-1">Missing required: {s.missing_fields.join(', ')}</div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </div>
        )}
      </form>

      {/* Interactive 8-Type JSON-LD Builder */}
      <form onSubmit={handleGenerate} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4 text-xs">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
              <Code2 className="w-4 h-4 text-emerald-400" />
              Universal JSON-LD Schema Markup Generator
            </h3>
            <p className="text-xs text-zinc-400 mt-0.5">
              Choose any of 8 Rich Result Schema types and generate clean, copy-ready JSON-LD.
            </p>
          </div>
          <div className="flex flex-wrap gap-1.5">
            {supportedTypes.map((t) => (
              <button
                type="button"
                key={t}
                onClick={() => setSchemaType(t)}
                className={`px-2.5 py-1 rounded-lg border font-medium transition ${
                  schemaType === t
                    ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                    : 'bg-zinc-950 text-zinc-400 border-zinc-800 hover:text-zinc-200'
                }`}
              >
                {t}
              </button>
            ))}
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Template Label</label>
            <input
              value={templateName}
              onChange={(e) => setTemplateName(e.target.value)}
              placeholder={`e.g. Homepage ${schemaType}`}
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Target Page URL</label>
            <input
              value={targetUrl}
              onChange={(e) => setTargetUrl(e.target.value)}
              className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
        </div>

        {schemaType !== 'FAQPage' && schemaType !== 'BreadcrumbList' && (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
              <label className="block text-[11px] text-zinc-400 mb-1">
                {schemaType === 'Article' ? 'Article Headline' : `${schemaType} Name`}
              </label>
              <input
                value={titleOrName}
                onChange={(e) => setTitleOrName(e.target.value)}
                className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
              />
            </div>
            <div>
              <label className="block text-[11px] text-zinc-400 mb-1">Description</label>
              <input
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                placeholder="Concise summary..."
                className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
              />
            </div>
          </div>
        )}

        {schemaType === 'Product' && (
          <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input value={authorOrBrand} onChange={(e) => setAuthorOrBrand(e.target.value)} placeholder="Brand Name" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
            <input type="number" step="0.01" value={price} onChange={(e) => setPrice(e.target.value)} placeholder="Price (e.g. 49.99)" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
            <input value={currency} onChange={(e) => setCurrency(e.target.value)} placeholder="Currency (USD, BDT)" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
          </div>
        )}

        {schemaType === 'Service' && (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input value={areaServed} onChange={(e) => setAreaServed(e.target.value)} placeholder="Area Served (e.g. Dhaka, Bangladesh)" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
            <input value={imageUrl} onChange={(e) => setImageUrl(e.target.value)} placeholder="Service Image URL (Optional)" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
          </div>
        )}

        {schemaType === 'Organization' && (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="Contact Phone (+880...)" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
            <input value={imageUrl} onChange={(e) => setImageUrl(e.target.value)} placeholder="Logo URL (https://.../logo.png)" className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100" />
          </div>
        )}

        {schemaType === 'FAQPage' && (
          <div className="space-y-2">
            {faqRows.map((row, idx) => (
              <div key={idx} className="grid grid-cols-1 md:grid-cols-2 gap-2">
                <input
                  value={row.question}
                  onChange={(e) => {
                    const next = [...faqRows];
                    next[idx].question = e.target.value;
                    setFaqRows(next);
                  }}
                  placeholder={`Question #${idx + 1}`}
                  className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
                />
                <input
                  value={row.answer}
                  onChange={(e) => {
                    const next = [...faqRows];
                    next[idx].answer = e.target.value;
                    setFaqRows(next);
                  }}
                  placeholder={`Answer #${idx + 1}`}
                  className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
                />
              </div>
            ))}
            <button
              type="button"
              onClick={() => setFaqRows([...faqRows, { question: '', answer: '' }])}
              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-zinc-800 text-zinc-300"
            >
              <Plus className="w-3 h-3" /> Add Question
            </button>
          </div>
        )}

        {schemaType === 'HowTo' && (
          <textarea
            rows={4}
            value={stepsText}
            onChange={(e) => setStepsText(e.target.value)}
            placeholder="Enter one step per line..."
            className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
          />
        )}

        {schemaType === 'BreadcrumbList' && (
          <textarea
            rows={3}
            value={crumbsText}
            onChange={(e) => setCrumbsText(e.target.value)}
            placeholder="Label | https://example.com/path (one per line)"
            className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100 font-mono"
          />
        )}

        <div className="flex justify-end">
          <button
            type="submit"
            disabled={generating}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold"
          >
            <Sparkles className="w-3.5 h-3.5" />
            {generating ? 'Building...' : `Generate & Save ${schemaType} JSON-LD`}
          </button>
        </div>

        {generatedScript && (
          <div className="pt-2 space-y-2">
            <div className="flex items-center justify-between">
              <span className="text-[11px] font-bold text-emerald-400">Generated JSON-LD Script</span>
              <button
                type="button"
                onClick={() => handleCopy(generatedScript)}
                className="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-zinc-800 hover:bg-zinc-700 text-zinc-100"
              >
                {copied ? <Check className="w-3 h-3 text-emerald-400" /> : <Copy className="w-3 h-3" />}
                {copied ? 'Copied!' : 'Copy Snippet'}
              </button>
            </div>
            <pre className="p-4 rounded-xl bg-black border border-zinc-800 text-[11px] font-mono text-emerald-300 overflow-x-auto">
              {generatedScript}
            </pre>
          </div>
        )}
      </form>

      {/* Saved Schema Templates */}
      {savedTemplates.length > 0 && (
        <div className="bg-zinc-900/60 border border-zinc-800 rounded-2xl p-4 space-y-2.5">
          <div className="text-xs font-bold uppercase text-zinc-400">Saved Schema Library ({savedTemplates.length})</div>
          <div className="space-y-2">
            {savedTemplates.map((tpl) => (
              <div key={tpl.id} className="flex items-center justify-between gap-3 p-3 rounded-xl bg-zinc-950 border border-zinc-800 text-xs">
                <div className="truncate">
                  <span className="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400 font-mono text-[10px] mr-2">
                    {tpl.schema_type}
                  </span>
                  <span className="font-semibold text-zinc-200">{tpl.name}</span>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <button
                    onClick={() => handleCopy(`<script type="application/ld+json">\n${tpl.json_ld}\n</script>`)}
                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-[11px]"
                  >
                    <Copy className="w-3 h-3" /> Copy
                  </button>
                  <button
                    onClick={() => handleDeleteTemplate(tpl.id)}
                    className="p-1.5 text-zinc-500 hover:text-rose-400 rounded-lg"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

/* ============================================================================
 * SECTION 6: INTERACTIVE ROBOTS.TXT SIMULATOR & XML SITEMAP INSPECTOR
 * ============================================================================ */
export function RobotsSitemapTab({ website }: { website: Website }) {
  const toast = useToast();
  const [testPath, setTestPath] = useState('/');
  const [userAgent, setUserAgent] = useState('Googlebot');
  const [inspecting, setInspecting] = useState(false);
  const [result, setResult] = useState<{
    robots: {
      url: string;
      exists: boolean;
      http_status: number | null;
      blocks_entire_site: boolean;
      disallow_rules: string[];
      sitemaps_declared: string[];
      raw_content: string;
      recommended_template: string;
      error?: string | null;
    };
    simulation: {
      tested_path: string;
      user_agent: string;
      allowed: boolean;
      matched_rule: string;
    };
    sitemap: {
      url: string;
      http_status: number | null;
      valid: boolean;
      is_sitemap_index: boolean;
      urls_count: number;
      child_sitemaps_count: number;
      sample_urls: string[];
      error?: string | null;
    };
  } | null>(null);

  const handleInspect = async (e: React.FormEvent) => {
    e.preventDefault();
    setInspecting(true);
    try {
      const res = await api.post<typeof result>(`/websites/${website.id}/tech-onpage/robots-sitemap/inspect`, {
        test_path: testPath.trim() || '/',
        user_agent: userAgent,
      });
      if (res.success && res.data) {
        setResult(res.data);
        toast.success('Live robots.txt & XML Sitemap inspected!');
      } else {
        toast.error(res.error?.message || 'Inspection failed.');
      }
    } finally {
      setInspecting(false);
    }
  };

  return (
    <div className="space-y-6">
      <form onSubmit={handleInspect} className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4 text-xs">
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <Bot className="w-4 h-4 text-emerald-400" />
            Interactive Robots.txt Simulator &amp; XML Sitemap Validator
          </h3>
          <p className="text-xs text-zinc-400 mt-0.5">
            Test whether Googlebot, Bingbot, or AI crawlers (GPTBot) can access any URL path on {website.domain} and validate your live XML Sitemap.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
          <div className="md:col-span-6">
            <label className="block text-[11px] text-zinc-400 mb-1">URL Path to Simulate</label>
            <input
              value={testPath}
              onChange={(e) => setTestPath(e.target.value)}
              placeholder="/services/home-nursing or /wp-admin/"
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            />
          </div>
          <div className="md:col-span-3">
            <label className="block text-[11px] text-zinc-400 mb-1">Crawler User-Agent</label>
            <select
              value={userAgent}
              onChange={(e) => setUserAgent(e.target.value)}
              className="w-full px-3 py-2.5 rounded-xl bg-zinc-950 border border-zinc-700 text-zinc-100"
            >
              <option value="Googlebot">Googlebot</option>
              <option value="Googlebot-Image">Googlebot-Image</option>
              <option value="Bingbot">Bingbot</option>
              <option value="GPTBot">GPTBot (OpenAI)</option>
              <option value="*">All Bots (*)</option>
            </select>
          </div>
          <div className="md:col-span-3 flex items-end">
            <button
              type="submit"
              disabled={inspecting}
              className="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${inspecting ? 'animate-spin' : ''}`} />
              {inspecting ? 'Testing...' : 'Test Crawl Rules'}
            </button>
          </div>
        </div>
      </form>

      {result && (
        <div className="space-y-5 text-xs">
          {/* Simulation Verdict */}
          <div
            className={`p-4 rounded-2xl border flex items-center justify-between gap-3 ${
              result.simulation.allowed
                ? 'bg-emerald-950/20 border-emerald-500/40 text-emerald-300'
                : 'bg-rose-950/25 border-rose-500/40 text-rose-300'
            }`}
          >
            <div className="flex items-center gap-3">
              {result.simulation.allowed ? (
                <CheckCircle2 className="w-5 h-5 shrink-0" />
              ) : (
                <XCircle className="w-5 h-5 shrink-0" />
              )}
              <div>
                <div className="font-bold text-sm">
                  {result.simulation.user_agent} is {result.simulation.allowed ? 'ALLOWED' : 'BLOCKED'} on{' '}
                  <span className="font-mono">{result.simulation.tested_path}</span>
                </div>
                <div className="text-[11px] opacity-85 mt-0.5">Matched Rule: {result.simulation.matched_rule}</div>
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            {/* Live Robots.txt Card */}
            <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-3">
              <div className="flex items-center justify-between">
                <span className="font-bold text-zinc-100">Live robots.txt ({result.robots.http_status ?? 'N/A'})</span>
                <button
                  onClick={() => {
                    navigator.clipboard.writeText(result.robots.recommended_template);
                    toast.success('Recommended robots.txt template copied!');
                  }}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-[11px]"
                >
                  <Copy className="w-3 h-3" /> Copy Recommended Template
                </button>
              </div>
              <pre className="p-3 rounded-xl bg-black border border-zinc-800 text-[11px] font-mono text-zinc-300 overflow-x-auto max-h-64">
                {result.robots.raw_content || '# No live robots.txt found (HTTP ' + (result.robots.http_status ?? 'error') + ')'}
              </pre>
            </div>

            {/* Live XML Sitemap Card */}
            <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4 space-y-3">
              <div className="flex items-center justify-between">
                <span className="font-bold text-zinc-100 flex items-center gap-1.5">
                  <Globe className="w-4 h-4 text-sky-400" />
                  XML Sitemap Health
                </span>
                <span
                  className={`px-2 py-0.5 rounded text-[10px] font-bold uppercase ${
                    result.sitemap.valid ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400'
                  }`}
                >
                  {result.sitemap.valid ? 'Valid XML' : 'Missing / Invalid'}
                </span>
              </div>
              <div className="text-[11px] text-zinc-400 break-all">{result.sitemap.url}</div>
              <div className="grid grid-cols-2 gap-2">
                <div className="p-2.5 rounded-xl bg-zinc-950 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500">URLs Found</div>
                  <div className="text-base font-bold font-mono text-zinc-100">{result.sitemap.urls_count}</div>
                </div>
                <div className="p-2.5 rounded-xl bg-zinc-950 border border-zinc-800">
                  <div className="text-[10px] text-zinc-500">Child Sitemaps</div>
                  <div className="text-base font-bold font-mono text-zinc-100">{result.sitemap.child_sitemaps_count}</div>
                </div>
              </div>
              {result.sitemap.sample_urls.length > 0 && (
                <div className="space-y-1">
                  <div className="text-[10px] font-bold uppercase text-zinc-500">Sample Indexed Entries</div>
                  <div className="space-y-1 max-h-36 overflow-y-auto">
                    {result.sitemap.sample_urls.map((u, idx) => (
                      <div key={idx} className="font-mono text-[11px] text-sky-300 truncate">{u}</div>
                    ))}
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
