'use client';

import React, { useState, useEffect } from 'react';
import {
  MapPin,
  Target,
  CheckCircle2,
  AlertTriangle,
  RefreshCw,
  Save,
  Star,
  Sparkles,
  CheckSquare,
  Building2,
  Globe,
  ShieldCheck,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { Website } from '@/types';
import { COUNTRIES } from '../keywords/types';
import {
  LocalBusinessProfile,
  LocalSeoOverviewData,
  SEVERITY_STYLES,
} from './types';

/* ============================================================================
 * SECTION 1: LOCAL SEO OVERVIEW & HEALTH DASHBOARD
 * ============================================================================ */
export function LocalOverviewTab({
  website,
  overview,
  loading,
  onSwitchTab,
  onRefresh,
  onNavigateToActionPlan,
}: {
  website: Website;
  overview: LocalSeoOverviewData | null;
  loading: boolean;
  onSwitchTab: (tab: string) => void;
  onRefresh: () => void;
  onNavigateToActionPlan?: () => void;
}) {
  const toast = useToast();
  const [pushingId, setPushingId] = useState<number | null>(null);
  const m = overview?.metrics;

  const handlePushGap = async (gapId: number) => {
    setPushingId(gapId);
    try {
      const res = await api.post(`/websites/${website.id}/local-seo/gaps/${gapId}/push-action-plan`);
      if (res.success) {
        toast.success('Local SEO Gap & Step-by-Step Fix added to SEO Action Plan!');
        onRefresh();
        onNavigateToActionPlan?.();
      } else {
        toast.error(res.error?.message || 'Could not add gap to Action Plan.');
      }
    } finally {
      setPushingId(null);
    }
  };

  return (
    <div className="space-y-6">
      {/* Hero Banner */}
      <div className="rounded-2xl bg-gradient-to-br from-emerald-950/60 via-zinc-900 to-zinc-950 border border-emerald-500/25 p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-400 uppercase tracking-wider mb-1">
            <MapPin className="w-3.5 h-3.5" />
            Local SEO &amp; Competitor Map Pack Intelligence
          </div>
          <h2 className="text-xl font-bold text-zinc-100">
            Outrank Local Competitors in Google Maps 3-Pack &amp; Neighborhood Searches
          </h2>
          <p className="text-xs text-zinc-400 mt-1 max-w-2xl">
            Benchmark against live Google Maps rivals, pinpoint exact Local SEO gaps (reviews, categories, NAP citations, LocalBusiness schema, service-area pages), and push step-by-step fix plans directly to your SEO Action Plan.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2 shrink-0">
          <button
            onClick={onRefresh}
            disabled={loading}
            className="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-700 text-xs font-medium text-zinc-200"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          <button
            onClick={() => onSwitchTab('competitor_gaps')}
            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-lg shadow-emerald-950/40 transition"
          >
            <Target className="w-4 h-4" />
            Run Competitor Local Gap Analysis
          </button>
        </div>
      </div>

      {/* Real Persisted Local SEO KPI Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400 font-medium">Local SEO Health Score</div>
          <div className="text-2xl font-bold text-emerald-400 mt-1">
            {m?.local_health_score !== null && m?.local_health_score !== undefined ? `${m.local_health_score}%` : '—'}
          </div>
          <div className="text-[11px] text-zinc-500 mt-1">
            15-point GBP, Schema &amp; NAP Audit
          </div>
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400 font-medium">Competitor Local Gaps</div>
          <div className="text-2xl font-bold text-rose-400 mt-1">{m?.open_gaps_count ?? 0}</div>
          <div className="text-[11px] text-zinc-400 mt-1">
            {m?.critical_gaps_count ?? 0} critical • {m?.gaps_in_action_plan ?? 0} in Action Plan
          </div>
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400 font-medium">Google Business Rating</div>
          <div className="text-2xl font-bold text-amber-400 mt-1 flex items-center gap-1.5">
            {m?.gbp_rating !== null && m?.gbp_rating !== undefined ? (
              <>
                <Star className="w-5 h-5 fill-amber-400 text-amber-400" />
                {m.gbp_rating}
              </>
            ) : (
              <span className="text-sm font-medium text-zinc-500">Not Synced</span>
            )}
          </div>
          <div className="text-[11px] text-zinc-400 mt-1">
            {m?.gbp_review_count !== null && m?.gbp_review_count !== undefined
              ? `${m.gbp_review_count} verified Google reviews`
              : 'Sync GBP in Business Profile'}
          </div>
        </div>

        <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-4">
          <div className="text-[11px] text-zinc-400 font-medium">NAP &amp; Map Pack SoLV</div>
          <div className="text-2xl font-bold text-sky-400 mt-1">
            {m?.latest_solv_pct !== null && m?.latest_solv_pct !== undefined
              ? `${m.latest_solv_pct}% SoLV`
              : m?.nap_consistency_pct !== null && m?.nap_consistency_pct !== undefined
              ? `${m.nap_consistency_pct}% NAP`
              : 'Ready'}
          </div>
          <div className="text-[11px] text-zinc-400 mt-1">
            {m?.citations_listed ?? 0}/{m?.citations_total ?? 0} citations • {m?.local_pages_missing ?? 0} area pages missing
          </div>
        </div>
      </div>

      {/* Top Detected Local Gaps Ready for Action Plan */}
      <div className="bg-zinc-900/60 border border-zinc-800 rounded-2xl overflow-hidden">
        <div className="px-5 py-3.5 border-b border-zinc-800 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-zinc-100">Priority Competitor Local SEO Gaps</h3>
            <p className="text-[11px] text-zinc-400">Detected gaps with ready-to-execute fixes — push directly to SEO Action Plan</p>
          </div>
          <button
            onClick={() => onSwitchTab('competitor_gaps')}
            className="text-xs font-semibold text-emerald-400 hover:underline"
          >
            Open Full Gap Workbench →
          </button>
        </div>

        {!overview?.top_gaps?.length ? (
          <div className="p-8 text-center text-xs text-zinc-400 space-y-2">
            <p>No competitor local SEO gaps analyzed yet.</p>
            <button
              onClick={() => onSwitchTab('competitor_gaps')}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold"
            >
              <Target className="w-3.5 h-3.5" /> Analyze Local Competitors &amp; Find Gaps
            </button>
          </div>
        ) : (
          <div className="divide-y divide-zinc-800/70">
            {overview.top_gaps.map((gap) => (
              <div key={gap.id} className="p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div className="space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border ${SEVERITY_STYLES[gap.severity]}`}>
                      {gap.severity}
                    </span>
                    <span className="px-1.5 py-0.5 rounded bg-zinc-800 text-[10px] font-bold text-zinc-200">{gap.priority}</span>
                    <span className="text-sm font-bold text-zinc-100">{gap.title}</span>
                  </div>
                  <p className="text-xs text-zinc-400">{gap.how_to_solve}</p>
                </div>
                <button
                  onClick={() => handlePushGap(gap.id)}
                  disabled={pushingId === gap.id}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold shrink-0"
                >
                  <CheckSquare className="w-3.5 h-3.5" />
                  {gap.saved_recommendation_id ? 'In Action Plan ✓' : 'Push to Action Plan'}
                </button>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}

/* ============================================================================
 * SECTION 2: BUSINESS PROFILE & 15-POINT GBP AUDIT
 * ============================================================================ */
export function LocalBusinessProfileTab({
  website,
  profile,
  schemaSubtypes,
  onUpdated,
}: {
  website: Website;
  profile: LocalBusinessProfile | null;
  schemaSubtypes: string[];
  onUpdated: () => void;
}) {
  const toast = useToast();
  const [businessName, setBusinessName] = useState(profile?.business_name || website.name);
  const [schemaType, setSchemaType] = useState(profile?.schema_type || 'LocalBusiness');
  const [primaryCategory, setPrimaryCategory] = useState(profile?.primary_category || '');
  const [secondaryCategoriesText, setSecondaryCategoriesText] = useState((profile?.secondary_categories || []).join(', '));
  const [streetAddress, setStreetAddress] = useState(profile?.street_address || '');
  const [city, setCity] = useState(profile?.city || '');
  const [stateRegion, setStateRegion] = useState(profile?.state_region || '');
  const [postalCode, setPostalCode] = useState(profile?.postal_code || '');
  const [country, setCountry] = useState(profile?.country || website.target_country || 'US');
  const [phone, setPhone] = useState(profile?.phone || '');
  const [email, setEmail] = useState(profile?.email || '');
  const [websiteUrl, setWebsiteUrl] = useState(profile?.website_url || website.target_url || `https://${website.domain}`);
  const [latitude, setLatitude] = useState(profile?.latitude?.toString() || '');
  const [longitude, setLongitude] = useState(profile?.longitude?.toString() || '');
  const [serviceAreasText, setServiceAreasText] = useState((profile?.service_areas || []).join(', '));
  const [servicesText, setServicesText] = useState((profile?.services_offered || []).join(', '));
  const [priceRange, setPriceRange] = useState(profile?.price_range || '$$');
  const [gbpMapsUrl, setGbpMapsUrl] = useState(profile?.gbp_maps_url || '');
  const [sameAsText, setSameAsText] = useState((profile?.same_as_urls || []).join('\n'));
  const [description, setDescription] = useState(profile?.description || '');

  const [saving, setSaving] = useState(false);
  const [syncingGbp, setSyncingGbp] = useState(false);
  const [auditingSite, setAuditingSite] = useState(false);

  useEffect(() => {
    if (!profile) return;
    setBusinessName(profile.business_name || website.name);
    setSchemaType(profile.schema_type || 'LocalBusiness');
    setPrimaryCategory(profile.primary_category || '');
    setSecondaryCategoriesText((profile.secondary_categories || []).join(', '));
    setStreetAddress(profile.street_address || '');
    setCity(profile.city || '');
    setStateRegion(profile.state_region || '');
    setPostalCode(profile.postal_code || '');
    setCountry(profile.country || website.target_country || 'US');
    setPhone(profile.phone || '');
    setEmail(profile.email || '');
    setWebsiteUrl(profile.website_url || website.target_url || `https://${website.domain}`);
    setLatitude(profile.latitude !== null ? String(profile.latitude) : '');
    setLongitude(profile.longitude !== null ? String(profile.longitude) : '');
    setServiceAreasText((profile.service_areas || []).join(', '));
    setServicesText((profile.services_offered || []).join(', '));
    setPriceRange(profile.price_range || '$$');
    setGbpMapsUrl(profile.gbp_maps_url || '');
    setSameAsText((profile.same_as_urls || []).join('\n'));
    setDescription(profile.description || '');
  }, [profile, website]);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const res = await api.put(`/websites/${website.id}/local-seo/profile`, {
        business_name: businessName.trim(),
        schema_type: schemaType,
        primary_category: primaryCategory.trim() || null,
        secondary_categories: secondaryCategoriesText.split(',').map((s) => s.trim()).filter(Boolean),
        street_address: streetAddress.trim() || null,
        city: city.trim() || null,
        state_region: stateRegion.trim() || null,
        postal_code: postalCode.trim() || null,
        country,
        phone: phone.trim() || null,
        email: email.trim() || null,
        website_url: websiteUrl.trim() || null,
        latitude: latitude !== '' ? Number(latitude) : null,
        longitude: longitude !== '' ? Number(longitude) : null,
        service_areas: serviceAreasText.split(',').map((s) => s.trim()).filter(Boolean),
        services_offered: servicesText.split(',').map((s) => s.trim()).filter(Boolean),
        price_range: priceRange.trim() || null,
        gbp_maps_url: gbpMapsUrl.trim() || null,
        same_as_urls: sameAsText.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean),
        description: description.trim() || null,
      });

      if (res.success) {
        toast.success('Local Business Profile saved & 15-point audit updated.');
        onUpdated();
      } else {
        toast.error(res.error?.message || 'Failed to save profile.');
      }
    } finally {
      setSaving(false);
    }
  };

  const handleSyncGbp = async () => {
    setSyncingGbp(true);
    try {
      const res = await api.post<{ synced: boolean; message?: string; error?: string }>(
        `/websites/${website.id}/local-seo/profile/sync-gbp`
      );
      if (res.success && res.data?.synced) {
        toast.success('Synced verified Google Business Profile rating, reviews, address & coordinates!');
        onUpdated();
      } else {
        toast.info(res.data?.message || res.data?.error || res.error?.message || 'Could not auto-match GBP listing.');
      }
    } finally {
      setSyncingGbp(false);
    }
  };

  const handleRunLiveAudit = async () => {
    setAuditingSite(true);
    try {
      const res = await api.post(`/websites/${website.id}/local-seo/profile/audit`, {});
      if (res.success) {
        toast.success('Live homepage Local SEO & Schema audit completed.');
        onUpdated();
      } else {
        toast.error(res.error?.message || 'Live audit failed.');
      }
    } finally {
      setAuditingSite(false);
    }
  };

  const checks = profile?.audit_checklist || [];
  const passedCount = checks.filter((c) => c.passed).length;

  return (
    <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
      {/* Canonical NAP & Entity Form */}
      <form onSubmit={handleSave} className="lg:col-span-2 bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-zinc-100 flex items-center gap-2">
              <Building2 className="w-4 h-4 text-emerald-400" /> Canonical Local Business Profile (NAP &amp; GBP)
            </h3>
            <p className="text-[11px] text-zinc-400">Source of truth for Citations, LocalBusiness JSON-LD Schema, and Competitor Gap Benchmarks.</p>
          </div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={handleSyncGbp}
              disabled={syncingGbp}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-sky-600/20 hover:bg-sky-600/30 border border-sky-500/40 text-sky-300 text-xs font-semibold"
            >
              <Globe className={`w-3.5 h-3.5 ${syncingGbp ? 'animate-spin' : ''}`} />
              {syncingGbp ? 'Syncing GBP...' : 'Auto-Sync from Google Maps'}
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Official Business Name *</label>
            <input value={businessName} onChange={(e) => setBusinessName(e.target.value)} required className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Schema.org Business Subtype</label>
            <select value={schemaType} onChange={(e) => setSchemaType(e.target.value)} className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100">
              {(schemaSubtypes.length ? schemaSubtypes : ['LocalBusiness']).map((t) => (
                <option key={t} value={t}>{t}</option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Primary GBP Category</label>
            <input value={primaryCategory} onChange={(e) => setPrimaryCategory(e.target.value)} placeholder="e.g. Home Health Care Service, Dental Clinic" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Secondary GBP Categories (comma separated)</label>
            <input value={secondaryCategoriesText} onChange={(e) => setSecondaryCategoriesText(e.target.value)} placeholder="e.g. Nursing Agency, Aged Care" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Street Address</label>
            <input value={streetAddress} onChange={(e) => setStreetAddress(e.target.value)} placeholder="House 12, Road 4, Gulshan 1" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">City</label>
            <input value={city} onChange={(e) => setCity(e.target.value)} placeholder="Dhaka" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">State / Division / Region</label>
            <input value={stateRegion} onChange={(e) => setStateRegion(e.target.value)} placeholder="Dhaka Division" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Postal Code</label>
            <input value={postalCode} onChange={(e) => setPostalCode(e.target.value)} placeholder="1212" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Country</label>
            <select value={country} onChange={(e) => setCountry(e.target.value)} className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100">
              {COUNTRIES.map((c) => <option key={c.code} value={c.code}>{c.label}</option>)}
            </select>
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Local Phone Number</label>
            <input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+880 17XX-XXXXXX" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Business Email</label>
            <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="contact@domain.com" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Latitude (GeoCoordinates)</label>
            <input type="number" step="any" value={latitude} onChange={(e) => setLatitude(e.target.value)} placeholder="23.7925" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Longitude (GeoCoordinates)</label>
            <input type="number" step="any" value={longitude} onChange={(e) => setLongitude(e.target.value)} placeholder="90.4078" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Target Service Areas / Neighborhoods (comma separated)</label>
            <input value={serviceAreasText} onChange={(e) => setServiceAreasText(e.target.value)} placeholder="Gulshan, Banani, Dhanmondi, Uttara, Mirpur, Bashundhara" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Core Local Services Offered (comma separated)</label>
            <input value={servicesText} onChange={(e) => setServicesText(e.target.value)} placeholder="Home Nursing Care, Elderly Care, Physiotherapy at Home, Baby Care" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Google Maps / GBP URL</label>
            <input value={gbpMapsUrl} onChange={(e) => setGbpMapsUrl(e.target.value)} placeholder="https://www.google.com/maps?cid=..." className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div>
            <label className="block text-[11px] text-zinc-400 mb-1">Price Range</label>
            <select value={priceRange} onChange={(e) => setPriceRange(e.target.value)} className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100">
              <option value="$">$ (Budget)</option>
              <option value="$$">$$ (Moderate)</option>
              <option value="$$$">$$$ (Premium)</option>
              <option value="$$$$">$$$$ (Luxury)</option>
            </select>
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Social &amp; Directory Profile URLs (`sameAs`, one per line)</label>
            <textarea rows={2} value={sameAsText} onChange={(e) => setSameAsText(e.target.value)} placeholder="https://facebook.com/yourpage&#10;https://linkedin.com/company/yourcompany" className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
          <div className="md:col-span-2">
            <label className="block text-[11px] text-zinc-400 mb-1">Local Business Description</label>
            <textarea rows={2} value={description} onChange={(e) => setDescription(e.target.value)} className="w-full px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800 text-zinc-100" />
          </div>
        </div>

        <div className="flex justify-end gap-2 pt-2">
          <button
            type="button"
            onClick={handleRunLiveAudit}
            disabled={auditingSite}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-xs font-semibold text-zinc-200"
          >
            <ShieldCheck className="w-3.5 h-3.5 text-emerald-400" />
            {auditingSite ? 'Auditing Site...' : 'Run Live Homepage Local Audit'}
          </button>
          <button
            type="submit"
            disabled={saving}
            className="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
          >
            <Save className="w-3.5 h-3.5" />
            {saving ? 'Saving...' : 'Save Business Profile'}
          </button>
        </div>
      </form>

      {/* 15-Point GBP & Local Completeness Audit Checklist */}
      <div className="bg-zinc-900/70 border border-zinc-800 rounded-2xl p-5 space-y-3 h-fit">
        <div className="flex items-center justify-between">
          <div>
            <h4 className="text-xs font-bold text-zinc-100 uppercase">15-Point Local SEO Audit</h4>
            <p className="text-[11px] text-zinc-400">{passedCount}/{checks.length} checks passed</p>
          </div>
          <span className="text-lg font-bold text-emerald-400">{profile?.local_health_score ?? 0}%</span>
        </div>

        <div className="space-y-2 max-h-[620px] overflow-y-auto pr-1">
          {checks.map((c) => (
            <div key={c.key} className={`p-2.5 rounded-xl border text-xs ${c.passed ? 'bg-emerald-500/5 border-emerald-500/20' : 'bg-zinc-950/70 border-zinc-800'}`}>
              <div className="flex items-start gap-2">
                {c.passed ? (
                  <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
                ) : (
                  <AlertTriangle className="w-4 h-4 text-amber-400 shrink-0 mt-0.5" />
                )}
                <div>
                  <div className={`font-semibold ${c.passed ? 'text-zinc-200' : 'text-amber-200'}`}>{c.label}</div>
                  {!c.passed && <div className="text-[11px] text-zinc-400 mt-0.5">{c.guidance}</div>}
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
