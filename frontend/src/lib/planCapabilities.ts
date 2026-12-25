'use client';

import { useCallback, useMemo } from 'react';
import { useAuth } from '@/context/AuthContext';
import { PlanCapabilities, PlanLimits } from '@/types';

const DEFAULT_FREE_CAPS: PlanCapabilities = {
  speed_test: true,
  speed_optimize: false,
  speed_live_auto_optimize: false,
  audit_summary: true,
  audit_detail_report: false,
  ai_content_studio: false,
  cms_auto_publish: false,
  competitor_intel: false,
  autopilot: false,
  white_label_reports: false,
  exports_pdf_csv: false,
};

const ALL_UNLOCKED_CAPS: PlanCapabilities = {
  speed_test: true,
  speed_optimize: true,
  speed_live_auto_optimize: true,
  audit_summary: true,
  audit_detail_report: true,
  ai_content_studio: true,
  cms_auto_publish: true,
  competitor_intel: true,
  autopilot: true,
  white_label_reports: true,
  exports_pdf_csv: true,
};

const STARTER_CAPS: PlanCapabilities = {
  speed_test: true,
  speed_optimize: true,
  speed_live_auto_optimize: false,
  audit_summary: true,
  audit_detail_report: true,
  ai_content_studio: true,
  cms_auto_publish: false,
  competitor_intel: true,
  autopilot: false,
  white_label_reports: false,
  exports_pdf_csv: true,
};

export function navigateToBillingPlans() {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent('webseoai:open-billing'));
  }
}

export function usePlanCapabilities() {
  const { currentOrganization } = useAuth();

  const planId = (
    currentOrganization?.effective_plan_id ||
    currentOrganization?.billing_plan ||
    'free'
  ).toLowerCase();

  const planName =
    currentOrganization?.effective_plan_name ||
    (planId === 'free'
      ? 'Free Plan'
      : planId === 'starter'
        ? 'Starter Plan'
        : planId === 'agency_pro'
          ? 'Agency Pro'
          : planId === 'enterprise'
            ? 'Enterprise Agency'
            : planId === 'agency_internal'
              ? 'Techboloy Internal'
              : 'Free Plan');

  const capabilities: PlanCapabilities = useMemo(() => {
    if (currentOrganization?.capabilities) {
      return { ...DEFAULT_FREE_CAPS, ...currentOrganization.capabilities };
    }
    if (planId === 'agency_internal' || planId === 'agency_pro' || planId === 'enterprise') {
      return ALL_UNLOCKED_CAPS;
    }
    if (planId === 'starter') {
      return STARTER_CAPS;
    }
    return DEFAULT_FREE_CAPS;
  }, [currentOrganization?.capabilities, planId]);

  const limits: PlanLimits = useMemo(
    () =>
      currentOrganization?.limits ?? {
        max_websites: planId === 'free' ? 1 : planId === 'starter' ? 3 : planId === 'agency_pro' ? 15 : 100,
        max_crawl_pages: planId === 'free' ? 25 : planId === 'starter' ? 250 : planId === 'agency_pro' ? 5000 : 50000,
        max_audits_monthly: planId === 'free' ? 1 : planId === 'starter' ? 15 : 150,
        max_articles_monthly: planId === 'free' ? 0 : planId === 'starter' ? 10 : 100,
        max_team_seats: planId === 'free' ? 1 : planId === 'starter' ? 2 : 10,
      },
    [currentOrganization?.limits, planId]
  );

  const has = useCallback(
    (cap: keyof PlanCapabilities) => Boolean(capabilities[cap]),
    [capabilities]
  );

  return {
    planId,
    planName,
    isFree: planId === 'free',
    isStarter: planId === 'starter',
    isProOrHigher: planId === 'agency_pro' || planId === 'enterprise' || planId === 'agency_internal',
    capabilities,
    limits,
    has,
    openBilling: navigateToBillingPlans,
  };
}
