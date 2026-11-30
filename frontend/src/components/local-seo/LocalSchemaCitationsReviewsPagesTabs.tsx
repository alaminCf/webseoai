'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Building2,
  CheckCircle2,
  AlertTriangle,
  XCircle,
  Plus,
  Trash2,
  Copy,
  Check,
  RefreshCw,
  Code2,
  Star,
  MessageSquare,
  Sparkles,
  MapPin,
  FileText,
  ExternalLink,
  Save,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import {
  LiveLocalHtmlAudit,
  LocalBusinessProfile,
  LocalCitation,
  LocalLandingPage,
  LocalReview,
} from './types';

/* ============================================================================
 * SECTION 5: NAP CONSISTENCY & LOCAL CITATIONS MANAGER
 * ============================================================================ */
export function LocalCitationsTab({
  website,
  profile,
  onRefreshOverview,
}: {
  website: Website;
  profile: LocalBusinessProfile | null;
  onRefreshOverview: () => void;
}) {
  const toast = useToast();
  const [citations, setCitations] = useState<LocalCitation[]>([]);
  const [summary, setSummary] = useState<{
    total: number;
    listed: number;
    mismatch: number;
    missing: number;
    pending: number;
    nap_consistency_pct: number | null;
  } | null>(null);
  const [loading, setLoading] = useState(true);
  const [statusFilter, setStatusFilter] = useState<string>('');
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editDraft, setEditDraft] = useState<{
    status: string;
    listing_url: string;
    found_name: string;
    found_address: string;
    found_phone: string;
    notes: string;
  }>({
    status: 'listed',
    listing_url: '',
    found_name: '',
    found_address: '',
    found_phone: '',
    notes: '',
  });
  const [savingId, setSavingId] = useState<number | null>(null);

  // Add custom directory form
  const [newDirName, setNewDirName] = useState('');
  const [newDirUrl, setNewDirUrl] = useState('');
  const [newDirTier, setNewDirTier] = useState<'tier1' | 'tier2' | 'industry' | 'local'>('local');
  const [adding, setAdding] = useState(false);

  const loadCitations = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{
        summary: {
          total: number;
          listed: number;
          mismatch: number;
          missing: number;
          pending: number;
          nap_consistency_pct: number | null;
        };
        items: LocalCitation[];
      }>(`/websites/${website.id}/local-seo/citations`);
      if (res.success && res.data) {
        setCitations(res.data.items);
        setSummary(res.data.summary);
      }
    } finally {
      setLoading(false);
    }
  }, [website.id]);

  useEffect(() => {
    loadCitations();
  }, [loadCitations]);

  const startEditing = (c: LocalCitation) => {
    setEditingId(c.id);
    setEditDraft({
      status: c.status,
      listing_url: c.listing_url || '',
      found_name: c.found_name || profile?.business_name || '',
      found_address: c.found_address || profile?.street_address || '',
      found_phone: c.found_phone || profile?.phone || '',
      notes: c.notes || '',
    });
  };

  const handleSaveEdit = async (citationId: number) => {
    setSavingId(citationId);
    try {
      const res = await api.patch(`/websites/${website.id}/local-seo/citations/${citationId}`, {
        status: editDraft.status,
        listing_url: editDraft.listing_url.trim() || null,
        found_name: editDraft.found_name.trim() || null,
        found_address: editDraft.found_address.trim() || null,
        found_phone: editDraft.found_phone.trim() || null,
        notes: editDraft.notes.trim() || null,
      });
      if (res.success) {
        toast.success('Citation updated & NAP consistency recalculated.');
        setEditingId(null);
        await loadCitations();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Failed to update citation.');
      }
    } finally {
      setSavingId(null);
    }
  };

  const handleAddCitation = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newDirName.trim()) {
      toast.error('Enter a directory name.');
      return;
    }
    setAdding(true);
    try {
      const res = await api.post(`/websites/${website.id}/local-seo/citations`, {
        directory_name: newDirName.trim(),
        directory_url: newDirUrl.trim() || null,
        directory_tier: newDirTier,
        status: 'missing',
      });
      if (res.success) {
        toast.success(`Added ${newDirName.trim()} to citations tracker.`);
        setNewDirName('');
        setNewDirUrl('');
        await loadCitations();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Could not add citation.');
      }
    } finally {
      setAdding(false);
    }
  };

  const handleDelete = async (citationId: number) => {
    const res = await api.delete(`/websites/${website.id}/local-seo/citations/${citationId}`);
    if (res.success) {
      toast.info('Citation removed.');
      await loadCitations();
      onRefreshOverview();
    } else {
      toast.error(res.error?.message || 'Failed to delete citation.');
    }
  };

  const filtered = statusFilter ? citations.filter((c) => c.status === statusFilter) : citations;

  const statusBadge = (status: LocalCitation['status']) => {
    switch (status) {
      case 'listed':
        return 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30';
      case 'mismatch':
        return 'bg-rose-500/15 text-rose-400 border-rose-500/40';
      case 'pending':
        return 'bg-amber-500/15 text-amber-400 border-amber-500/30';
      default:
        return 'bg-zinc-800 text-zinc-400 border-zinc-700';
    }
  };

  return (
    <div className="space-y-6">
      {/* Canonical Master NAP Banner */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div className="space-y-1">
          <div className="text-[11px] font-bold uppercase tracking-wider text-emerald-400">
            Canonical Master NAP (Target Standard)
          </div>
          <div className="text-sm font-semibold text-zinc-100">
            {profile?.business_name || website.name}
          </div>
          <div className="text-xs text-zinc-400 flex flex-wrap gap-x-4 gap-y-1">
            <span>
              <strong className="text-zinc-300">Address:</strong>{' '}
              {[profile?.street_address, profile?.city, profile?.state_region, profile?.postal_code]
                .filter(Boolean)
                .join(', ') || 'Not set in Business Profile'}
            </span>
            <span>
              <strong className="text-zinc-300">Phone:</strong>{' '}
              {profile?.phone || 'Not set in Business Profile'}
            </span>
          </div>
        </div>
        <div className="flex items-center gap-3 shrink-0">
          <div className="px-4 py-2.5 rounded-xl bg-zinc-950 border border-zinc-800 text-center">
            <div className="text-[10px] uppercase tracking-wider text-zinc-400">NAP Consistency</div>
            <div
              className={`text-xl font-bold ${
                summary?.nap_consistency_pct !== null && summary?.nap_consistency_pct !== undefined
                  ? summary.nap_consistency_pct >= 85
                    ? 'text-emerald-400'
                    : summary.nap_consistency_pct >= 60
                      ? 'text-amber-400'
                      : 'text-rose-400'
                  : 'text-zinc-400'
              }`}
            >
              {summary?.nap_consistency_pct !== null && summary?.nap_consistency_pct !== undefined
                ? `${summary.nap_consistency_pct}%`
                : 'Not audited'}
            </div>
          </div>
          <div className="px-3.5 py-2.5 rounded-xl bg-zinc-950 border border-zinc-800 text-center">
            <div className="text-[10px] uppercase tracking-wider text-zinc-400">Listed / Mismatch</div>
            <div className="text-sm font-bold text-zinc-200">
              <span className="text-emerald-400">{summary?.listed ?? 0}</span> /{' '}
              <span className="text-rose-400">{summary?.mismatch ?? 0}</span>
            </div>
          </div>
        </div>
      </div>

      {/* Add Custom Directory Form */}
      <form
        onSubmit={handleAddCitation}
        className="bg-zinc-900/50 border border-zinc-800 rounded-2xl p-4 grid grid-cols-1 md:grid-cols-12 gap-3 items-end"
      >
        <div className="md:col-span-4">
          <label className="block text-[11px] font-medium text-zinc-400 mb-1">
            Add Custom Directory / Citation Source
          </label>
          <input
            type="text"
            value={newDirName}
            onChange={(e) => setNewDirName(e.target.value)}
            placeholder="e.g., Clutch, Healthgrades, Dhaka Yellow Pages"
            className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
          />
        </div>
        <div className="md:col-span-4">
          <label className="block text-[11px] font-medium text-zinc-400 mb-1">Directory Website (Optional)</label>
          <input
            type="url"
            value={newDirUrl}
            onChange={(e) => setNewDirUrl(e.target.value)}
            placeholder="https://directory.example.com"
            className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
          />
        </div>
        <div className="md:col-span-2">
          <label className="block text-[11px] font-medium text-zinc-400 mb-1">Tier</label>
          <select
            value={newDirTier}
            onChange={(e) => setNewDirTier(e.target.value as 'tier1' | 'tier2' | 'industry' | 'local')}
            className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
          >
            <option value="tier1">Tier 1 (Core)</option>
            <option value="tier2">Tier 2</option>
            <option value="industry">Industry Niche</option>
            <option value="local">Local / Country</option>
          </select>
        </div>
        <div className="md:col-span-2">
          <button
            type="submit"
            disabled={adding}
            className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 disabled:opacity-60 text-white rounded-xl transition"
          >
            <Plus className="w-3.5 h-3.5" />
            {adding ? 'Adding...' : 'Add Source'}
          </button>
        </div>
      </form>

      {/* Filter Bar */}
      <div className="flex flex-wrap items-center gap-2">
        {[
          { id: '', label: `All (${citations.length})` },
          { id: 'mismatch', label: `NAP Mismatch (${summary?.mismatch ?? 0})` },
          { id: 'missing', label: `Missing (${summary?.missing ?? 0})` },
          { id: 'listed', label: `Verified Listed (${summary?.listed ?? 0})` },
          { id: 'pending', label: `Pending (${summary?.pending ?? 0})` },
        ].map((tab) => (
          <button
            key={tab.id}
            onClick={() => setStatusFilter(tab.id)}
            className={`px-3 py-1.5 rounded-xl text-xs font-medium border transition ${
              statusFilter === tab.id
                ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/40'
                : 'bg-zinc-900/60 text-zinc-400 border-zinc-800 hover:text-zinc-200'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Citations List */}
      <div className="space-y-3">
        {loading ? (
          <div className="p-8 text-center text-xs text-zinc-500">Loading directory citations...</div>
        ) : filtered.length === 0 ? (
          <div className="p-8 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-2xl">
            No citations match this filter.
          </div>
        ) : (
          filtered.map((c) => {
            const isEditing = editingId === c.id;
            return (
              <div
                key={c.id}
                className="bg-zinc-900/60 border border-zinc-800 rounded-2xl p-4 space-y-3"
              >
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div className="flex items-center gap-2.5">
                    <Building2 className="w-4 h-4 text-emerald-400 shrink-0" />
                    <div>
                      <div className="text-sm font-semibold text-zinc-100 flex items-center gap-2">
                        <span>{c.directory_name}</span>
                        <span className="text-[10px] uppercase px-1.5 py-0.5 rounded bg-zinc-800 text-zinc-400 border border-zinc-700">
                          {c.directory_tier}
                        </span>
                        <span
                          className={`text-[10px] uppercase font-bold px-2 py-0.5 rounded border ${statusBadge(c.status)}`}
                        >
                          {c.status}
                        </span>
                        {c.nap_match_score !== null && (
                          <span className="text-[10px] font-mono text-zinc-400">
                            NAP Match: {c.nap_match_score}%
                          </span>
                        )}
                      </div>
                      <div className="text-[11px] text-zinc-400 flex items-center gap-3 mt-0.5">
                        {c.directory_url && (
                          <a
                            href={c.directory_url}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 hover:text-emerald-400 transition"
                          >
                            Directory Portal <ExternalLink className="w-3 h-3" />
                          </a>
                        )}
                        {c.listing_url && (
                          <a
                            href={c.listing_url}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 text-emerald-400 hover:underline"
                          >
                            Live Listing <ExternalLink className="w-3 h-3" />
                          </a>
                        )}
                      </div>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    <button
                      onClick={() => (isEditing ? setEditingId(null) : startEditing(c))}
                      className="px-3 py-1.5 text-xs font-medium rounded-xl bg-zinc-800 hover:bg-zinc-700 text-zinc-200 transition"
                    >
                      {isEditing ? 'Cancel' : 'Verify / Edit NAP'}
                    </button>
                    <button
                      onClick={() => handleDelete(c.id)}
                      title="Delete citation"
                      className="p-1.5 text-zinc-500 hover:text-rose-400 hover:bg-zinc-800 rounded-lg transition"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                    </button>
                  </div>
                </div>

                {/* Mismatch Alert */}
                {c.mismatch_fields && c.mismatch_fields.length > 0 && (
                  <div className="p-2.5 rounded-xl bg-rose-950/30 border border-rose-500/30 text-xs text-rose-300 flex items-center gap-2">
                    <AlertTriangle className="w-4 h-4 shrink-0 text-rose-400" />
                    <span>
                      NAP mismatch detected in:{' '}
                      <strong className="uppercase">{c.mismatch_fields.join(', ')}</strong>. Update
                      this directory listing to match your exact Master NAP.
                    </span>
                  </div>
                )}

                {isEditing && (
                  <div className="pt-2 border-t border-zinc-800 grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                    <div>
                      <label className="block text-[11px] text-zinc-400 mb-1">Status</label>
                      <select
                        value={editDraft.status}
                        onChange={(e) => setEditDraft({ ...editDraft, status: e.target.value })}
                        className="w-full px-3 py-2 bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
                      >
                        <option value="listed">Listed (Auto-checks NAP)</option>
                        <option value="missing">Missing</option>
                        <option value="pending">Pending Verification</option>
                        <option value="mismatch">Mismatch</option>
                      </select>
                    </div>
                    <div>
                      <label className="block text-[11px] text-zinc-400 mb-1">Live Listing URL</label>
                      <input
                        type="url"
                        value={editDraft.listing_url}
                        onChange={(e) => setEditDraft({ ...editDraft, listing_url: e.target.value })}
                        placeholder="https://..."
                        className="w-full px-3 py-2 bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
                      />
                    </div>
                    <div>
                      <label className="block text-[11px] text-zinc-400 mb-1">Name Found on Directory</label>
                      <input
                        type="text"
                        value={editDraft.found_name}
                        onChange={(e) => setEditDraft({ ...editDraft, found_name: e.target.value })}
                        className="w-full px-3 py-2 bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
                      />
                    </div>
                    <div>
                      <label className="block text-[11px] text-zinc-400 mb-1">Phone Found on Directory</label>
                      <input
                        type="text"
                        value={editDraft.found_phone}
                        onChange={(e) => setEditDraft({ ...editDraft, found_phone: e.target.value })}
                        className="w-full px-3 py-2 bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
                      />
                    </div>
                    <div className="md:col-span-2">
                      <label className="block text-[11px] text-zinc-400 mb-1">Address Found on Directory</label>
                      <input
                        type="text"
                        value={editDraft.found_address}
                        onChange={(e) => setEditDraft({ ...editDraft, found_address: e.target.value })}
                        className="w-full px-3 py-2 bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
                      />
                    </div>
                    <div className="md:col-span-2 flex justify-end">
                      <button
                        onClick={() => handleSaveEdit(c.id)}
                        disabled={savingId === c.id}
                        className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl transition"
                      >
                        <Save className="w-3.5 h-3.5" />
                        {savingId === c.id ? 'Checking NAP...' : 'Save & Run NAP Audit'}
                      </button>
                    </div>
                  </div>
                )}
              </div>
            );
          })
        )}
      </div>
    </div>
  );
}

/* ============================================================================
 * SECTION 6: LOCALBUSINESS JSON-LD SCHEMA GENERATOR & LIVE HOMEPAGE VALIDATOR
 * ============================================================================ */
export function LocalSchemaTab({
  website,
  onRefreshOverview,
}: {
  website: Website;
  onRefreshOverview: () => void;
}) {
  const toast = useToast();
  const [scriptTag, setScriptTag] = useState<string>('');
  const [liveAudit, setLiveAudit] = useState<LiveLocalHtmlAudit | null>(null);
  const [loading, setLoading] = useState(true);
  const [validating, setValidating] = useState(false);
  const [copied, setCopied] = useState(false);

  const loadSchema = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{
        script_tag: string;
        live_audit: LiveLocalHtmlAudit | null;
      }>(`/websites/${website.id}/local-seo/schema`);
      if (res.success && res.data) {
        setScriptTag(res.data.script_tag);
        setLiveAudit(res.data.live_audit);
      }
    } finally {
      setLoading(false);
    }
  }, [website.id]);

  useEffect(() => {
    loadSchema();
  }, [loadSchema]);

  const handleValidateLive = async () => {
    setValidating(true);
    try {
      const res = await api.post<{
        script_tag: string;
        live_audit: LiveLocalHtmlAudit | null;
      }>(`/websites/${website.id}/local-seo/schema/validate`);
      if (res.success && res.data) {
        setScriptTag(res.data.script_tag);
        setLiveAudit(res.data.live_audit);
        toast.success('Live homepage inspected for LocalBusiness JSON-LD & on-page local signals.');
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Live validation failed.');
      }
    } finally {
      setValidating(false);
    }
  };

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(scriptTag);
      setCopied(true);
      toast.success('JSON-LD script copied! Paste inside your website <head>.');
      setTimeout(() => setCopied(false), 2000);
    } catch {
      toast.error('Clipboard copy failed.');
    }
  };

  const signals = [
    { label: 'LocalBusiness JSON-LD Detected', ok: !!liveAudit?.has_local_business_schema },
    { label: 'Embedded Google Map Found', ok: !!liveAudit?.has_embedded_google_map },
    { label: 'Clickable tel: Link Present', ok: !!liveAudit?.has_tel_link },
    { label: 'Phone Visible in HTML', ok: !!liveAudit?.phone_visible_on_page },
    { label: 'Target City in Page Title', ok: !!liveAudit?.city_in_title },
    { label: 'Target City in H1 Heading', ok: !!liveAudit?.city_in_h1 },
  ];

  return (
    <div className="space-y-6">
      {/* Live Homepage Validator Card */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
              <Code2 className="w-4 h-4 text-emerald-400" />
              Live Homepage Local Signals & Schema Inspector
            </h3>
            <p className="text-xs text-zinc-400 mt-0.5">
              Inspects live HTML of <span className="font-mono text-zinc-300">{website.domain}</span> for
              Schema.org LocalBusiness markup, embedded Google Maps, tel: links, and geo-targeted Title/H1.
            </p>
          </div>
          <button
            onClick={handleValidateLive}
            disabled={validating}
            className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 disabled:opacity-60 text-white rounded-xl transition"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${validating ? 'animate-spin' : ''}`} />
            {validating ? 'Inspecting Live HTML...' : 'Re-Validate Live Homepage'}
          </button>
        </div>

        {liveAudit?.error && (
          <div className="p-3 rounded-xl bg-amber-950/30 border border-amber-500/30 text-xs text-amber-300">
            Live HTML notice: {liveAudit.error}
          </div>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
          {signals.map((sig) => (
            <div
              key={sig.label}
              className={`p-3 rounded-xl border text-xs flex items-center justify-between ${
                sig.ok
                  ? 'bg-emerald-950/20 border-emerald-500/30 text-emerald-300'
                  : 'bg-zinc-950/70 border-zinc-800 text-zinc-400'
              }`}
            >
              <span>{sig.label}</span>
              {sig.ok ? (
                <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0" />
              ) : (
                <XCircle className="w-4 h-4 text-rose-400 shrink-0" />
              )}
            </div>
          ))}
        </div>

        {liveAudit?.detected_schema_types && liveAudit.detected_schema_types.length > 0 && (
          <div className="text-xs text-zinc-400">
            Detected JSON-LD Types:{' '}
            <span className="font-mono text-emerald-400">
              {liveAudit.detected_schema_types.join(', ')}
            </span>
          </div>
        )}

        {liveAudit?.schema_missing_fields && liveAudit.schema_missing_fields.length > 0 && (
          <div className="p-3 rounded-xl bg-rose-950/25 border border-rose-500/30 text-xs text-rose-300">
            Missing recommended LocalBusiness fields on live site:{' '}
            <span className="font-mono font-semibold">{liveAudit.schema_missing_fields.join(', ')}</span>
          </div>
        )}
      </div>

      {/* Ready-to-Deploy JSON-LD Code Block */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 className="text-sm font-bold text-zinc-100">
              Production-Ready LocalBusiness JSON-LD Generator
            </h3>
            <p className="text-xs text-zinc-400 mt-0.5">
              Generated strictly from your verified Business Profile (aggregateRating is only included when
              verified real reviews exist — zero fabricated markup).
            </p>
          </div>
          <button
            onClick={handleCopy}
            disabled={!scriptTag}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold bg-zinc-800 hover:bg-zinc-700 text-zinc-100 rounded-xl transition"
          >
            {copied ? <Check className="w-3.5 h-3.5 text-emerald-400" /> : <Copy className="w-3.5 h-3.5" />}
            {copied ? 'Copied!' : 'Copy <script> Snippet'}
          </button>
        </div>

        {loading ? (
          <div className="p-6 text-center text-xs text-zinc-500">Generating JSON-LD...</div>
        ) : (
          <pre className="p-4 rounded-xl bg-black border border-zinc-800 text-[11px] font-mono text-emerald-300 overflow-x-auto leading-relaxed">
            {scriptTag}
          </pre>
        )}
      </div>
    </div>
  );
}

/* ============================================================================
 * SECTION 7: CUSTOMER REVIEWS INTELLIGENCE & AI REPLY STUDIO
 * ============================================================================ */
export function LocalReviewsTab({
  website,
  onRefreshOverview,
}: {
  website: Website;
  onRefreshOverview: () => void;
}) {
  const toast = useToast();
  const [reviews, setReviews] = useState<LocalReview[]>([]);
  const [summary, setSummary] = useState<{
    gbp_rating: number | null;
    gbp_review_count: number | null;
    logged_count: number;
    logged_avg_rating: number | null;
    pending_replies: number;
    positive_count: number;
    negative_count: number;
  } | null>(null);
  const [loading, setLoading] = useState(true);

  // New review form
  const [reviewerName, setReviewerName] = useState('');
  const [rating, setRating] = useState(5);
  const [source, setSource] = useState<'google' | 'facebook' | 'yelp' | 'trustpilot' | 'manual'>('google');
  const [reviewText, setReviewText] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const [generatingId, setGeneratingId] = useState<number | null>(null);
  const [replyDrafts, setReplyDrafts] = useState<Record<number, string>>({});

  const loadReviews = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{
        summary: {
          gbp_rating: number | null;
          gbp_review_count: number | null;
          logged_count: number;
          logged_avg_rating: number | null;
          pending_replies: number;
          positive_count: number;
          negative_count: number;
        };
        items: LocalReview[];
      }>(`/websites/${website.id}/local-seo/reviews`);
      if (res.success && res.data) {
        setReviews(res.data.items);
        setSummary(res.data.summary);
        const drafts: Record<number, string> = {};
        res.data.items.forEach((r) => {
          if (r.ai_suggested_reply) drafts[r.id] = r.ai_suggested_reply;
        });
        setReplyDrafts(drafts);
      }
    } finally {
      setLoading(false);
    }
  }, [website.id]);

  useEffect(() => {
    loadReviews();
  }, [loadReviews]);

  const handleAddReview = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!reviewerName.trim()) {
      toast.error('Enter reviewer name.');
      return;
    }
    setSubmitting(true);
    try {
      const res = await api.post(`/websites/${website.id}/local-seo/reviews`, {
        source,
        reviewer_name: reviewerName.trim(),
        rating,
        review_text: reviewText.trim() || null,
      });
      if (res.success) {
        toast.success('Customer review logged & sentiment analyzed.');
        setReviewerName('');
        setReviewText('');
        setRating(5);
        await loadReviews();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Could not log review.');
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleGenerateReply = async (reviewId: number) => {
    setGeneratingId(reviewId);
    try {
      const res = await api.post<LocalReview>(
        `/websites/${website.id}/local-seo/reviews/${reviewId}/ai-reply`
      );
      if (res.success && res.data) {
        toast.success('SEO-optimized owner reply drafted!');
        setReplyDrafts((prev) => ({ ...prev, [reviewId]: res.data!.ai_suggested_reply || '' }));
        await loadReviews();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Failed to draft AI reply.');
      }
    } finally {
      setGeneratingId(null);
    }
  };

  const handleMarkReplied = async (reviewId: number) => {
    const res = await api.patch(`/websites/${website.id}/local-seo/reviews/${reviewId}`, {
      reply_status: 'replied',
      ai_suggested_reply: replyDrafts[reviewId] || null,
    });
    if (res.success) {
      toast.success('Marked as replied.');
      await loadReviews();
      onRefreshOverview();
    } else {
      toast.error(res.error?.message || 'Update failed.');
    }
  };

  const handleDeleteReview = async (reviewId: number) => {
    const res = await api.delete(`/websites/${website.id}/local-seo/reviews/${reviewId}`);
    if (res.success) {
      toast.info('Review deleted.');
      await loadReviews();
      onRefreshOverview();
    }
  };

  return (
    <div className="space-y-6">
      {/* KPI Strip */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400">GBP Verified Rating</div>
          <div className="text-xl font-bold text-amber-400 mt-1 flex items-center gap-1.5">
            <Star className="w-4 h-4 fill-amber-400" />
            {summary?.gbp_rating !== null && summary?.gbp_rating !== undefined
              ? `${summary.gbp_rating} (${summary.gbp_review_count ?? 0})`
              : 'Data Unavailable'}
          </div>
        </div>
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400">Logged Reviews</div>
          <div className="text-xl font-bold text-zinc-100 mt-1">{summary?.logged_count ?? 0}</div>
        </div>
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400">Pending Owner Replies</div>
          <div className="text-xl font-bold text-rose-400 mt-1">{summary?.pending_replies ?? 0}</div>
        </div>
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400">Positive / Negative</div>
          <div className="text-xl font-bold text-zinc-100 mt-1">
            <span className="text-emerald-400">{summary?.positive_count ?? 0}</span> /{' '}
            <span className="text-rose-400">{summary?.negative_count ?? 0}</span>
          </div>
        </div>
      </div>

      {/* Add Customer Review Form */}
      <form
        onSubmit={handleAddReview}
        className="bg-zinc-900/60 border border-zinc-800 rounded-2xl p-5 space-y-3"
      >
        <div className="text-xs font-bold text-zinc-200 flex items-center gap-2">
          <MessageSquare className="w-4 h-4 text-emerald-400" />
          Log Customer Review to Analyze Sentiment & Draft Keyword-Rich Owner Reply
        </div>
        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
          <input
            type="text"
            value={reviewerName}
            onChange={(e) => setReviewerName(e.target.value)}
            placeholder="Reviewer Name"
            className="px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
          />
          <select
            value={source}
            onChange={(e) => setSource(e.target.value as 'google' | 'facebook' | 'yelp' | 'trustpilot' | 'manual')}
            className="px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
          >
            <option value="google">Google Business Profile</option>
            <option value="facebook">Facebook</option>
            <option value="yelp">Yelp</option>
            <option value="trustpilot">Trustpilot</option>
            <option value="manual">Other / Manual</option>
          </select>
          <select
            value={rating}
            onChange={(e) => setRating(Number(e.target.value))}
            className="px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100"
          >
            <option value={5}>5 Stars (Excellent)</option>
            <option value={4}>4 Stars (Good)</option>
            <option value={3}>3 Stars (Neutral)</option>
            <option value={2}>2 Stars (Poor)</option>
            <option value={1}>1 Star (Critical)</option>
          </select>
        </div>
        <textarea
          rows={2}
          value={reviewText}
          onChange={(e) => setReviewText(e.target.value)}
          placeholder="Paste the customer's review text here..."
          className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
        />
        <div className="flex justify-end">
          <button
            type="submit"
            disabled={submitting}
            className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl transition"
          >
            <Plus className="w-3.5 h-3.5" />
            {submitting ? 'Saving...' : 'Log Review'}
          </button>
        </div>
      </form>

      {/* Reviews List */}
      <div className="space-y-3">
        {loading ? (
          <div className="p-8 text-center text-xs text-zinc-500">Loading reviews...</div>
        ) : reviews.length === 0 ? (
          <div className="p-8 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-2xl">
            No customer reviews logged yet. Log a Google or Facebook review above to draft an AI-assisted local SEO reply.
          </div>
        ) : (
          reviews.map((rev) => (
            <div key={rev.id} className="bg-zinc-900/60 border border-zinc-800 rounded-2xl p-4 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2.5">
                  <span className="text-sm font-semibold text-zinc-100">{rev.reviewer_name}</span>
                  <span className="text-xs font-bold text-amber-400">
                    {'★'.repeat(rev.rating)}{'☆'.repeat(5 - rev.rating)}
                  </span>
                  <span className="text-[10px] uppercase px-2 py-0.5 rounded bg-zinc-800 text-zinc-400">
                    {rev.source}
                  </span>
                  <span
                    className={`text-[10px] uppercase font-semibold px-2 py-0.5 rounded ${
                      rev.sentiment === 'positive'
                        ? 'bg-emerald-500/15 text-emerald-400'
                        : rev.sentiment === 'negative'
                          ? 'bg-rose-500/15 text-rose-400'
                          : 'bg-zinc-800 text-zinc-400'
                    }`}
                  >
                    {rev.sentiment}
                  </span>
                </div>
                <div className="flex items-center gap-2">
                  <button
                    onClick={() => handleGenerateReply(rev.id)}
                    disabled={generatingId === rev.id}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/30 rounded-xl transition"
                  >
                    <Sparkles className="w-3.5 h-3.5" />
                    {generatingId === rev.id ? 'Drafting...' : 'Draft AI Reply'}
                  </button>
                  <button
                    onClick={() => handleDeleteReview(rev.id)}
                    className="p-1.5 text-zinc-500 hover:text-rose-400 hover:bg-zinc-800 rounded-lg transition"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>

              {rev.review_text && (
                <p className="text-xs text-zinc-300 leading-relaxed">&ldquo;{rev.review_text}&rdquo;</p>
              )}

              {rev.topics && rev.topics.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                  {rev.topics.map((t) => (
                    <span
                      key={t}
                      className="text-[10px] px-2 py-0.5 rounded-md bg-zinc-950 border border-zinc-800 text-zinc-400"
                    >
                      #{t}
                    </span>
                  ))}
                </div>
              )}

              {(replyDrafts[rev.id] !== undefined || rev.reply_status !== 'pending') && (
                <div className="pt-2 border-t border-zinc-800 space-y-2">
                  <div className="flex items-center justify-between">
                    <span className="text-[11px] font-semibold text-emerald-400">
                      Owner Reply ({rev.reply_status})
                    </span>
                    <div className="flex items-center gap-2">
                      <button
                        onClick={() => {
                          navigator.clipboard.writeText(replyDrafts[rev.id] || '');
                          toast.success('Reply copied to clipboard.');
                        }}
                        className="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] bg-zinc-800 hover:bg-zinc-700 text-zinc-200 rounded-lg"
                      >
                        <Copy className="w-3 h-3" /> Copy
                      </button>
                      {rev.reply_status !== 'replied' && (
                        <button
                          onClick={() => handleMarkReplied(rev.id)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg"
                        >
                          <CheckCircle2 className="w-3 h-3" /> Mark Replied
                        </button>
                      )}
                    </div>
                  </div>
                  <textarea
                    rows={3}
                    value={replyDrafts[rev.id] || ''}
                    onChange={(e) => setReplyDrafts((prev) => ({ ...prev, [rev.id]: e.target.value }))}
                    className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-200 focus:border-emerald-500/50 focus:outline-none"
                  />
                </div>
              )}
            </div>
          ))
        )}
      </div>
    </div>
  );
}

/* ============================================================================
 * SECTION 8: HYPER-LOCAL SERVICE × AREA LANDING PAGES PLANNER
 * ============================================================================ */
export function LocalLandingPagesTab({
  website,
  profile,
  onRefreshOverview,
  onNavigateToContent,
}: {
  website: Website;
  profile: LocalBusinessProfile | null;
  onRefreshOverview: () => void;
  onNavigateToContent?: () => void;
}) {
  const toast = useToast();
  const [servicesText, setServicesText] = useState((profile?.services_offered || []).join(', '));
  const [areasText, setAreasText] = useState((profile?.service_areas || []).join(', '));
  const [pages, setPages] = useState<LocalLandingPage[]>([]);
  const [loading, setLoading] = useState(true);
  const [generating, setGenerating] = useState(false);
  const [sendingId, setSendingId] = useState<number | null>(null);

  const loadPages = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{ items: LocalLandingPage[] }>(
        `/websites/${website.id}/local-seo/landing-pages`
      );
      if (res.success && res.data) {
        setPages(res.data.items);
      }
    } finally {
      setLoading(false);
    }
  }, [website.id]);

  useEffect(() => {
    loadPages();
  }, [loadPages]);

  useEffect(() => {
    if (profile) {
      if (!servicesText && profile.services_offered?.length) {
        setServicesText(profile.services_offered.join(', '));
      }
      if (!areasText && profile.service_areas?.length) {
        setAreasText(profile.service_areas.join(', '));
      }
    }
  }, [profile, servicesText, areasText]);

  const handleGenerate = async (e: React.FormEvent) => {
    e.preventDefault();
    setGenerating(true);
    try {
      const services = servicesText.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean);
      const areas = areasText.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean);
      const res = await api.post(`/websites/${website.id}/local-seo/landing-pages/generate`, {
        services,
        areas,
      });
      if (res.success) {
        toast.success('Hyper-local Service × Area landing page matrix generated & matched against crawled URLs!');
        await loadPages();
        onRefreshOverview();
      } else {
        toast.error(res.error?.message || 'Failed to generate landing page plan.');
      }
    } finally {
      setGenerating(false);
    }
  };

  const handleSendToStudio = async (pageId: number) => {
    setSendingId(pageId);
    try {
      const res = await api.post(
        `/websites/${website.id}/local-seo/landing-pages/${pageId}/send-content-studio`
      );
      if (res.success) {
        toast.success('Hyper-local SEO Content Brief created in Content Studio!');
        await loadPages();
        onNavigateToContent?.();
      } else {
        toast.error(res.error?.message || 'Failed to create Content Studio brief.');
      }
    } finally {
      setSendingId(null);
    }
  };

  return (
    <div className="space-y-6">
      {/* Matrix Generator Form */}
      <form
        onSubmit={handleGenerate}
        className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4"
      >
        <div>
          <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
            <MapPin className="w-4 h-4 text-emerald-400" />
            Hyper-Local Service × Neighborhood Landing Page Matrix
          </h3>
          <p className="text-xs text-zinc-400 mt-0.5">
            Automatically audits your crawled pages to detect which Service + Location pages are missing,
            then hands them off to Content Studio with local keyword targets & suggested URL slugs.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label className="block text-[11px] font-medium text-zinc-400 mb-1">
              Core Services (comma-separated, up to 8)
            </label>
            <input
              type="text"
              value={servicesText}
              onChange={(e) => setServicesText(e.target.value)}
              placeholder="e.g., Home Nursing, Physiotherapy, Elder Care"
              className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
            />
          </div>
          <div>
            <label className="block text-[11px] font-medium text-zinc-400 mb-1">
              Target Neighborhoods / Cities (comma-separated, up to 12)
            </label>
            <input
              type="text"
              value={areasText}
              onChange={(e) => setAreasText(e.target.value)}
              placeholder="e.g., Gulshan, Banani, Dhanmondi, Uttara"
              className="w-full px-3 py-2 text-xs bg-zinc-950 border border-zinc-800 rounded-xl text-zinc-100 focus:border-emerald-500/50 focus:outline-none"
            />
          </div>
        </div>

        <div className="flex justify-end">
          <button
            type="submit"
            disabled={generating}
            className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 disabled:opacity-60 text-white rounded-xl transition"
          >
            <Sparkles className="w-3.5 h-3.5" />
            {generating ? 'Auditing Coverage...' : 'Generate Local Page Matrix'}
          </button>
        </div>
      </form>

      {/* Matrix Table */}
      <div className="bg-zinc-900/60 border border-zinc-800 rounded-2xl overflow-hidden">
        {loading ? (
          <div className="p-8 text-center text-xs text-zinc-500">Loading local landing pages...</div>
        ) : pages.length === 0 ? (
          <div className="p-8 text-center text-xs text-zinc-500">
            No local landing pages planned yet. Enter your services & neighborhoods above to discover missing geo-pages.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-zinc-950/80 border-b border-zinc-800 text-[10px] uppercase tracking-wider text-zinc-400">
                <tr>
                  <th className="px-4 py-3">Target Keyword & Title</th>
                  <th className="px-4 py-3">Suggested Slug</th>
                  <th className="px-4 py-3">Coverage</th>
                  <th className="px-4 py-3 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-zinc-800/70">
                {pages.map((p) => (
                  <tr key={p.id} className="hover:bg-zinc-900/80">
                    <td className="px-4 py-3">
                      <div className="font-semibold text-zinc-100">{p.target_keyword}</div>
                      <div className="text-[11px] text-zinc-400 mt-0.5">{p.suggested_title}</div>
                      {p.local_angle_notes && (
                        <div className="text-[10px] text-zinc-500 mt-1">{p.local_angle_notes}</div>
                      )}
                    </td>
                    <td className="px-4 py-3 font-mono text-[11px] text-emerald-400">
                      {p.existing_page_url ? (
                        <a
                          href={p.existing_page_url}
                          target="_blank"
                          rel="noreferrer"
                          className="inline-flex items-center gap-1 hover:underline"
                        >
                          {p.suggested_slug} <ExternalLink className="w-3 h-3" />
                        </a>
                      ) : (
                        p.suggested_slug
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`text-[10px] font-bold uppercase px-2 py-0.5 rounded border ${
                          p.coverage_status === 'covered'
                            ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'
                            : p.coverage_status === 'weak'
                              ? 'bg-amber-500/15 text-amber-400 border-amber-500/30'
                              : 'bg-rose-500/15 text-rose-400 border-rose-500/40'
                        }`}
                      >
                        {p.coverage_status}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right">
                      {p.saved_brief_id ? (
                        <button
                          onClick={() => onNavigateToContent?.()}
                          className="inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 rounded-xl"
                        >
                          <CheckCircle2 className="w-3.5 h-3.5" /> In Content Studio
                        </button>
                      ) : (
                        <button
                          onClick={() => handleSendToStudio(p.id)}
                          disabled={sendingId === p.id}
                          className="inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold bg-zinc-800 hover:bg-emerald-600 text-zinc-100 rounded-xl transition"
                        >
                          <FileText className="w-3.5 h-3.5" />
                          {sendingId === p.id ? 'Creating Brief...' : 'Send to Content Studio'}
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}
