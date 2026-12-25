'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  X,
  Globe,
  Gauge,
  FileText,
  Activity,
  Building2,
  Crown,
  CheckCircle2,
  ExternalLink,
  RefreshCw,
  Clock,
  ShieldCheck,
  Sparkles,
  ArrowUpRight,
  Layers,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';

interface AdminUserInspectorModalProps {
  userId: number | null;
  onClose: () => void;
  onPlanChanged?: () => void;
  apiClient?: {
    get: typeof api.get;
    patch: typeof api.patch;
  };
}

const PLAN_OPTIONS = [
  { id: 'free', label: 'Free Plan ($0/mo)' },
  { id: 'starter', label: 'Starter Plan ($49/mo)' },
  { id: 'agency_pro', label: 'Agency Pro ($199/mo)' },
  { id: 'enterprise', label: 'Enterprise Agency ($599/mo)' },
  { id: 'agency_internal', label: 'Techboloy Internal (Unlimited)' },
];

function planBadgeClass(plan: string): string {
  switch (plan) {
    case 'free':
      return 'bg-zinc-800 text-zinc-300 border-zinc-700';
    case 'starter':
      return 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35';
    case 'agency_pro':
      return 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35';
    case 'enterprise':
      return 'bg-purple-500/15 text-purple-300 border-purple-500/35';
    case 'agency_internal':
      return 'bg-amber-500/15 text-amber-300 border-amber-500/35';
    default:
      return 'bg-zinc-800 text-zinc-300 border-zinc-700';
  }
}

function categoryBadgeClass(cat: string): string {
  switch (cat) {
    case 'websites':
      return 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30';
    case 'audits':
      return 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30';
    case 'speed':
      return 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30';
    case 'content':
      return 'bg-purple-500/15 text-purple-300 border-purple-500/30';
    case 'billing':
      return 'bg-amber-500/15 text-amber-300 border-amber-500/30';
    case 'auth':
      return 'bg-zinc-800 text-zinc-300 border-zinc-700';
    default:
      return 'bg-zinc-800 text-zinc-400 border-zinc-700';
  }
}

