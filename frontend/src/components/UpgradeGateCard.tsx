'use client';

import React from 'react';
import { Lock, Sparkles, ArrowRight, CheckCircle2, Crown } from 'lucide-react';
import { navigateToBillingPlans } from '@/lib/planCapabilities';

interface UpgradeGateCardProps {
  title: string;
  description: string;
  requiredPlan: 'starter' | 'agency_pro' | 'enterprise';
  currentPlanName?: string;
  highlights?: string[];
  compact?: boolean;
  onUpgrade?: () => void;
}

const PLAN_META: Record<
  'starter' | 'agency_pro' | 'enterprise',
  { name: string; price: string; badgeClass: string; btnClass: string }
> = {
  starter: {
    name: 'Starter Plan',
    price: '$49/mo',
    badgeClass: 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35',
    btnClass: 'bg-emerald-500 hover:bg-emerald-400 text-zinc-950',
  },
  agency_pro: {
    name: 'Agency Pro',
    price: '$199/mo',
    badgeClass: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35',
    btnClass: 'bg-emerald-500 hover:bg-emerald-400 text-zinc-950',
  },
  enterprise: {
    name: 'Enterprise Agency',
    price: '$599/mo',
    badgeClass: 'bg-amber-500/15 text-amber-300 border-amber-500/35',
    btnClass: 'bg-amber-400 hover:bg-amber-300 text-zinc-950',
  },
};

export function UpgradeGateCard({
  title,
  description,
  requiredPlan,
  currentPlanName = 'Free Plan',
  highlights = [],
  compact = false,
  onUpgrade,
}: UpgradeGateCardProps) {
  const meta = PLAN_META[requiredPlan];
  const handleClick =
    onUpgrade ||
    (() => {
      if (typeof window !== 'undefined') {
        window.location.href = `/upgrade?plan=${requiredPlan}`;
      } else {
        navigateToBillingPlans();
      }
    });

  if (compact) {
    return (
      <div className="p-4 rounded-2xl bg-gradient-to-r from-emerald-950/35 via-zinc-950 to-cyan-950/30 border border-emerald-500/35 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
        <div className="flex items-start gap-3">
          <div className="w-9 h-9 rounded-xl bg-emerald-500/15 border border-emerald-500/35 flex items-center justify-center text-emerald-400 shrink-0">
            <Lock className="w-4 h-4" />
          </div>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h4 className="text-xs font-bold text-zinc-100">{title}</h4>
              <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${meta.badgeClass}`}>
                Requires {meta.name} ({meta.price})
              </span>
            </div>
            <p className="text-[11px] text-zinc-400 mt-0.5">{description}</p>
          </div>
        </div>
        <button
          type="button"
          onClick={handleClick}
          className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold transition shrink-0 shadow-lg ${meta.btnClass}`}
        >
          <Sparkles className="w-3.5 h-3.5" />
          <span>Upgrade Plan</span>
          <ArrowRight className="w-3.5 h-3.5" />
        </button>
      </div>
    );
  }

  return (
    <div className="relative overflow-hidden rounded-2xl border border-emerald-500/35 bg-gradient-to-br from-emerald-950/30 via-zinc-950 to-cyan-950/25 p-7 sm:p-9 text-center shadow-xl">
      <div className="pointer-events-none absolute -top-24 left-1/2 -translate-x-1/2 w-80 h-44 bg-emerald-500/10 blur-3xl rounded-full" />

      <div className="relative max-w-xl mx-auto space-y-5">
        <div className="flex items-center justify-center gap-2 flex-wrap">
          <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-zinc-900 border border-zinc-700 text-zinc-300">
            Current: {currentPlanName}
          </span>
          <span className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border ${meta.badgeClass}`}>
            <Crown className="w-3 h-3" />
            Unlocks on {meta.name} • {meta.price}
          </span>
        </div>

        <div className="w-12 h-12 mx-auto rounded-2xl bg-emerald-500/15 border border-emerald-500/35 flex items-center justify-center text-emerald-400">
          <Lock className="w-6 h-6" />
        </div>

        <div className="space-y-2">
          <h3 className="text-lg sm:text-xl font-extrabold text-zinc-100">{title}</h3>
          <p className="text-xs sm:text-sm text-zinc-400 leading-relaxed">{description}</p>
        </div>

        {highlights.length > 0 && (
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-left pt-1">
            {highlights.map((item) => (
              <div
                key={item}
                className="flex items-start gap-2 p-2.5 rounded-xl bg-zinc-900/70 border border-zinc-800/90 text-xs text-zinc-200"
              >
                <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
                <span>{item}</span>
              </div>
            ))}
          </div>
        )}

        <div className="pt-2 flex flex-col sm:flex-row items-center justify-center gap-3">
          <button
            type="button"
            onClick={handleClick}
            className={`w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl text-xs font-extrabold shadow-lg shadow-emerald-500/20 transition ${meta.btnClass}`}
          >
            <Sparkles className="w-4 h-4" />
            <span>Upgrade to {meta.name}</span>
            <ArrowRight className="w-4 h-4" />
          </button>
        </div>
      </div>
    </div>
  );
}
