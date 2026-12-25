'use client';

import React, { useState, useEffect, useCallback } from 'react';
import Link from 'next/link';
import {
  ArrowLeft,
  Check,
  Copy,
  CheckCircle2,
  Clock,
  XCircle,
  ShieldCheck,
  Sparkles,
  Smartphone,
  Hash,
  Send,
  RefreshCw,
  Crown,
  AlertCircle,
} from 'lucide-react';
import { api } from '@/lib/api';
import { useAuth } from '@/context/AuthContext';
import { useToast } from '@/context/ToastContext';
import { ThemeToggle } from '@/components/ThemeToggle';

interface PaymentPlanItem {
  id: string;
  name: string;
  description: string;
  price_monthly: number;
  price_yearly: number;
  price_monthly_bdt: number;
  price_yearly_bdt: number;
  features: string[];
}

interface PaymentRequestItem {
  id: number;
  plan_id: string;
  plan_name: string;
  billing_cycle: 'monthly' | 'yearly';
  amount_usd: number;
  amount_bdt: number;
  receiver_number: string;
  sender_bkash_number: string;
  transaction_id: string;
  status: 'pending' | 'approved' | 'rejected';
  admin_note?: string | null;
  created_at: string;
}

export default function UpgradePaymentPage() {
  const { user, currentOrganization, isLoading: authLoading } = useAuth();
  const toast = useToast();

  const [selectedPlanId, setSelectedPlanId] = useState<'starter' | 'agency_pro' | 'enterprise'>('starter');
  const [billingCycle, setBillingCycle] = useState<'monthly' | 'yearly'>('monthly');

  const [bkashNumber, setBkashNumber] = useState('01610296460');
  const [bkashType, setBkashType] = useState('Personal (Send Money)');
  const [usdToBdtRate, setUsdToBdtRate] = useState(120);
  const [plans, setPlans] = useState<PaymentPlanItem[]>([]);
  const [currentPlanId, setCurrentPlanId] = useState<string>('free');
  const [requests, setRequests] = useState<PaymentRequestItem[]>([]);
  const [loading, setLoading] = useState(true);

  // Payment proof form
  const [senderNumber, setSenderNumber] = useState('');
  const [transactionId, setTransactionId] = useState('');
  const [note, setNote] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [submittedRequest, setSubmittedRequest] = useState<PaymentRequestItem | null>(null);
  const [copiedNumber, setCopiedNumber] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);

  // Read initial plan & cycle from query string safely on client mount
  useEffect(() => {
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(window.location.search);
    const p = params.get('plan');
    const c = params.get('cycle');
    if (p === 'starter' || p === 'agency_pro' || p === 'enterprise') {
      setSelectedPlanId(p);
    }
    if (c === 'monthly' || c === 'yearly') {
      setBillingCycle(c);
    }
  }, []);

  const loadPaymentData = useCallback(async () => {
    if (!user || !currentOrganization) {
      setLoading(false);
      return;
    }
    setLoading(true);
    try {
      const [cfgRes, reqRes] = await Promise.all([
        api.get<any>('/billing/payment-config'),
        api.get<{ requests: PaymentRequestItem[] }>('/billing/payment-requests'),
      ]);

      if (cfgRes.success && cfgRes.data) {
        setBkashNumber(cfgRes.data.bkash_number || '01610296460');
        setBkashType(cfgRes.data.bkash_type || 'Personal (Send Money)');
        setUsdToBdtRate(cfgRes.data.usd_to_bdt_rate || 120);
        setPlans((cfgRes.data.plans || []).filter((p: PaymentPlanItem) => p.id !== 'free'));
        setCurrentPlanId(cfgRes.data.current_plan_id || 'free');
      }
      if (reqRes.success && reqRes.data) {
        setRequests(reqRes.data.requests || []);
      }
    } finally {
      setLoading(false);
    }
  }, [user, currentOrganization]);

  useEffect(() => {
    if (!authLoading) {
      loadPaymentData();
    }
  }, [authLoading, loadPaymentData]);

  const activePlan = plans.find((p) => p.id === selectedPlanId) || {
    id: selectedPlanId,
    name: selectedPlanId === 'starter' ? 'Starter Plan' : selectedPlanId === 'agency_pro' ? 'Agency Pro' : 'Enterprise Agency',
    description: '',
    price_monthly: selectedPlanId === 'starter' ? 49 : selectedPlanId === 'agency_pro' ? 199 : 599,
    price_yearly: selectedPlanId === 'starter' ? 470 : selectedPlanId === 'agency_pro' ? 1990 : 5990,
    price_monthly_bdt: (selectedPlanId === 'starter' ? 49 : selectedPlanId === 'agency_pro' ? 199 : 599) * usdToBdtRate,
    price_yearly_bdt: (selectedPlanId === 'starter' ? 470 : selectedPlanId === 'agency_pro' ? 1990 : 5990) * usdToBdtRate,
    features: [],
  };

  const payableUsd = billingCycle === 'yearly' ? activePlan.price_yearly : activePlan.price_monthly;
  const payableBdt = billingCycle === 'yearly' ? activePlan.price_yearly_bdt : activePlan.price_monthly_bdt;

  const handleCopyNumber = async () => {
    try {
      await navigator.clipboard.writeText(bkashNumber);
      setCopiedNumber(true);
      toast.success(`Copied bKash number: ${bkashNumber}`);
      setTimeout(() => setCopiedNumber(false), 2500);
    } catch {
      toast.info(`bKash Number: ${bkashNumber}`);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormError(null);

    const cleanedNum = senderNumber.replace(/[\s\-]+/g, '').trim();
    const cleanedTrx = transactionId.trim().toUpperCase();

    if (!/^(\+?88)?01[3-9]\d{8}$/.test(cleanedNum)) {
      setFormError('Please enter a valid 11-digit Bangladesh bKash number (e.g. 017XXXXXXXX).');
      return;
    }

    if (cleanedTrx.length < 6) {
      setFormError('Please enter a valid bKash Transaction ID (TrxID), minimum 6 characters.');
      return;
    }

    setSubmitting(true);
    try {
      const res = await api.post<{ message: string; request: PaymentRequestItem }>(
        '/billing/payment-requests',
        {
          plan_id: selectedPlanId,
          billing_cycle: billingCycle,
          sender_bkash_number: cleanedNum,
          transaction_id: cleanedTrx,
          amount_bdt: payableBdt,
          note: note.trim() || undefined,
        }
      );

      if (res.success && res.data) {
        setSubmittedRequest(res.data.request);
        setSenderNumber('');
        setTransactionId('');
        setNote('');
        toast.success(res.data.message || 'bKash payment request submitted!');
        loadPaymentData();
      } else {
        const msg = res.error?.message || 'Could not submit payment request.';
        setFormError(msg);
        toast.error(msg);
      }
    } finally {
      setSubmitting(false);
    }
  };

  if (authLoading) {
    return (
      <div className="min-h-screen bg-black flex items-center justify-center text-zinc-400 text-xs">
        <RefreshCw className="w-5 h-5 animate-spin text-emerald-400 mr-2" />
        Loading Upgrade Checkout...
      </div>
    );
  }

  if (!user) {
    return (
      <div className="min-h-screen bg-black text-zinc-100 flex items-center justify-center p-4">
        <div className="max-w-md w-full p-7 rounded-2xl bg-zinc-950 border border-zinc-800 text-center space-y-4">
          <img src="/brand/webseoai-icon.png" alt="Web SEO AI" className="w-12 h-12 mx-auto object-contain" />
          <h1 className="text-lg font-extrabold text-zinc-100">Sign In to Upgrade Your Plan</h1>
          <p className="text-xs text-zinc-400">
            Please sign in to your Web SEO AI workspace first so we can activate the upgraded plan on your account immediately after verifying your bKash payment.
          </p>
          <Link
            href="/?auth=login"
            className="inline-flex items-center justify-center w-full py-2.5 px-4 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-zinc-950 text-xs font-extrabold transition"
          >
            Sign In to Workspace
          </Link>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-black text-zinc-100">
      {/* Top Bar */}
      <header className="sticky top-0 z-30 border-b border-zinc-800/80 bg-zinc-950/90 backdrop-blur-xl">
        <div className="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <Link
              href="/"
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-xs font-semibold text-zinc-200 transition"
            >
              <ArrowLeft className="w-3.5 h-3.5" />
              <span>Back to Dashboard</span>
            </Link>
            <div className="hidden sm:flex items-center gap-2">
              <img src="/brand/webseoai-icon.png" alt="Web SEO AI" className="w-7 h-7 object-contain" />
              <span className="text-sm font-extrabold text-zinc-100">Upgrade Workspace Plan</span>
            </div>
          </div>

          <div className="flex items-center gap-3">
            <span className="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-zinc-900 border border-zinc-800 text-[11px] text-zinc-300">
              <Crown className="w-3.5 h-3.5 text-emerald-400" />
              <span>Workspace: <strong className="text-zinc-100">{currentOrganization?.name}</strong></span>
            </span>
            <ThemeToggle variant="compact" />
          </div>
        </div>
      </header>

      <main className="max-w-6xl mx-auto px-4 sm:px-6 py-8 space-y-8">
        {/* Plan Selector Strip */}
        <section className="space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h1 className="text-2xl font-extrabold text-zinc-100">Upgrade with bKash Send Money</h1>
              <p className="text-xs text-zinc-400 mt-1">
                Select your plan, send payment to our official bKash Personal number, and submit your sender number &amp; TrxID for fast verification.
              </p>
            </div>

            <div className="inline-flex items-center p-1 rounded-xl bg-zinc-950 border border-zinc-800 self-start">
              <button
                type="button"
                onClick={() => setBillingCycle('monthly')}
                className={`px-3.5 py-1.5 rounded-lg text-xs font-bold transition ${
                  billingCycle === 'monthly'
                    ? 'bg-emerald-500 text-zinc-950'
                    : 'text-zinc-400 hover:text-zinc-200'
                }`}
              >
                Monthly
              </button>
              <button
                type="button"
                onClick={() => setBillingCycle('yearly')}
                className={`px-3.5 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 ${
                  billingCycle === 'yearly'
                    ? 'bg-emerald-500 text-zinc-950'
                    : 'text-zinc-400 hover:text-zinc-200'
                }`}
              >
                <span>Yearly</span>
                <span className="text-[10px] px-1.5 py-0.5 rounded bg-black/20 font-extrabold">Save 20%</span>
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {(plans.length > 0 ? plans : [
              { id: 'starter', name: 'Starter Plan', description: 'Full audit reports, speed fixes & 10 AI blogs/mo.', price_monthly: 49, price_yearly: 470, price_monthly_bdt: 49 * usdToBdtRate, price_yearly_bdt: 470 * usdToBdtRate, features: [] },
              { id: 'agency_pro', name: 'Agency Pro', description: 'Live speed auto-optimize, 1-click publish & white-label.', price_monthly: 199, price_yearly: 1990, price_monthly_bdt: 199 * usdToBdtRate, price_yearly_bdt: 1990 * usdToBdtRate, features: [] },
              { id: 'enterprise', name: 'Enterprise Agency', description: '100 sites, 50 seats & priority multi-client scale.', price_monthly: 599, price_yearly: 5990, price_monthly_bdt: 599 * usdToBdtRate, price_yearly_bdt: 5990 * usdToBdtRate, features: [] },
            ]).map((p) => {
              const isSelected = selectedPlanId === p.id;
              const isCurrent = currentPlanId === p.id;
              const usd = billingCycle === 'yearly' ? p.price_yearly : p.price_monthly;
              const bdt = billingCycle === 'yearly' ? p.price_yearly_bdt : p.price_monthly_bdt;
              return (
                <button
                  key={p.id}
                  type="button"
                  onClick={() => setSelectedPlanId(p.id as 'starter' | 'agency_pro' | 'enterprise')}
                  className={`text-left p-5 rounded-2xl border transition relative ${
                    isSelected
                      ? 'bg-emerald-950/25 border-emerald-500 ring-1 ring-emerald-500/40 shadow-lg'
                      : 'bg-zinc-950 border-zinc-800 hover:border-zinc-700'
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-sm font-extrabold text-zinc-100">{p.name}</span>
                    {isCurrent ? (
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-zinc-800 text-zinc-300 border border-zinc-700">
                        Active
                      </span>
                    ) : isSelected ? (
                      <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500 text-zinc-950">
                        Selected
                      </span>
                    ) : null}
                  </div>
                  <p className="text-[11px] text-zinc-400 mt-1">{p.description}</p>
                  <div className="mt-4 flex items-baseline gap-2">
                    <span className="text-2xl font-extrabold font-mono text-emerald-400">
                      ৳{bdt.toLocaleString()}
                    </span>
                    <span className="text-xs font-mono text-zinc-400">
                      (${usd}/{billingCycle === 'yearly' ? 'yr' : 'mo'})
                    </span>
                  </div>
                </button>
              );
            })}
          </div>
        </section>

        {/* Main 2-Column bKash Checkout & Proof Submission */}
        <section className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          {/* LEFT: Official bKash Send Money Instructions */}
          <div className="lg:col-span-5 rounded-2xl border border-[#E2136E]/45 bg-zinc-950 overflow-hidden shadow-xl">
            <div className="px-6 py-4 bg-gradient-to-r from-[#E2136E] to-[#c40f5e] text-white flex items-center justify-between">
              <div>
                <div className="text-[10px] font-bold uppercase tracking-widest opacity-90">
                  Official Manual Payment
                </div>
                <div className="text-lg font-extrabold tracking-tight mt-0.5">
                  bKash Send Money
                </div>
              </div>
              <div className="px-3 py-1 rounded-full bg-white/15 text-xs font-extrabold">
                Instant Review
              </div>
            </div>

            <div className="p-6 space-y-5">
              {/* Receiver Number Highlight */}
              <div className="p-4 rounded-xl bg-[#E2136E]/10 border border-[#E2136E]/35 space-y-2">
                <div className="text-[11px] font-semibold text-zinc-400 uppercase tracking-wider">
                  Send Money To This bKash Number ({bkashType})
                </div>
                <div className="flex items-center justify-between gap-3">
                  <span className="text-2xl sm:text-3xl font-black font-mono tracking-wider text-zinc-100">
                    {bkashNumber}
                  </span>
                  <button
                    type="button"
                    onClick={handleCopyNumber}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#E2136E] hover:bg-[#c40f5e] text-white text-xs font-bold transition shrink-0"
                  >
                    {copiedNumber ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
                    {copiedNumber ? 'Copied!' : 'Copy'}
                  </button>
                </div>
              </div>

              {/* Payable Summary */}
              <div className="p-4 rounded-xl bg-zinc-900/70 border border-zinc-800 space-y-2 text-xs">
                <div className="flex items-center justify-between">
                  <span className="text-zinc-400">Selected Plan</span>
                  <span className="font-bold text-zinc-100">{activePlan.name}</span>
                </div>
                <div className="flex items-center justify-between">
                  <span className="text-zinc-400">Billing Cycle</span>
                  <span className="font-semibold text-zinc-200 capitalize">{billingCycle}</span>
                </div>
                <div className="flex items-center justify-between">
                  <span className="text-zinc-400">USD Equivalent</span>
                  <span className="font-mono text-zinc-300">${payableUsd} USD (৳{usdToBdtRate}/$)</span>
                </div>
                <div className="pt-2 border-t border-zinc-800 flex items-center justify-between">
                  <span className="font-bold text-zinc-200">Total Send Money Amount</span>
                  <span className="text-lg font-extrabold font-mono text-emerald-400">
                    ৳{payableBdt.toLocaleString()} BDT
                  </span>
                </div>
              </div>

              {/* Step-by-Step Instructions */}
              <ol className="space-y-2.5 text-xs text-zinc-300">
                <li className="flex items-start gap-2.5">
                  <span className="w-5 h-5 rounded-full bg-[#E2136E]/20 text-[#ff5c9f] border border-[#E2136E]/40 flex items-center justify-center text-[10px] font-bold shrink-0 mt-0.5">
                    1
                  </span>
                  <span>Open your <strong>bKash App</strong> (or dial <code className="px-1 py-0.5 rounded bg-zinc-900">*247#</code>) and select <strong>Send Money</strong>.</span>
                </li>
                <li className="flex items-start gap-2.5">
                  <span className="w-5 h-5 rounded-full bg-[#E2136E]/20 text-[#ff5c9f] border border-[#E2136E]/40 flex items-center justify-center text-[10px] font-bold shrink-0 mt-0.5">
                    2
                  </span>
                  <span>Enter receiver number <strong className="font-mono text-zinc-100">{bkashNumber}</strong> and exact amount <strong className="text-emerald-400">৳{payableBdt.toLocaleString()}</strong>.</span>
                </li>
                <li className="flex items-start gap-2.5">
                  <span className="w-5 h-5 rounded-full bg-[#E2136E]/20 text-[#ff5c9f] border border-[#E2136E]/40 flex items-center justify-center text-[10px] font-bold shrink-0 mt-0.5">
                    3
                  </span>
                  <span>Complete the Send Money transfer and copy the <strong>Transaction ID (TrxID)</strong> from the bKash confirmation SMS/screen.</span>
                </li>
                <li className="flex items-start gap-2.5">
                  <span className="w-5 h-5 rounded-full bg-[#E2136E]/20 text-[#ff5c9f] border border-[#E2136E]/40 flex items-center justify-center text-[10px] font-bold shrink-0 mt-0.5">
                    4
                  </span>
                  <span>Enter the <strong>bKash number you sent from</strong> and your <strong>Transaction ID</strong> in the form to submit for instant Admin approval.</span>
                </li>
              </ol>
            </div>
          </div>

          {/* RIGHT: Payment Proof Form */}
          <div className="lg:col-span-7 rounded-2xl border border-zinc-800 bg-zinc-950 p-6 sm:p-7 space-y-5 shadow-xl">
            <div className="flex items-center justify-between gap-2">
              <div>
                <h2 className="text-base font-extrabold text-zinc-100 flex items-center gap-2">
                  <ShieldCheck className="w-5 h-5 text-emerald-400" />
                  Submit Your bKash Payment Proof
                </h2>
                <p className="text-xs text-zinc-400 mt-0.5">
                  Once submitted, your request appears immediately in the Super Admin Panel for verification &amp; 1-click plan activation.
                </p>
              </div>
            </div>

            {submittedRequest && (
              <div className="p-4 rounded-xl bg-emerald-950/35 border border-emerald-500/45 space-y-2 text-xs">
                <div className="flex items-center gap-2 font-bold text-emerald-300">
                  <CheckCircle2 className="w-4 h-4 shrink-0" />
                  <span>Payment Request #{submittedRequest.id} Submitted Successfully!</span>
                </div>
                <p className="text-zinc-300">
                  We received your bKash proof (From <strong className="font-mono">{submittedRequest.sender_bkash_number}</strong> • TrxID <strong className="font-mono">{submittedRequest.transaction_id}</strong>) for <strong>{submittedRequest.plan_name}</strong>. As soon as our Admin verifies it, your workspace plan will upgrade automatically.
                </p>
              </div>
            )}

            {formError && (
              <div className="p-3.5 rounded-xl bg-rose-950/35 border border-rose-500/40 text-xs text-rose-300 flex items-start gap-2">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                <span>{formError}</span>
              </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-zinc-300 mb-1.5">
                    Your bKash Number (Sent From) <span className="text-rose-400">*</span>
                  </label>
                  <div className="relative">
                    <Smartphone className="w-4 h-4 text-zinc-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                      type="tel"
                      required
                      value={senderNumber}
                      onChange={(e) => setSenderNumber(e.target.value)}
                      placeholder="e.g. 017XXXXXXXX"
                      className="w-full pl-10 pr-3.5 py-2.5 rounded-xl bg-zinc-900 border border-zinc-800 text-sm font-mono text-zinc-100 focus:outline-none focus:border-emerald-500"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-zinc-300 mb-1.5">
                    bKash Transaction ID (TrxID) <span className="text-rose-400">*</span>
                  </label>
                  <div className="relative">
                    <Hash className="w-4 h-4 text-zinc-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                      type="text"
                      required
                      value={transactionId}
                      onChange={(e) => setTransactionId(e.target.value.toUpperCase())}
                      placeholder="e.g. BH74K9L2M1"
                      className="w-full pl-10 pr-3.5 py-2.5 rounded-xl bg-zinc-900 border border-zinc-800 text-sm font-mono uppercase text-zinc-100 focus:outline-none focus:border-emerald-500"
                    />
                  </div>
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-zinc-300 mb-1.5">
                  Optional Note / Reference
                </label>
                <input
                  type="text"
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  placeholder="Optional: WhatsApp number or any extra note for Admin"
                  className="w-full px-3.5 py-2.5 rounded-xl bg-zinc-900 border border-zinc-800 text-xs text-zinc-100 focus:outline-none focus:border-emerald-500"
                />
              </div>

              <button
                type="submit"
                disabled={submitting}
                className="w-full py-3 px-5 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-zinc-950 text-sm font-extrabold transition flex items-center justify-center gap-2 shadow-lg shadow-emerald-500/20"
              >
                {submitting ? (
                  <>
                    <RefreshCw className="w-4 h-4 animate-spin" />
                    <span>Submitting Payment Proof...</span>
                  </>
                ) : (
                  <>
                    <Send className="w-4 h-4" />
                    <span>Submit Payment (৳{payableBdt.toLocaleString()} for {activePlan.name})</span>
                  </>
                )}
              </button>
            </form>

            {/* Unlocked Features Preview */}
            {activePlan.features && activePlan.features.length > 0 && (
              <div className="pt-4 border-t border-zinc-800 space-y-2">
                <div className="text-[11px] font-bold uppercase tracking-wider text-zinc-400 flex items-center gap-1.5">
                  <Sparkles className="w-3.5 h-3.5 text-emerald-400" />
                  What Unlocks Immediately Upon Approval ({activePlan.name})
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs text-zinc-300">
                  {activePlan.features.map((f) => (
                    <div key={f} className="flex items-start gap-1.5">
                      <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400 shrink-0 mt-0.5" />
                      <span>{f}</span>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </div>
        </section>

        {/* User's Payment Request History */}
        <section className="rounded-2xl border border-zinc-800 bg-zinc-950 overflow-hidden">
          <div className="px-6 py-4 border-b border-zinc-800 flex items-center justify-between">
            <div>
              <h3 className="text-sm font-bold text-zinc-100">Your Upgrade Payment History</h3>
              <p className="text-[11px] text-zinc-400">
                Track verification status of your submitted bKash Send Money transactions.
              </p>
            </div>
            <button
              type="button"
              onClick={loadPaymentData}
              disabled={loading}
              className="p-2 rounded-lg bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-300"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-emerald-400' : ''}`} />
            </button>
          </div>

          {requests.length === 0 ? (
            <div className="p-8 text-center text-xs text-zinc-500">
              No bKash payment requests submitted yet.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-zinc-900/70 text-zinc-400 border-b border-zinc-800">
                  <tr>
                    <th className="px-4 py-3">Plan &amp; Cycle</th>
                    <th className="px-4 py-3">Amount</th>
                    <th className="px-4 py-3">Sender bKash</th>
                    <th className="px-4 py-3">Transaction ID</th>
                    <th className="px-4 py-3">Status</th>
                    <th className="px-4 py-3 text-right">Submitted</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-zinc-800/70">
                  {requests.map((r) => (
                    <tr key={r.id} className="hover:bg-zinc-900/40">
                      <td className="px-4 py-3">
                        <div className="font-semibold text-zinc-100">{r.plan_name}</div>
                        <div className="text-[10px] uppercase text-zinc-400">{r.billing_cycle}</div>
                      </td>
                      <td className="px-4 py-3 font-mono font-bold text-emerald-400">
                        ৳{r.amount_bdt.toLocaleString()}
                      </td>
                      <td className="px-4 py-3 font-mono text-zinc-200">{r.sender_bkash_number}</td>
                      <td className="px-4 py-3 font-mono font-bold text-cyan-300">{r.transaction_id}</td>
                      <td className="px-4 py-3">
                        {r.status === 'approved' ? (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/35">
                            <CheckCircle2 className="w-3 h-3" /> Approved &amp; Active
                          </span>
                        ) : r.status === 'rejected' ? (
                          <div>
                            <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 text-rose-300 border border-rose-500/35">
                              <XCircle className="w-3 h-3" /> Rejected
                            </span>
                            {r.admin_note && (
                              <div className="text-[10px] text-rose-300/80 mt-0.5">{r.admin_note}</div>
                            )}
                          </div>
                        ) : (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/35">
                            <Clock className="w-3 h-3" /> Pending Verification
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-right font-mono text-[11px] text-zinc-400">
                        {new Date(r.created_at).toLocaleString()}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      </main>
    </div>
  );
}