export function AdminUserInspectorModal({
  userId,
  onClose,
  onPlanChanged,
  apiClient,
}: AdminUserInspectorModalProps) {
  const client = apiClient || api;
  const toast = useToast();
  const [data, setData] = useState<any>(null);
  const [loading, setLoading] = useState(false);
  const [subTab, setSubTab] = useState<'timeline' | 'websites' | 'diagnostics' | 'content'>('timeline');
  const [selectedPlan, setSelectedPlan] = useState('free');
  const [planNote, setPlanNote] = useState('');
  const [savingPlan, setSavingPlan] = useState(false);

  const loadInspector = useCallback(async () => {
    if (!userId) return;
    setLoading(true);
    try {
      const res = await client.get<any>(`/admin/users/${userId}/activity`);
      if (res.success && res.data) {
        setData(res.data);
        setSelectedPlan(res.data.user?.primary_plan || 'free');
      } else {
        toast.error(res.error?.message || 'Could not load user activity history.');
      }
    } finally {
      setLoading(false);
    }
  }, [userId, toast]);

  useEffect(() => {
    if (userId) {
      setSubTab('timeline');
      setPlanNote('');
      loadInspector();
    } else {
      setData(null);
    }
  }, [userId, loadInspector]);

  const handleApplyPlan = async (orgId?: number, planOverride?: string) => {
    if (!userId) return;
    const planToApply = planOverride || selectedPlan;
    setSavingPlan(true);
    try {
      const res = await client.patch<any>(`/admin/users/${userId}/plan`, {
        billing_plan: planToApply,
        organization_id: orgId,
        note: planNote.trim() || undefined,
      });
      if (res.success) {
        toast.success(res.data?.message || 'User plan updated immediately!');
        setPlanNote('');
        await loadInspector();
        onPlanChanged?.();
      } else {
        toast.error(res.error?.message || 'Failed to update user plan.');
      }
    } finally {
      setSavingPlan(false);
    }
  };

  if (!userId) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-sm p-3 sm:p-6">
      <div className="bg-zinc-950 border border-zinc-800 rounded-2xl w-full max-w-5xl max-h-[92vh] flex flex-col shadow-2xl overflow-hidden">
        {/* Modal Header */}
        <div className="px-6 py-4 border-b border-zinc-800 bg-zinc-900/50 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            {data?.user?.avatar_url ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img
                src={data.user.avatar_url}
                alt={data.user.name}
                referrerPolicy="no-referrer"
                className="w-11 h-11 rounded-full object-cover border border-zinc-700 shrink-0"
              />
            ) : (
              <div className="w-11 h-11 rounded-full bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-sm font-extrabold text-emerald-300 shrink-0">
                {data?.user?.name?.charAt(0)?.toUpperCase() || 'U'}
              </div>
            )}
            <div className="min-w-0">
              <div className="flex items-center gap-2 flex-wrap">
                <h2 className="text-base font-extrabold text-zinc-100 truncate">
                  {data?.user?.name || 'Loading User Inspector...'}
                </h2>
                {data?.user?.primary_plan && (
                  <span
                    className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border ${planBadgeClass(
                      data.user.primary_plan
                    )}`}
                  >
                    {data.user.primary_plan_name || data.user.primary_plan}
                  </span>
                )}
                {data?.user?.is_super_admin && (
                  <span className="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-500/15 text-amber-300 border border-amber-500/30">
                    Super Admin
                  </span>
                )}
              </div>
              <div className="text-xs text-zinc-400 truncate mt-0.5">
                {data?.user?.email}
                {data?.user?.created_at && (
                  <span className="ml-2 text-zinc-400 font-mono">
                    • 1st Account Opened: {new Date(data.user.created_at).toLocaleString()}
                  </span>
                )}
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            <button
              type="button"
              onClick={loadInspector}
              disabled={loading}
              className="p-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-300"
              title="Refresh Inspector"
            >
              <RefreshCw className={`w-4 h-4 ${loading ? 'animate-spin text-emerald-400' : ''}`} />
            </button>
            <button
              type="button"
              onClick={onClose}
              className="p-2 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-300"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        </div>

        {/* Scrollable Body */}
        <div className="flex-1 overflow-y-auto p-6 space-y-6">
          {loading && !data ? (
            <div className="py-16 text-center text-xs text-zinc-400 space-y-3">
              <RefreshCw className="w-6 h-6 animate-spin text-emerald-400 mx-auto" />
              <div>Loading full user websites, audits, speed tests, and activity timeline...</div>
            </div>
          ) : data ? (
            <>
              {/* Account Registration & Login History Strip */}
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                <div className="p-3.5 rounded-xl bg-zinc-900/70 border border-emerald-500/30">
                  <div className="text-[10px] uppercase tracking-wider text-emerald-400 font-bold">
                    1st Account Opened
                  </div>
                  <div className="font-mono font-bold text-zinc-100 mt-1 text-[11px]">
                    {data.user?.first_signup_at || data.user?.created_at
                      ? new Date(data.user.first_signup_at || data.user.created_at).toLocaleString()
                      : '—'}
                  </div>
                </div>
                <div className="p-3.5 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] uppercase tracking-wider text-cyan-400 font-bold">
                    1st Login Recorded
                  </div>
                  <div className="font-mono font-bold text-zinc-100 mt-1 text-[11px]">
                    {data.user?.first_login_at
                      ? new Date(data.user.first_login_at).toLocaleString()
                      : '—'}
                  </div>
                  {data.user?.first_login_ip && (
                    <div className="text-[10px] font-mono text-zinc-500 mt-0.5">IP: {data.user.first_login_ip}</div>
                  )}
                </div>
                <div className="p-3.5 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] uppercase tracking-wider text-indigo-400 font-bold">
                    Last Login
                  </div>
                  <div className="font-mono font-bold text-zinc-100 mt-1 text-[11px]">
                    {data.user?.last_login_at
                      ? new Date(data.user.last_login_at).toLocaleString()
                      : '—'}
                  </div>
                  {data.user?.last_login_ip && (
                    <div className="text-[10px] font-mono text-zinc-500 mt-0.5">IP: {data.user.last_login_ip}</div>
                  )}
                </div>
                <div className="p-3.5 rounded-xl bg-zinc-900/70 border border-zinc-800">
                  <div className="text-[10px] uppercase tracking-wider text-zinc-400 font-bold">
                    Total Logins &amp; Auth
                  </div>
                  <div className="font-mono font-bold text-zinc-100 mt-1 text-xs">
                    {data.user?.total_logins ?? 1} login{(data.user?.total_logins ?? 1) === 1 ? '' : 's'} •{' '}
                    <span className="uppercase text-emerald-400">{data.user?.auth_provider || 'email'}</span>
                  </div>
                </div>
              </div>

              {/* 1-Click Admin Plan Upgrade Control Box */}
              <div className="p-4 rounded-2xl bg-gradient-to-r from-emerald-950/30 via-zinc-900/70 to-cyan-950/25 border border-emerald-500/30 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div className="space-y-0.5">
                  <div className="text-xs font-bold text-emerald-300 flex items-center gap-1.5">
                    <Crown className="w-4 h-4" />
                    1-Click Admin Plan Manager
                  </div>
                  <div className="text-[11px] text-zinc-400">
                    Instantly upgrade or downgrade this user&apos;s workspace plan — all feature gates &amp; quotas unlock immediately.
                  </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                  <select
                    value={selectedPlan}
                    onChange={(e) => setSelectedPlan(e.target.value)}
                    className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-700 text-xs font-semibold text-zinc-100 focus:outline-none focus:border-emerald-500"
                  >
                    {PLAN_OPTIONS.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.label}
                      </option>
                    ))}
                  </select>
                  <input
                    type="text"
                    value={planNote}
                    onChange={(e) => setPlanNote(e.target.value)}
                    placeholder="Optional note (e.g. bKash paid / VIP)"
                    className="px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-xs text-zinc-100 w-52 focus:outline-none focus:border-emerald-500"
                  />
                  <button
                    type="button"
                    disabled={savingPlan}
                    onClick={() => handleApplyPlan()}
                    className="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-zinc-950 text-xs font-extrabold transition disabled:opacity-50 inline-flex items-center gap-1.5"
                  >
                    <Sparkles className="w-3.5 h-3.5" />
                    {savingPlan ? 'Applying...' : 'Apply Plan'}
                  </button>
                </div>
              </div>

              {/* 6 Summary KPIs */}
              <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                {[
                  { label: 'Connected Sites', val: data.summary?.websites_count ?? 0, tone: 'text-cyan-400' },
                  { label: 'Site Audits', val: data.summary?.audits_count ?? 0, tone: 'text-indigo-400' },
                  { label: 'Speed Tests', val: data.summary?.speed_tests_count ?? 0, tone: 'text-emerald-400' },
                  { label: 'AI Blogs', val: data.summary?.articles_count ?? 0, tone: 'text-purple-400' },
                  { label: 'Published Live', val: data.summary?.published_articles_count ?? 0, tone: 'text-amber-300' },
                  {
                    label: 'AI Tokens',
                    val: `${Math.round((data.summary?.ai_tokens_used ?? 0) / 1000)}k`,
                    tone: 'text-zinc-100',
                  },
                ].map((kpi) => (
                  <div key={kpi.label} className="p-3.5 rounded-xl bg-zinc-900/70 border border-zinc-800">
                    <div className="text-[10px] uppercase tracking-wider text-zinc-400">{kpi.label}</div>
                    <div className={`text-xl font-extrabold font-mono mt-1 ${kpi.tone}`}>{kpi.val}</div>
                  </div>
                ))}
              </div>

              {/* Sub-Navigation */}
              <div className="flex flex-wrap items-center gap-2 border-b border-zinc-800 pb-2.5 text-xs">
                {[
                  { id: 'timeline', label: `Full Activity History (${data.timeline?.length ?? 0})`, icon: Activity },
                  { id: 'websites', label: `Connected Websites (${data.websites?.length ?? 0})`, icon: Globe },
                  {
                    id: 'diagnostics',
                    label: `Speed & Audits (${(data.speed_runs?.length ?? 0) + (data.audits?.length ?? 0)})`,
                    icon: Gauge,
                  },
                  {
                    id: 'content',
                    label: `AI Blogs & Workspaces (${data.articles?.length ?? 0})`,
                    icon: FileText,
                  },
                ].map((t) => {
                  const Icon = t.icon;
                  const active = subTab === t.id;
                  return (
                    <button
                      key={t.id}
                      type="button"
                      onClick={() => setSubTab(t.id as typeof subTab)}
                      className={`px-3 py-1.5 rounded-xl font-semibold inline-flex items-center gap-1.5 transition ${
                        active
                          ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30'
                          : 'text-zinc-400 hover:text-zinc-200 hover:bg-zinc-900'
                      }`}
                    >
                      <Icon className="w-3.5 h-3.5" />
                      <span>{t.label}</span>
                    </button>
                  );
                })}
              </div>

              {/* SUB-TAB 1: FULL ACTIVITY TIMELINE */}
              {subTab === 'timeline' && (
                <div className="space-y-2">
                  {(data.timeline || []).length === 0 ? (
                    <div className="p-10 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-xl">
                      No activity recorded for this user yet.
                    </div>
                  ) : (
                    (data.timeline || []).map((ev: any) => (
                      <div
                        key={ev.id}
                        className="p-3.5 rounded-xl bg-zinc-900/50 border border-zinc-800/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
                      >
                        <div className="flex items-start gap-2.5 min-w-0">
                          <span
                            className={`px-2 py-0.5 rounded-md text-[10px] font-bold uppercase border shrink-0 mt-0.5 ${categoryBadgeClass(
                              ev.category
                            )}`}
                          >
                            {ev.category}
                          </span>
                          <div className="min-w-0">
                            <div className="font-semibold text-zinc-100 flex items-center gap-2 flex-wrap">
                              <span>{ev.label}</span>
                              {ev.domain && (
                                <span className="px-2 py-0.5 rounded bg-zinc-950 border border-zinc-800 font-mono text-[10px] text-cyan-300">
                                  {ev.domain}
                                </span>
                              )}
                            </div>
                            <div className="text-[11px] text-zinc-400 mt-0.5 break-words">{ev.detail}</div>
                          </div>
                        </div>
                        <div className="text-[11px] font-mono text-zinc-500 shrink-0 flex items-center gap-1">
                          <Clock className="w-3 h-3" />
                          {ev.created_at ? new Date(ev.created_at).toLocaleString() : '—'}
                        </div>
                      </div>
                    ))
                  )}
                </div>
              )}

              {/* SUB-TAB 2: CONNECTED WEBSITES */}
              {subTab === 'websites' && (
                <div className="space-y-3">
                  {(data.websites || []).length === 0 ? (
                    <div className="p-10 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-xl">
                      This user has not connected any websites yet.
                    </div>
                  ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                      {(data.websites || []).map((w: any) => (
                        <div
                          key={w.id}
                          className="p-4 rounded-xl bg-zinc-900/60 border border-zinc-800 space-y-3 text-xs"
                        >
                          <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                              <a
                                href={w.target_url || `https://${w.domain}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="font-bold text-zinc-100 hover:text-emerald-400 inline-flex items-center gap-1 truncate"
                              >
                                <Globe className="w-3.5 h-3.5 text-cyan-400 shrink-0" />
                                <span className="truncate">{w.domain}</span>
                                <ExternalLink className="w-3 h-3 shrink-0" />
                              </a>
                              <div className="text-[11px] text-zinc-400 mt-0.5">
                                {w.name} • <span className="uppercase font-mono">{w.platform}</span>
                              </div>
                            </div>
                            <span className="px-2 py-1 rounded-lg bg-zinc-950 border border-zinc-800 font-mono font-bold text-emerald-400">
                              {w.health_score ?? '—'}/100
                            </span>
                          </div>

                          <div className="flex flex-wrap gap-1.5 text-[10px]">
                            <span
                              className={`px-2 py-0.5 rounded border font-semibold ${
                                w.verification_status === 'verified'
                                  ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                                  : 'bg-zinc-950 text-zinc-400 border-zinc-800'
                              }`}
                            >
                              {w.verification_status === 'verified' ? '✓ Verified' : 'Unverified'}
                            </span>
                            {w.gsc_connected && (
                              <span className="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-semibold">
                                GSC Connected
                              </span>
                            )}
                            {w.ga4_connected && (
                              <span className="px-2 py-0.5 rounded bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 font-semibold">
                                GA4 Live
                              </span>
                            )}
                            {w.cms_connected && (
                              <span className="px-2 py-0.5 rounded bg-purple-500/15 text-purple-300 border border-purple-500/30 font-semibold">
                                CMS / Admin Connected
                              </span>
                            )}
                          </div>

                          <div className="grid grid-cols-3 gap-2 pt-2 border-t border-zinc-800/80 text-center">
                            <div className="p-2 rounded-lg bg-zinc-950">
                              <div className="font-mono font-bold text-indigo-300">{w.audits_count}</div>
                              <div className="text-[10px] text-zinc-500">Audits</div>
                            </div>
                            <div className="p-2 rounded-lg bg-zinc-950">
                              <div className="font-mono font-bold text-emerald-300">{w.speed_tests_count}</div>
                              <div className="text-[10px] text-zinc-500">Speed Tests</div>
                            </div>
                            <div className="p-2 rounded-lg bg-zinc-950">
                              <div className="font-mono font-bold text-purple-300">{w.articles_count}</div>
                              <div className="text-[10px] text-zinc-500">AI Blogs</div>
                            </div>
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}

              {/* SUB-TAB 3: SPEED TESTS & SITE AUDITS */}
              {subTab === 'diagnostics' && (
                <div className="space-y-5">
                  <div className="space-y-2">
                    <h4 className="text-xs font-bold uppercase tracking-wider text-emerald-400 flex items-center gap-1.5">
                      <Gauge className="w-3.5 h-3.5" /> Website Speed Tests ({data.speed_runs?.length ?? 0})
                    </h4>
                    {(data.speed_runs || []).length === 0 ? (
                      <div className="p-6 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-xl">
                        No speed tests run yet.
                      </div>
                    ) : (
                      <div className="overflow-x-auto rounded-xl border border-zinc-800">
                        <table className="w-full text-left text-xs">
                          <thead className="bg-zinc-900/80 text-zinc-400 border-b border-zinc-800">
                            <tr>
                              <th className="px-3.5 py-2.5">Domain / URL</th>
                              <th className="px-3.5 py-2.5">Mobile</th>
                              <th className="px-3.5 py-2.5">Desktop</th>
                              <th className="px-3.5 py-2.5">Tasks</th>
                              <th className="px-3.5 py-2.5 text-right">Tested At</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-zinc-800/70">
                            {(data.speed_runs || []).map((r: any) => (
                              <tr key={r.id}>
                                <td className="px-3.5 py-2.5">
                                  <div className="font-semibold text-zinc-100">{r.domain}</div>
                                  <div className="text-[10px] text-zinc-500 font-mono truncate max-w-xs">{r.url}</div>
                                </td>
                                <td className="px-3.5 py-2.5 font-mono font-bold text-emerald-400">
                                  {r.mobile_score ?? '—'}/100
                                </td>
                                <td className="px-3.5 py-2.5 font-mono font-bold text-cyan-400">
                                  {r.desktop_score ?? '—'}/100
                                </td>
                                <td className="px-3.5 py-2.5 font-mono text-zinc-300">{r.issues_count ?? 0}</td>
                                <td className="px-3.5 py-2.5 text-right font-mono text-[11px] text-zinc-400">
                                  {r.tested_at ? new Date(r.tested_at).toLocaleString() : '—'}
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    )}
                  </div>

                  <div className="space-y-2">
                    <h4 className="text-xs font-bold uppercase tracking-wider text-indigo-400 flex items-center gap-1.5">
                      <Layers className="w-3.5 h-3.5" /> Technical Site Audits ({data.audits?.length ?? 0})
                    </h4>
                    {(data.audits || []).length === 0 ? (
                      <div className="p-6 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-xl">
                        No technical audits run yet.
                      </div>
                    ) : (
                      <div className="overflow-x-auto rounded-xl border border-zinc-800">
                        <table className="w-full text-left text-xs">
                          <thead className="bg-zinc-900/80 text-zinc-400 border-b border-zinc-800">
                            <tr>
                              <th className="px-3.5 py-2.5">Website</th>
                              <th className="px-3.5 py-2.5">Health</th>
                              <th className="px-3.5 py-2.5">Pages</th>
                              <th className="px-3.5 py-2.5">Critical / Warn</th>
                              <th className="px-3.5 py-2.5 text-right">Date</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-zinc-800/70">
                            {(data.audits || []).map((a: any) => (
                              <tr key={a.id}>
                                <td className="px-3.5 py-2.5 font-semibold text-zinc-100">{a.domain || 'Website'}</td>
                                <td className="px-3.5 py-2.5 font-mono font-bold text-emerald-400">
                                  {a.overall_score}/100
                                </td>
                                <td className="px-3.5 py-2.5 font-mono text-zinc-300">{a.pages_analyzed}</td>
                                <td className="px-3.5 py-2.5 font-mono">
                                  <span className="text-rose-400 font-bold">{a.critical_count}</span> /{' '}
                                  <span className="text-amber-400">{a.warning_count}</span>
                                </td>
                                <td className="px-3.5 py-2.5 text-right font-mono text-[11px] text-zinc-400">
                                  {a.created_at ? new Date(a.created_at).toLocaleString() : '—'}
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    )}
                  </div>
                </div>
              )}

              {/* SUB-TAB 4: AI BLOGS & WORKSPACES */}
              {subTab === 'content' && (
                <div className="space-y-5">
                  <div className="space-y-2">
                    <h4 className="text-xs font-bold uppercase tracking-wider text-purple-400 flex items-center gap-1.5">
                      <FileText className="w-3.5 h-3.5" /> AI Blog Articles ({data.articles?.length ?? 0})
                    </h4>
                    {(data.articles || []).length === 0 ? (
                      <div className="p-6 text-center text-xs text-zinc-500 bg-zinc-900/40 border border-zinc-800 rounded-xl">
                        No AI blog articles created yet.
                      </div>
                    ) : (
                      <div className="space-y-2">
                        {(data.articles || []).map((art: any) => (
                          <div
                            key={art.id}
                            className="p-3.5 rounded-xl bg-zinc-900/50 border border-zinc-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
                          >
                            <div className="min-w-0">
                              <div className="font-semibold text-zinc-100 flex items-center gap-2 flex-wrap">
                                <span>{art.title}</span>
                                <span
                                  className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border ${
                                    art.status === 'published'
                                      ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                                      : 'bg-zinc-800 text-zinc-300 border-zinc-700'
                                  }`}
                                >
                                  {art.status}
                                </span>
                              </div>
                              <div className="text-[11px] text-zinc-400 mt-0.5">
                                {art.domain} • Keyword: <span className="text-cyan-300">{art.target_keyword || '—'}</span> •{' '}
                                {art.word_count || 0} words
                              </div>
                            </div>
                            <div className="flex items-center gap-2 shrink-0">
                              {art.published_url && (
                                <a
                                  href={art.published_url}
                                  target="_blank"
                                  rel="noopener noreferrer"
                                  className="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 text-[11px] font-semibold inline-flex items-center gap-1"
                                >
                                  Live Post <ArrowUpRight className="w-3 h-3" />
                                </a>
                              )}
                              <span className="text-[11px] font-mono text-zinc-500">
                                {art.created_at ? new Date(art.created_at).toLocaleDateString() : ''}
                              </span>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>

                  {/* User Workspaces with Per-Workspace Plan Switcher */}
                  <div className="space-y-2">
                    <h4 className="text-xs font-bold uppercase tracking-wider text-cyan-400 flex items-center gap-1.5">
                      <Building2 className="w-3.5 h-3.5" /> Workspaces ({data.workspaces?.length ?? 0})
                    </h4>
                    <div className="space-y-2">
                      {(data.workspaces || []).map((ws: any) => (
                        <div
                          key={ws.id}
                          className="p-3.5 rounded-xl bg-zinc-900/50 border border-zinc-800 flex flex-wrap items-center justify-between gap-3 text-xs"
                        >
                          <div>
                            <div className="font-semibold text-zinc-100 flex items-center gap-2">
                              <span>{ws.name}</span>
                              <span className="text-[10px] uppercase font-mono px-1.5 py-0.5 rounded bg-zinc-950 border border-zinc-800 text-zinc-400">
                                {ws.role}
                              </span>
                            </div>
                            <div className="text-[11px] text-zinc-400 mt-0.5 font-mono">
                              {ws.websites_count} sites • {ws.members_count} members
                            </div>
                          </div>
                          <select
                            value={ws.effective_plan_id}
                            disabled={savingPlan}
                            onChange={(e) => handleApplyPlan(ws.id, e.target.value)}
                            className="px-2.5 py-1.5 rounded-lg bg-zinc-950 border border-zinc-700 text-xs font-mono text-zinc-100"
                          >
                            {PLAN_OPTIONS.map((p) => (
                              <option key={p.id} value={p.id}>
                                {p.label}
                              </option>
                            ))}
                          </select>
                        </div>
                      ))}
                    </div>
                  </div>
                </div>
              )}
            </>
          ) : null}
        </div>
      </div>
    </div>
  );
}
