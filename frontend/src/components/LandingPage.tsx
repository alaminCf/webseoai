'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import {
  Sparkles,
  ArrowRight,
  CheckCircle2,
  ShieldCheck,
  Gauge,
  Globe,
  FileText,
  BarChart3,
  Search,
  Zap,
  Bot,
  Layers,
  Building2,
  Monitor,
  Smartphone,
  ChevronDown,
  Lock,
  TrendingUp,
  Image as ImageIcon,
  Rocket,
  Radio,
  Check,
  Menu,
  X,
} from 'lucide-react';
import { ThemeToggle } from '@/components/ThemeToggle';

interface LandingPageProps {
  onOpenAuth: (mode: 'login' | 'register') => void;
}

const FEATURES = [
  {
    icon: Monitor,
    badge: 'Live Visual Preview',
    title: 'Visual Website Connect & Live Viewport',
    description:
      'Preview any website homepage live the moment you type a domain. Switch instantly between Desktop (1440px) and Mobile (390px) viewports with auto tech-stack detection (Next.js, Laravel, WordPress, Shopify) and real TTFB/SSL telemetry.',
    highlights: ['Live Desktop + Mobile Viewports', 'Auto Tech Stack & SSL Detection', 'Visual Website Registry Gallery'],
    accent: 'cyan',
  },
  {
    icon: Gauge,
    badge: 'Core Web Vitals Lab',
    title: 'Dual-Device AI Speed Scanner & Optimizer',
    description:
      'Run simultaneous Mobile & Desktop Google PageSpeed v5 tests with a live dual-viewport radar scanner. Inspect LCP, INP, CLS, FCP, and TTFB bottlenecks, compress images to WebP, and deploy 1-click speed optimization kits.',
    highlights: ['Side-by-Side Mobile + Desktop Scanner', 'Asset & 3rd-Party Script Waterfall', 'WebP Compressor & 1-Click Fix Kits'],
    accent: 'emerald',
  },
  {
    icon: FileText,
    badge: 'AI Editorial Engine',
    title: 'AI Content Studio, Custom Banners & 1-Click Publish',
    description:
      'Turn competitor gaps and Search Console queries into natural 500–700 word SEO blog posts with BlogPosting + FAQ Schema, custom 1200×630 AI topic banners featuring your original website logo, and 1-click publishing.',
    highlights: ['Gemini AI Topic Banner + Original Logo', 'Live Realistic Website Blog Preview', 'WordPress, Shopify & Admin Auto-Publish'],
    accent: 'violet',
  },
  {
    icon: BarChart3,
    badge: 'Google Search Console',
    title: 'GSC Search Intelligence & Real-Time Live Traffic',
    description:
      'Connect Google Search Console in 1 click via read-only OAuth (with smart workspace account reuse). Track clicks, impressions, CTR decay, striking-distance keywords, URL indexing, plus GA4 Realtime & 1st-party live visitors.',
    highlights: ['Read-Only Google OAuth + Auto-Match', 'Striking-Distance & CTR Decay Alerts', 'Live Visitor Map & Country Breakdown'],
    accent: 'sky',
  },
  {
    icon: Search,
    badge: 'Deep Technical SEO',
    title: 'Automated Site Crawler & On-Page Optimizer',
    description:
      'Crawl thousands of URLs to uncover broken links, redirect chains, duplicate titles, missing meta descriptions, canonical conflicts, thin content, internal linking gaps, and structured schema errors automatically.',
    highlights: ['Deep Multi-Page Technical Audits', 'Internal Linking & Schema Validator', 'Historical Audit Before/After Diffs'],
    accent: 'amber',
  },
  {
    icon: TrendingUp,
    badge: 'Competitive Edge',
    title: 'Keyword Intelligence, Competitor Gaps & Rank Tracker',
    description:
      'Discover high-intent keyword clusters, map competitor content gaps, generate Local SEO city/service landing plans, and verify live Google SERP rankings across devices and target countries.',
    highlights: ['Keyword Clustering & Search Intent', 'Competitor Content & Keyword Gaps', 'Live SERP Rank Tracker & History'],
    accent: 'rose',
  },
  {
    icon: Bot,
    badge: 'Safe Automation',
    title: 'Autonomous SEO Action Plan & Autopilot Workflows',
    description:
      'Let AI prioritize the highest-ROI SEO fixes with human-in-the-loop approval gates, scheduled recurring crawls, Slack/webhook alerts, and full audit rollback logs before anything touches production.',
    highlights: ['AI Priority Scoring & Safe Approvals', 'Scheduled Autopilot Monitoring', 'Complete Audit Trail & Rollbacks'],
    accent: 'emerald',
  },
  {
    icon: Building2,
    badge: 'Built for Agencies',
    title: 'Multi-Tenant Agency Workspaces & White-Label Reports',
    description:
      'Manage every client brand inside isolated workspaces with role-based permissions, custom white-label agency logos/colors, client approval sign-off links, and 1-click executive PDF & CSV exports.',
    highlights: ['Isolated Client Workspaces & Roles', 'Custom White-Label PDF & CSV Reports', 'Client Sign-Off Approval Portals'],
    accent: 'indigo',
  },
];

const WORKFLOW_STEPS = [
  {
    step: '01',
    title: 'Connect Your Website Visually',
    desc: 'Enter your domain to see your live homepage viewport, auto-detect CMS stack, and link Google Search Console in 1 click with read-only OAuth.',
  },
  {
    step: '02',
    title: 'AI Deep Technical & Speed Scan',
    desc: 'Run our Dual-Device Speed Lab and Technical Crawler to score Core Web Vitals, crawl health, broken links, schema, and competitor keyword gaps.',
  },
  {
    step: '03',
    title: 'Generate SEO Fixes, Blogs & Banners',
    desc: 'Turn opportunities into prioritized AI fixes and natural SEO blog posts complete with bespoke 1200×630 topic banners and your original website logo.',
  },
  {
    step: '04',
    title: '1-Click Publish & Track Growth',
    desc: 'Approve and publish directly to WordPress, Shopify, or your Website Admin Panel, then watch live traffic, SERP rankings, and white-label reports climb.',
  },
];

const PRICING_PLANS = [
  {
    id: 'free',
    name: 'Free Plan',
    tagline: 'Test your website speed and run your first health audit completely free.',
    priceMonthly: 0,
    priceYearlyTotal: 0,
    priceYearlyPerMonth: 0,
    savingsBadge: 'Free Forever',
    popular: false,
    cta: 'Start Free Now',
    limits: [
      { label: 'Active Websites', value: '1 site' },
      { label: 'Site Audits', value: '1 summary' },
      { label: 'Speed Lab', value: 'Score View' },
      { label: 'Optimization', value: 'Upgrade' },
    ],
    features: [
      '1 active website with live homepage viewport preview',
      'Unlimited Mobile + Desktop Speed Tests (score & CWV view)',
      '1 Technical Site Audit summary (Overall Health Score)',
      'Google Search Console read-only connection',
      'Upgrade anytime for Speed Optimization, Detailed Audit Reports & AI Blogs',
    ],
  },
  {
    id: 'starter',
    name: 'Starter Plan',
    tagline: 'Unlock full audit issue reports, speed optimization tools & AI blogs.',
    priceMonthly: 49,
    priceYearlyTotal: 470,
    priceYearlyPerMonth: 39,
    savingsBadge: 'Save 20%',
    popular: false,
    cta: 'Upgrade to Starter',
    limits: [
      { label: 'Active Websites', value: 'Up to 3' },
      { label: 'Pages / Audit', value: '250 pages' },
      { label: 'AI Content / Mo', value: '10 articles' },
      { label: 'Team Seats', value: '2 seats' },
    ],
    features: [
      'Up to 3 active websites (250 crawled pages / audit)',
      'Full Site Audit Detail Reports, Affected URLs & Fix Playbooks',
      'Speed Fix Playbooks, Code Kit & WebP Image Compressor',
      '10 AI SEO blog articles / month with custom topic banners',
      'Competitor Intelligence & Geo-Located Rank Checker',
      'Before/After Audit Compare + CSV & PDF exports',
      '2 team member seats with workspace isolation',
    ],
  },
  {
    id: 'agency_pro',
    name: 'Agency Pro',
    tagline: 'Live 1-click speed auto-optimize, blog auto-publish & white-label agency hub.',
    priceMonthly: 199,
    priceYearlyTotal: 1990,
    priceYearlyPerMonth: 166,
    savingsBadge: 'Save 17%',
    popular: true,
    cta: 'Launch Agency Pro',
    limits: [
      { label: 'Active Websites', value: 'Up to 15' },
      { label: 'Pages / Audit', value: '5,000 pages' },
      { label: 'AI Content / Mo', value: '100 articles' },
      { label: 'Team Seats', value: '10 seats' },
    ],
    features: [
      'Up to 15 active client websites (5,000 pages / audit)',
      'Live 1-Click Speed Auto-Optimize (WP, Shopify, Cloudflare)',
      '100 AI blog posts + bespoke topic banners / month',
      '1-Click Auto-Publish to WordPress, Shopify & Admin Panels',
      'Autonomous SEO Autopilot rules & webhook alerts',
      'White-label branded reports (custom logo, theme & footer)',
      'Client workspaces, approval links & 10 team seats',
    ],
  },
  {
    id: 'enterprise',
    name: 'Enterprise Agency',
    tagline: 'High-volume multi-client SEO operations with dedicated capacity.',
    priceMonthly: 599,
    priceYearlyTotal: 5990,
    priceYearlyPerMonth: 499,
    savingsBadge: 'Save 17%',
    popular: false,
    cta: 'Get Enterprise',
    limits: [
      { label: 'Active Websites', value: 'Up to 100' },
      { label: 'Pages / Audit', value: '50,000 pages' },
      { label: 'AI Content / Mo', value: '1,000 articles' },
      { label: 'Team Seats', value: '50 seats' },
    ],
    features: [
      'Up to 100 active websites & unlimited crawl schedules',
      '50,000 crawled pages per audit with priority queue',
      '1,000 AI blog posts / month + 5M AI tokens',
      'Full CMS & Speed execution with rollback snapshots',
      'Complete custom white-label agency branding',
      '50 team member seats with website-level ACL controls',
      'Dedicated technical onboarding & priority support',
    ],
  },
];

const FAQS = [
  {
    q: 'How does Web SEO AI connect to Google Search Console safely?',
    a: 'Web SEO AI uses official Google OAuth 2.0 with strictly read-only Search Console scope (webmasters.readonly). Simply sign in with the Google account where your domain is already verified in GSC — tokens are AES-256 encrypted, we never modify your Search Console settings, and you can disconnect in 1 click anytime.',
  },
  {
    q: 'Can Web SEO AI write and publish SEO blog posts directly to my website?',
    a: 'Yes! Our AI Content Studio writes natural, human-sounding 500–700 word SEO articles grounded in competitor gaps and Search Console keywords, generates a bespoke 1200×630 topic banner featuring your original website logo, embeds BlogPosting + FAQPage JSON-LD schema, and publishes directly in 1 click to WordPress, Shopify, or your Custom Website Admin Panel (with explicit human permission gating).',
  },
  {
    q: 'How does the Dual-Device Website Speed Lab work?',
    a: 'Enter any domain or page URL to watch our live Desktop (1440px) and Mobile (390px) viewports scan simultaneously via Google PageSpeed Insights v5. You receive complete Core Web Vitals (LCP, INP, CLS, FCP, TTFB, TBT), third-party script audits, an in-browser WebP image compressor, and tailored 1-click speed fix playbooks.',
  },
  {
    q: 'Does Web SEO AI support custom websites built with Next.js, Laravel, WordPress, and Shopify?',
    a: 'Absolutely. Our visual crawler and speed optimizer work on every public web stack — automatically fingerprinting Next.js, Laravel, WordPress, Shopify, React, Vue, Webflow, and custom HTML sites. For direct publishing, we natively support WordPress REST API, Shopify Admin Blogs API, signed webhooks, and encrypted Website Admin Panel auto-login.',
  },
  {
    q: 'Is Web SEO AI designed for SEO agencies managing multiple clients?',
    a: 'Yes. Agency Pro and Enterprise Agency plans include isolated multi-tenant workspaces, role-based team seats, custom white-label logos and brand colors on executive PDF/CSV reports, and shareable client approval sign-off links.',
  },
  {
    q: 'Can I switch plans or cancel anytime?',
    a: 'Yes — you can upgrade, downgrade, or switch between monthly and discounted yearly billing directly from your workspace Billing & Agency panel at any time with zero lock-in contracts.',
  },
];

const JSON_LD_GRAPH = {
  '@context': 'https://schema.org',
  '@graph': [
    {
      '@type': 'Organization',
      '@id': 'https://webseoai.techboloy.com/#organization',
      name: 'Web SEO AI',
      url: 'https://webseoai.techboloy.com',
      logo: {
        '@type': 'ImageObject',
        url: 'https://webseoai.techboloy.com/brand/webseoai-logo.png',
        width: 840,
        height: 280,
      },
      parentOrganization: {
        '@type': 'Organization',
        name: 'Techboloy',
      },
    },
    {
      '@type': 'WebSite',
      '@id': 'https://webseoai.techboloy.com/#website',
      url: 'https://webseoai.techboloy.com',
      name: 'Web SEO AI — AI-Powered SEO Automation Platform',
      publisher: { '@id': 'https://webseoai.techboloy.com/#organization' },
    },
    {
      '@type': 'SoftwareApplication',
      '@id': 'https://webseoai.techboloy.com/#software',
      name: 'Web SEO AI',
      applicationCategory: 'BusinessApplication',
      operatingSystem: 'Web',
      url: 'https://webseoai.techboloy.com',
      image: 'https://webseoai.techboloy.com/brand/webseoai-logo.png',
      description:
        'Autonomous AI SEO automation platform featuring live visual website auditing, dual-device Core Web Vitals speed lab, Google Search Console intelligence, AI blog & custom banner studio with 1-click CMS publishing, rank tracking, and white-label agency reports.',
      publisher: { '@id': 'https://webseoai.techboloy.com/#organization' },
      offers: [
        {
          '@type': 'Offer',
          name: 'Free Plan',
          price: '0',
          priceCurrency: 'USD',
          url: 'https://webseoai.techboloy.com/#pricing',
        },
        {
          '@type': 'Offer',
          name: 'Starter Plan',
          price: '49',
          priceCurrency: 'USD',
          url: 'https://webseoai.techboloy.com/#pricing',
        },
        {
          '@type': 'Offer',
          name: 'Agency Pro',
          price: '199',
          priceCurrency: 'USD',
          url: 'https://webseoai.techboloy.com/#pricing',
        },
        {
          '@type': 'Offer',
          name: 'Enterprise Agency',
          price: '599',
          priceCurrency: 'USD',
          url: 'https://webseoai.techboloy.com/#pricing',
        },
      ],
    },
    {
      '@type': 'FAQPage',
      '@id': 'https://webseoai.techboloy.com/#faq',
      mainEntity: FAQS.map((item) => ({
        '@type': 'Question',
        name: item.q,
        acceptedAnswer: {
          '@type': 'Answer',
          text: item.a,
        },
      })),
    },
  ],
};

function accentClasses(accent: string) {
  const map: Record<string, { iconBox: string; badge: string }> = {
    cyan: {
      iconBox: 'bg-cyan-500/15 border-cyan-500/35 text-cyan-400',
      badge: 'text-cyan-400 bg-cyan-500/10 border-cyan-500/25',
    },
    emerald: {
      iconBox: 'bg-emerald-500/15 border-emerald-500/35 text-emerald-400',
      badge: 'text-emerald-400 bg-emerald-500/10 border-emerald-500/25',
    },
    violet: {
      iconBox: 'bg-purple-500/15 border-purple-500/35 text-purple-400',
      badge: 'text-purple-400 bg-purple-500/10 border-purple-500/25',
    },
    sky: {
      iconBox: 'bg-sky-500/15 border-sky-500/35 text-sky-400',
      badge: 'text-sky-400 bg-sky-500/10 border-sky-500/25',
    },
    amber: {
      iconBox: 'bg-amber-500/15 border-amber-500/35 text-amber-400',
      badge: 'text-amber-400 bg-amber-500/10 border-amber-500/25',
    },
    rose: {
      iconBox: 'bg-rose-500/15 border-rose-500/35 text-rose-400',
      badge: 'text-rose-400 bg-rose-500/10 border-rose-500/25',
    },
    indigo: {
      iconBox: 'bg-indigo-500/15 border-indigo-500/35 text-indigo-400',
      badge: 'text-indigo-400 bg-indigo-500/10 border-indigo-500/25',
    },
  };
  return map[accent] || map.emerald;
}

export function LandingPage({ onOpenAuth }: LandingPageProps) {
  const [billingCycle, setBillingCycle] = useState<'monthly' | 'yearly'>('yearly');
  const [heroTab, setHeroTab] = useState<'scanner' | 'content' | 'gsc' | 'autopilot'>('scanner');
  const [openFaq, setOpenFaq] = useState<number | null>(0);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  return (
    <div className="min-h-screen bg-black text-zinc-100 flex flex-col selection:bg-emerald-500/25 selection:text-emerald-300">
      {/* Structured SEO JSON-LD Graph (Organization + WebSite + SoftwareApplication + FAQPage) */}
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(JSON_LD_GRAPH) }}
      />

      {/* Sticky Glass Navigation Header */}
      <header className="sticky top-0 z-40 border-b border-zinc-800/80 bg-zinc-950/85 backdrop-blur-xl">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-18 py-3 flex items-center justify-between gap-4">
          <a href="#top" className="flex items-center gap-2.5 shrink-0" aria-label="Web SEO AI Home">
            <div className="bg-[#040712] border border-zinc-800/90 rounded-xl px-2.5 py-1.5 shadow-sm">
              <img
                src="/brand/webseoai-logo.png"
                alt="Web SEO AI — AI-Powered SEO Automation Platform"
                className="h-8 sm:h-9 w-auto object-contain block"
              />
            </div>
          </a>

          <nav aria-label="Primary Navigation" className="hidden md:flex items-center gap-7 text-xs font-semibold text-zinc-400">
            <a href="#features" className="hover:text-zinc-100 transition">Features</a>
            <a href="#how-it-works" className="hover:text-zinc-100 transition">How It Works</a>
            <a href="#pricing" className="hover:text-zinc-100 transition">Pricing</a>
            <a href="#faq" className="hover:text-zinc-100 transition">FAQ</a>
          </nav>

          <div className="flex items-center gap-2 sm:gap-2.5">
            <ThemeToggle variant="compact" />
            <button
              type="button"
              onClick={() => onOpenAuth('login')}
              className="hidden sm:inline-flex px-3.5 py-2 text-xs font-semibold text-zinc-200 hover:text-white bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 rounded-xl transition"
            >
              Sign In
            </button>
            <button
              type="button"
              onClick={() => onOpenAuth('register')}
              className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-zinc-950 bg-emerald-400 hover:bg-emerald-300 rounded-xl shadow-lg shadow-emerald-500/20 transition"
            >
              <span>Start Free</span>
              <ArrowRight className="w-3.5 h-3.5" />
            </button>
            <button
              type="button"
              onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
              className="md:hidden p-2 rounded-lg text-zinc-400 hover:text-zinc-100 hover:bg-zinc-900"
              aria-label="Toggle menu"
            >
              {mobileMenuOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
            </button>
          </div>
        </div>

        {/* Mobile Dropdown Navigation */}
        {mobileMenuOpen && (
          <div className="md:hidden border-t border-zinc-800 bg-zinc-950 px-4 py-4 space-y-3 text-xs font-semibold">
            <div className="flex flex-col gap-2.5 text-zinc-300">
              <a href="#features" onClick={() => setMobileMenuOpen(false)} className="py-1.5">Features</a>
              <a href="#how-it-works" onClick={() => setMobileMenuOpen(false)} className="py-1.5">How It Works</a>
              <a href="#pricing" onClick={() => setMobileMenuOpen(false)} className="py-1.5">Pricing</a>
              <a href="#faq" onClick={() => setMobileMenuOpen(false)} className="py-1.5">FAQ</a>
            </div>
            <div className="pt-2 border-t border-zinc-800 flex gap-2">
              <button
                type="button"
                onClick={() => {
                  setMobileMenuOpen(false);
                  onOpenAuth('login');
                }}
                className="flex-1 py-2.5 rounded-xl bg-zinc-900 border border-zinc-800 text-zinc-200"
              >
                Sign In
              </button>
              <button
                type="button"
                onClick={() => {
                  setMobileMenuOpen(false);
                  onOpenAuth('register');
                }}
                className="flex-1 py-2.5 rounded-xl bg-emerald-500 text-zinc-950 font-bold"
              >
                Get Started
              </button>
            </div>
          </div>
        )}
      </header>

      <main id="top" className="flex-1">
        {/* ================================================================
         * HERO SECTION — CINEMATIC AI SEO OPERATING SYSTEM SHOWCASE
         * ================================================================ */}
        <section className="relative overflow-hidden pt-14 pb-20 sm:pt-20 sm:pb-28">
          {/* Ambient Mesh Gradients */}
          <div className="pointer-events-none absolute top-0 left-1/2 -translate-x-1/2 w-[900px] h-[460px] bg-gradient-to-b from-emerald-500/15 via-cyan-500/10 to-transparent blur-3xl rounded-full" />
          <div className="pointer-events-none absolute top-32 right-0 w-80 h-80 bg-indigo-500/10 blur-3xl rounded-full" />

          <div className="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div className="text-center max-w-4xl mx-auto space-y-6">
              <div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-[11px] font-bold tracking-wide text-emerald-400">
                <Sparkles className="w-3.5 h-3.5" />
                <span>AUTONOMOUS AI SEO OPERATING SYSTEM v2.0</span>
              </div>

              <h1 className="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight text-zinc-100 leading-[1.08]">
                Automate Technical SEO, Speed &amp;{' '}
                <span className="bg-gradient-to-r from-emerald-400 via-cyan-400 to-blue-400 bg-clip-text text-transparent">
                  1-Click AI Blog Publishing
                </span>
              </h1>

              <p className="text-sm sm:text-base lg:text-lg text-zinc-400 max-w-2xl mx-auto leading-relaxed">
                Web SEO AI unifies live visual site auditing, Dual-Device Core Web Vitals speed optimization, Google Search Console intelligence, AI blog &amp; custom topic banner creation, and white-label agency reporting in one enterprise platform.
              </p>

              {/* Hero CTA Buttons */}
              <div className="flex flex-col sm:flex-row items-center justify-center gap-3.5 pt-2">
                <button
                  type="button"
                  onClick={() => onOpenAuth('register')}
                  className="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-zinc-950 font-extrabold text-sm shadow-xl shadow-emerald-500/25 transition"
                >
                  <Rocket className="w-4 h-4" />
                  <span>Create Free Workspace</span>
                  <ArrowRight className="w-4 h-4" />
                </button>
                <a
                  href="#features"
                  className="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-2xl bg-zinc-950 hover:bg-zinc-900 border border-zinc-800 text-zinc-200 font-semibold text-sm transition"
                >
                  <span>Explore All 8 AI Modules</span>
                </a>
              </div>

              {/* Trust Badges */}
              <div className="flex flex-wrap items-center justify-center gap-x-6 gap-y-2 pt-3 text-xs text-zinc-400">
                <span className="inline-flex items-center gap-1.5">
                  <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400" />
                  Read-Only Google Search Console OAuth
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <ShieldCheck className="w-3.5 h-3.5 text-cyan-400" />
                  AES-256 Encrypted Credentials
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <Globe className="w-3.5 h-3.5 text-purple-400" />
                  Works on WordPress, Shopify, Laravel &amp; Next.js
                </span>
              </div>
            </div>

            {/* Interactive Live Product Command Showcase */}
            <div className="mt-14 max-w-5xl mx-auto">
              <div className="always-dark rounded-3xl border border-zinc-800/90 bg-[#050912] shadow-2xl shadow-emerald-950/30 overflow-hidden">
                {/* Browser Chrome + Interactive Module Switcher */}
                <div className="px-4 py-3 bg-[#0a1222] border-b border-white/10 flex flex-wrap items-center justify-between gap-3">
                  <div className="flex items-center gap-2">
                    <span className="w-2.5 h-2.5 rounded-full bg-rose-500/80" />
                    <span className="w-2.5 h-2.5 rounded-full bg-amber-400/80" />
                    <span className="w-2.5 h-2.5 rounded-full bg-emerald-400/80" />
                    <span className="ml-2 px-2.5 py-0.5 rounded-md bg-white/5 border border-white/10 text-[11px] font-mono text-zinc-300 flex items-center gap-1.5">
                      <Lock className="w-3 h-3 text-emerald-400" />
                      webseoai.techboloy.com
                    </span>
                  </div>

                  <div className="flex flex-wrap items-center gap-1.5">
                    {[
                      { id: 'scanner', label: 'Dual Speed Scanner', icon: Gauge },
                      { id: 'content', label: 'AI Blog & Banner', icon: FileText },
                      { id: 'gsc', label: 'GSC & Live Traffic', icon: BarChart3 },
                      { id: 'autopilot', label: 'AI Action Plan', icon: Bot },
                    ].map((t) => {
                      const Icon = t.icon;
                      const active = heroTab === t.id;
                      return (
                        <button
                          key={t.id}
                          type="button"
                          onClick={() => setHeroTab(t.id as typeof heroTab)}
                          className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-semibold transition ${
                            active
                              ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/40'
                              : 'text-zinc-400 hover:text-zinc-200 hover:bg-white/5 border border-transparent'
                          }`}
                        >
                          <Icon className="w-3.5 h-3.5" />
                          <span>{t.label}</span>
                        </button>
                      );
                    })}
                  </div>
                </div>

                {/* Showcase Viewport Body */}
                <div className="p-5 sm:p-7 text-zinc-100">
                  {heroTab === 'scanner' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                      <div className="lg:col-span-7 relative rounded-2xl border border-cyan-500/40 bg-gradient-to-br from-[#081526] via-[#0b1930] to-[#050b16] p-5 overflow-hidden">
                        <div className="pointer-events-none absolute left-0 right-0 h-16 ai-scan-beam" style={{ background: 'linear-gradient(180deg, rgba(16,185,129,0) 0%, rgba(16,185,129,0.22) 60%, rgba(34,211,238,0.65) 100%)' }} />
                        <div className="flex items-center justify-between text-[11px] font-mono text-cyan-300 mb-4">
                          <span className="inline-flex items-center gap-1.5">
                            <Radio className="w-3.5 h-3.5 animate-ping" /> LIVE AI DUAL-VIEWPORT SCANNER
                          </span>
                          <span className="px-2 py-0.5 rounded bg-emerald-500/15 border border-emerald-400/40 text-emerald-300">
                            Next.js • HTTPS • 142ms TTFB
                          </span>
                        </div>
                        <div className="grid grid-cols-12 gap-3 items-end">
                          <div className="col-span-8 rounded-xl bg-white/5 border border-white/10 p-4 space-y-2.5">
                            <div className="flex items-center justify-between text-[10px] text-zinc-300 font-mono">
                              <span className="flex items-center gap-1"><Monitor className="w-3 h-3 text-cyan-400" /> Desktop 1440px</span>
                              <span className="text-emerald-300 font-bold">98 / 100</span>
                            </div>
                            <div className="h-3 w-2/3 rounded bg-white/15" />
                            <div className="h-2.5 w-full rounded bg-white/10" />
                            <div className="grid grid-cols-3 gap-2 pt-2">
                              <div className="p-2 rounded-lg bg-emerald-500/15 border border-emerald-400/30 text-center">
                                <div className="text-xs font-extrabold text-emerald-300 font-mono">0.9s</div>
                                <div className="text-[9px] text-zinc-400">LCP</div>
                              </div>
                              <div className="p-2 rounded-lg bg-cyan-500/15 border border-cyan-400/30 text-center">
                                <div className="text-xs font-extrabold text-cyan-300 font-mono">0.01</div>
                                <div className="text-[9px] text-zinc-400">CLS</div>
                              </div>
                              <div className="p-2 rounded-lg bg-indigo-500/15 border border-indigo-400/30 text-center">
                                <div className="text-xs font-extrabold text-indigo-300 font-mono">38ms</div>
                                <div className="text-[9px] text-zinc-400">TBT</div>
                              </div>
                            </div>
                          </div>
                          <div className="col-span-4 rounded-2xl bg-white/5 border border-white/15 p-3 space-y-2">
                            <div className="flex items-center justify-between text-[9px] font-mono text-zinc-300">
                              <span className="flex items-center gap-1"><Smartphone className="w-2.5 h-2.5 text-emerald-400" /> Mobile</span>
                              <span className="text-emerald-300 font-bold">94</span>
                            </div>
                            <div className="h-2.5 w-3/4 rounded bg-white/15" />
                            <div className="h-12 rounded-lg bg-gradient-to-br from-emerald-500/20 to-cyan-500/20 border border-emerald-400/25" />
                            <div className="text-[9px] font-mono text-emerald-300 text-center">CWV Passed</div>
                          </div>
                        </div>
                      </div>
                      <div className="lg:col-span-5 space-y-3 text-left">
                        <div className="text-xs font-bold uppercase tracking-wider text-emerald-400">Visual Speed Lab</div>
                        <h3 className="text-xl font-bold text-white">Watch Your Site Scan Live Across Mobile &amp; Desktop</h3>
                        <p className="text-xs text-zinc-400 leading-relaxed">
                          See your real homepage load inside scaled Desktop &amp; Mobile frames while Google PageSpeed v5 measures Core Web Vitals, flags slow third-party scripts, compresses images to WebP, and generates 1-click fixes.
                        </p>
                        <div className="space-y-1.5 text-xs text-zinc-300">
                          <div className="flex items-center gap-2"><Check className="w-3.5 h-3.5 text-emerald-400" /> Simultaneous Mobile + Desktop Lighthouse scoring</div>
                          <div className="flex items-center gap-2"><Check className="w-3.5 h-3.5 text-emerald-400" /> In-browser WebP image compressor &amp; code kit</div>
                          <div className="flex items-center gap-2"><Check className="w-3.5 h-3.5 text-emerald-400" /> Before / After speed history tracking</div>
                        </div>
                      </div>
                    </div>
                  )}

                  {heroTab === 'content' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                      <div className="lg:col-span-7 rounded-2xl border border-purple-500/35 bg-gradient-to-br from-[#120b24] via-[#0a1324] to-[#050912] p-5 space-y-4">
                        <div className="flex items-center justify-between text-[11px] font-mono">
                          <span className="text-purple-300 font-bold flex items-center gap-1.5">
                            <ImageIcon className="w-3.5 h-3.5" /> AI CONTENT STUDIO + 1200×630 BANNER
                          </span>
                          <span className="px-2 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-400/40 text-emerald-300">
                            SEO Score: 96/100
                          </span>
                        </div>
                        <div className="rounded-xl p-4 bg-gradient-to-r from-[#061a23] via-[#0b2733] to-[#0d9488]/30 border border-emerald-400/30 space-y-2">
                          <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/95 text-zinc-950 text-[10px] font-extrabold">
                            Original Site Logo Embedded
                          </div>
                          <div className="text-base font-extrabold text-white">Complete Guide to Ranking #1 with AI SEO in 2026</div>
                          <div className="text-[11px] text-emerald-200/80">640 words • Human Naturalness 98/100 • BlogPosting + FAQ Schema</div>
                        </div>
                        <div className="flex flex-wrap gap-2 text-[10px] font-semibold">
                          <span className="px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300">✓ WordPress REST API</span>
                          <span className="px-2.5 py-1 rounded-lg bg-cyan-500/15 border border-cyan-500/30 text-cyan-300">✓ Shopify Blogs API</span>
                          <span className="px-2.5 py-1 rounded-lg bg-purple-500/15 border border-purple-500/30 text-purple-300">✓ Website Admin Auto-Publish</span>
                        </div>
                      </div>
                      <div className="lg:col-span-5 space-y-3 text-left">
                        <div className="text-xs font-bold uppercase tracking-wider text-purple-400">Autonomous Content Studio</div>
                        <h3 className="text-xl font-bold text-white">From Keyword Gap to Live Published Blog in 1 Click</h3>
                        <p className="text-xs text-zinc-400 leading-relaxed">
                          Generate natural, zero-fluff SEO blog posts with topic-relevant internal links, custom Gemini AI topic banners stamped with your authentic website logo, and realistic live preview before 1-click publishing.
                        </p>
                      </div>
                    </div>
                  )}

                  {heroTab === 'gsc' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                      <div className="lg:col-span-7 rounded-2xl border border-sky-500/35 bg-gradient-to-br from-[#071526] via-[#0a1324] to-[#050912] p-5 space-y-4">
                        <div className="grid grid-cols-3 gap-3">
                          <div className="p-3 rounded-xl bg-white/5 border border-white/10">
                            <div className="text-[10px] text-zinc-400">28d Organic Clicks</div>
                            <div className="text-xl font-extrabold text-emerald-300 font-mono mt-1">18,420</div>
                            <div className="text-[10px] text-emerald-400">+34.2% vs prev</div>
                          </div>
                          <div className="p-3 rounded-xl bg-white/5 border border-white/10">
                            <div className="text-[10px] text-zinc-400">Search Impressions</div>
                            <div className="text-xl font-extrabold text-cyan-300 font-mono mt-1">412.8K</div>
                            <div className="text-[10px] text-cyan-400">Top 10 queries</div>
                          </div>
                          <div className="p-3 rounded-xl bg-white/5 border border-white/10">
                            <div className="text-[10px] text-zinc-400">Live Visitors Now</div>
                            <div className="text-xl font-extrabold text-white font-mono mt-1 flex items-center gap-1.5">
                              <span className="w-2 h-2 rounded-full bg-emerald-400 animate-ping" /> 47
                            </div>
                            <div className="text-[10px] text-zinc-400">GA4 + 1st-Party</div>
                          </div>
                        </div>
                        <div className="h-24 rounded-xl bg-white/5 border border-white/10 p-3 flex items-end gap-2">
                          {[32, 40, 38, 52, 48, 64, 59, 73, 78, 86, 92, 100].map((h, i) => (
                            <div
                              key={i}
                              className="flex-1 rounded-t-md bg-gradient-to-t from-emerald-500/40 to-cyan-400/90"
                              style={{ height: `${h}%` }}
                            />
                          ))}
                        </div>
                      </div>
                      <div className="lg:col-span-5 space-y-3 text-left">
                        <div className="text-xs font-bold uppercase tracking-wider text-sky-400">Real Search &amp; Visitor Intelligence</div>
                        <h3 className="text-xl font-bold text-white">Live Google Search Console &amp; Real-Time Traffic</h3>
                        <p className="text-xs text-zinc-400 leading-relaxed">
                          Connect your GSC Google account in 1 click (or reuse your workspace Google connection instantly) to track clicks, CTR decay, striking-distance keywords, and exact real-time visitors by country and page.
                        </p>
                      </div>
                    </div>
                  )}

                  {heroTab === 'autopilot' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                      <div className="lg:col-span-7 rounded-2xl border border-emerald-500/35 bg-gradient-to-br from-[#071b18] via-[#0a1324] to-[#050912] p-5 space-y-2.5 text-left">
                        {[
                          { title: 'Fix 14 Missing Meta Descriptions & Duplicate H1s', priority: '94/100', status: 'Ready to Approve' },
                          { title: 'Publish Blog for Striking-Distance Keyword (#7 → #2)', priority: '91/100', status: 'Draft + Banner Ready' },
                          { title: 'Compress 9 Hero PNGs to WebP (Save 1.8 MB LCP)', priority: '88/100', status: '1-Click Kit Ready' },
                        ].map((row) => (
                          <div key={row.title} className="p-3 rounded-xl bg-white/5 border border-white/10 flex items-center justify-between gap-3">
                            <div>
                              <div className="text-xs font-bold text-white">{row.title}</div>
                              <div className="text-[10px] text-zinc-400 mt-0.5">Priority Score: <span className="text-emerald-300 font-mono">{row.priority}</span></div>
                            </div>
                            <span className="px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-400/30 text-[10px] font-bold text-emerald-300 shrink-0">
                              {row.status}
                            </span>
                          </div>
                        ))}
                      </div>
                      <div className="lg:col-span-5 space-y-3 text-left">
                        <div className="text-xs font-bold uppercase tracking-wider text-emerald-400">Permission-Gated Autopilot</div>
                        <h3 className="text-xl font-bold text-white">AI Recommends. You Approve. Production Stays Safe.</h3>
                        <p className="text-xs text-zinc-400 leading-relaxed">
                          Every technical fix, content publication, and speed optimization runs through transparent approval workflows with before/after snapshots, client sign-off links, and full rollback history.
                        </p>
                      </div>
                    </div>
                  )}
                </div>
              </div>
            </div>
          </div>
        </section>

        {/* ================================================================
         * EXECUTIVE IMPACT METRICS BAR
         * ================================================================ */}
        <section className="border-y border-zinc-800/80 bg-zinc-950/60">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 grid grid-cols-2 lg:grid-cols-4 gap-6 text-center">
            {[
              { value: '8+', label: 'Unified AI SEO Modules' },
              { value: 'Mobile + Web', label: 'Dual-Device Visual Speed Lab' },
              { value: '1-Click', label: 'Auto-Publish with Custom Banner' },
              { value: '100%', label: 'White-Label Multi-Tenant Ready' },
            ].map((stat) => (
              <div key={stat.label} className="space-y-1">
                <div className="text-2xl sm:text-3xl font-extrabold bg-gradient-to-r from-emerald-400 to-cyan-400 bg-clip-text text-transparent">
                  {stat.value}
                </div>
                <div className="text-xs font-medium text-zinc-400">{stat.label}</div>
              </div>
            ))}
          </div>
        </section>

        {/* ================================================================
         * PLATFORM FEATURES DEEP-DIVE SECTION
         * ================================================================ */}
        <section id="features" className="py-20 sm:py-28">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div className="text-center max-w-3xl mx-auto mb-14 space-y-3">
              <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-cyan-500/10 border border-cyan-500/30 text-[11px] font-bold uppercase tracking-wider text-cyan-400">
                <Layers className="w-3.5 h-3.5" /> Everything In One Workspace
              </div>
              <h2 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-zinc-100">
                Every SEO Tool You Need — Powered by Autonomous AI
              </h2>
              <p className="text-sm sm:text-base text-zinc-400 leading-relaxed">
                Replace disconnected crawlers, rank trackers, speed checkers, blog writers, and reporting spreadsheets with one cohesive SEO automation platform.
              </p>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
              {FEATURES.map((feat) => {
                const Icon = feat.icon;
                const colors = accentClasses(feat.accent);
                return (
                  <article
                    key={feat.title}
                    className="p-6 rounded-2xl bg-zinc-950 border border-zinc-800/85 hover:border-emerald-500/40 transition-all shadow-sm flex flex-col justify-between gap-4"
                  >
                    <div className="space-y-3.5">
                      <div className="flex items-center justify-between gap-3">
                        <div className={`w-11 h-11 rounded-xl border flex items-center justify-center ${colors.iconBox}`}>
                          <Icon className="w-5 h-5" />
                        </div>
                        <span className={`text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full border ${colors.badge}`}>
                          {feat.badge}
                        </span>
                      </div>
                      <h3 className="text-lg font-bold text-zinc-100">{feat.title}</h3>
                      <p className="text-xs sm:text-[13px] text-zinc-400 leading-relaxed">
                        {feat.description}
                      </p>
                    </div>

                    <ul className="pt-3 border-t border-zinc-800/70 grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px] text-zinc-300">
                      {feat.highlights.map((h) => (
                        <li key={h} className="flex items-start gap-1.5">
                          <CheckCircle2 className="w-3.5 h-3.5 text-emerald-400 shrink-0 mt-0.5" />
                          <span>{h}</span>
                        </li>
                      ))}
                    </ul>
                  </article>
                );
              })}
            </div>
          </div>
        </section>

        {/* ================================================================
         * HOW IT WORKS — 4-STEP AUTONOMOUS SEO PIPELINE
         * ================================================================ */}
        <section id="how-it-works" className="py-20 bg-zinc-950/70 border-y border-zinc-800/80">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div className="text-center max-w-3xl mx-auto mb-14 space-y-3">
              <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-[11px] font-bold uppercase tracking-wider text-emerald-400">
                <Zap className="w-3.5 h-3.5" /> 4-Step Workflow
              </div>
              <h2 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-zinc-100">
                From First Audit to Page-1 Growth in Minutes
              </h2>
              <p className="text-sm text-zinc-400">
                Built for speed, accuracy, and human-approved production safety.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
              {WORKFLOW_STEPS.map((item) => (
                <div
                  key={item.step}
                  className="p-6 rounded-2xl bg-zinc-900/60 border border-zinc-800/90 space-y-3 relative"
                >
                  <div className="text-3xl font-black font-mono bg-gradient-to-r from-emerald-400 to-cyan-400 bg-clip-text text-transparent">
                    {item.step}
                  </div>
                  <h3 className="text-base font-bold text-zinc-100">{item.title}</h3>
                  <p className="text-xs text-zinc-400 leading-relaxed">{item.desc}</p>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* ================================================================
         * TRANSPARENT PRICING SECTION (MATCHING REAL SAAS PLANS)
         * ================================================================ */}
        <section id="pricing" className="py-20 sm:py-28">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div className="text-center max-w-3xl mx-auto mb-10 space-y-3">
              <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-[11px] font-bold uppercase tracking-wider text-emerald-400">
                <Sparkles className="w-3.5 h-3.5" /> Transparent SaaS Pricing
              </div>
              <h2 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-zinc-100">
                Simple, Predictable Plans That Scale With You
              </h2>
              <p className="text-sm sm:text-base text-zinc-400">
                Whether you optimize 3 websites or run a 100-client SEO agency, every plan includes our core AI auditing, Speed Lab, and Search Console intelligence.
              </p>

              {/* Billing Cycle Toggle */}
              <div className="pt-4 inline-flex items-center p-1.5 rounded-2xl bg-zinc-950 border border-zinc-800">
                <button
                  type="button"
                  onClick={() => setBillingCycle('monthly')}
                  className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
                    billingCycle === 'monthly'
                      ? 'bg-emerald-500 text-zinc-950 shadow'
                      : 'text-zinc-400 hover:text-zinc-200'
                  }`}
                >
                  Monthly Billing
                </button>
                <button
                  type="button"
                  onClick={() => setBillingCycle('yearly')}
                  className={`px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 ${
                    billingCycle === 'yearly'
                      ? 'bg-emerald-500 text-zinc-950 shadow'
                      : 'text-zinc-400 hover:text-zinc-200'
                  }`}
                >
                  <span>Yearly Billing</span>
                  <span
                    className={`text-[10px] px-1.5 py-0.5 rounded-md font-extrabold ${
                      billingCycle === 'yearly'
                        ? 'bg-zinc-950/20 text-zinc-950'
                        : 'bg-emerald-500/15 text-emerald-400'
                    }`}
                  >
                    Save up to 20%
                  </span>
                </button>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5 items-stretch">
              {PRICING_PLANS.map((plan) => {
                const isFreePlan = plan.priceMonthly === 0;
                const displayPrice =
                  billingCycle === 'yearly' ? plan.priceYearlyPerMonth : plan.priceMonthly;
                return (
                  <div
                    key={plan.id}
                    className={`relative rounded-3xl p-6 flex flex-col justify-between transition ${
                      plan.popular
                        ? 'bg-gradient-to-b from-emerald-950/40 via-zinc-950 to-zinc-950 border-2 border-emerald-500/60 shadow-2xl shadow-emerald-950/30'
                        : 'bg-zinc-950 border border-zinc-800/90 shadow-lg'
                    }`}
                  >
                    {plan.popular && (
                      <div className="absolute -top-3.5 left-1/2 -translate-x-1/2 px-3.5 py-1 rounded-full bg-emerald-500 text-zinc-950 text-[10px] font-extrabold uppercase tracking-wider shadow-lg whitespace-nowrap">
                        Most Popular
                      </div>
                    )}

                    <div className="space-y-5">
                      <div>
                        <div className="flex items-center justify-between gap-2">
                          <h3 className="text-lg font-extrabold text-zinc-100">{plan.name}</h3>
                          {(billingCycle === 'yearly' || isFreePlan) && (
                            <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 whitespace-nowrap">
                              {plan.savingsBadge}
                            </span>
                          )}
                        </div>
                        <p className="text-xs text-zinc-400 mt-1.5 leading-relaxed">{plan.tagline}</p>
                      </div>

                      <div>
                        <div className="flex items-baseline gap-1.5">
                          <span className="text-4xl font-extrabold tracking-tight text-zinc-100 font-mono">
                            ${displayPrice}
                          </span>
                          <span className="text-xs text-zinc-400">{isFreePlan ? '/ forever' : '/ month'}</span>
                        </div>
                        <div className="text-[11px] text-zinc-500 mt-1">
                          {isFreePlan
                            ? 'No credit card required • Upgrade anytime'
                            : billingCycle === 'yearly'
                              ? `Billed $${plan.priceYearlyTotal.toLocaleString()} annually`
                              : `Or $${plan.priceYearlyTotal.toLocaleString()}/year (${plan.savingsBadge.toLowerCase()})`}
                        </div>
                      </div>

                      {/* Key Quotas Grid */}
                      <div className="grid grid-cols-2 gap-2 p-3 rounded-2xl bg-zinc-900/70 border border-zinc-800/80">
                        {plan.limits.map((lim) => (
                          <div key={lim.label} className="p-1.5">
                            <div className="text-[10px] text-zinc-500">{lim.label}</div>
                            <div className="text-xs font-bold text-zinc-100 mt-0.5">{lim.value}</div>
                          </div>
                        ))}
                      </div>

                      {/* Included Features */}
                      <ul className="space-y-2.5 text-xs text-zinc-300">
                        {plan.features.map((f) => (
                          <li key={f} className="flex items-start gap-2">
                            <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
                            <span>{f}</span>
                          </li>
                        ))}
                      </ul>
                    </div>

                    <div className="pt-7">
                      <button
                        type="button"
                        onClick={() => onOpenAuth('register')}
                        className={`w-full py-3 px-4 rounded-xl text-xs font-extrabold transition flex items-center justify-center gap-2 ${
                          plan.popular
                            ? 'bg-emerald-500 hover:bg-emerald-400 text-zinc-950 shadow-lg shadow-emerald-500/20'
                            : 'bg-zinc-900 hover:bg-zinc-800 border border-zinc-700 text-zinc-100'
                        }`}
                      >
                        <span>{plan.cta}</span>
                        <ArrowRight className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>

            <p className="text-center text-xs text-zinc-500 mt-8">
              All plans include HTTPS SSL encryption, AES-256 credential vaulting, role-based access control, and instant plan upgrades.
            </p>
          </div>
        </section>

        {/* ================================================================
         * SEO FAQ ACCORDION (SYNCED WITH FAQPage JSON-LD SCHEMA)
         * ================================================================ */}
        <section id="faq" className="py-20 bg-zinc-950/70 border-y border-zinc-800/80">
          <div className="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <div className="text-center mb-12 space-y-2.5">
              <h2 className="text-3xl font-extrabold tracking-tight text-zinc-100">
                Frequently Asked Questions
              </h2>
              <p className="text-sm text-zinc-400">
                Everything you need to know about Web SEO AI automation, security, and integrations.
              </p>
            </div>

            <div className="space-y-3">
              {FAQS.map((item, idx) => {
                const isOpen = openFaq === idx;
                return (
                  <div
                    key={item.q}
                    className="rounded-2xl bg-zinc-950 border border-zinc-800/90 overflow-hidden"
                  >
                    <button
                      type="button"
                      onClick={() => setOpenFaq(isOpen ? null : idx)}
                      aria-expanded={isOpen}
                      className="w-full px-5 py-4 text-left flex items-center justify-between gap-4 hover:bg-zinc-900/50 transition"
                    >
                      <span className="text-sm font-bold text-zinc-100">{item.q}</span>
                      <ChevronDown
                        className={`w-4 h-4 text-zinc-400 shrink-0 transition-transform duration-200 ${
                          isOpen ? 'rotate-180 text-emerald-400' : ''
                        }`}
                      />
                    </button>
                    {isOpen && (
                      <div className="px-5 pb-5 text-xs sm:text-[13px] text-zinc-400 leading-relaxed border-t border-zinc-800/60 pt-3.5">
                        {item.a}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        </section>

        {/* ================================================================
         * FINAL CALL TO ACTION BANNER
         * ================================================================ */}
        <section className="py-20">
          <div className="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <div className="relative overflow-hidden rounded-3xl border border-emerald-500/35 bg-gradient-to-br from-emerald-950/50 via-zinc-950 to-cyan-950/40 p-8 sm:p-12 text-center space-y-5 shadow-2xl">
              <img
                src="/brand/webseoai-icon.png"
                alt="Web SEO AI"
                className="w-14 h-14 object-contain mx-auto drop-shadow-[0_0_24px_rgba(34,211,238,0.4)]"
              />
              <h2 className="text-2xl sm:text-4xl font-extrabold text-zinc-100">
                Ready to Put Your Organic Growth on AI Autopilot?
              </h2>
              <p className="text-sm text-zinc-300 max-w-xl mx-auto leading-relaxed">
                Connect your website in 30 seconds, run a live Dual-Device Speed &amp; Technical SEO scan, and publish your first AI-crafted blog post today.
              </p>
              <div className="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
                <button
                  type="button"
                  onClick={() => onOpenAuth('register')}
                  className="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-zinc-950 font-extrabold text-sm shadow-xl shadow-emerald-500/25 transition"
                >
                  <span>Start Free Workspace</span>
                  <ArrowRight className="w-4 h-4" />
                </button>
                <button
                  type="button"
                  onClick={() => onOpenAuth('login')}
                  className="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-2xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-700 text-zinc-100 font-semibold text-sm transition"
                >
                  <span>Sign In to Dashboard</span>
                </button>
              </div>
            </div>
          </div>
        </section>
      </main>

      {/* Semantic Footer */}
      <footer className="border-t border-zinc-800/80 bg-zinc-950/80">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex flex-col md:flex-row items-center justify-between gap-6">
          <div className="flex items-center gap-3">
            <img
              src="/brand/webseoai-icon.png"
              alt="Web SEO AI"
              className="w-8 h-8 object-contain"
            />
            <div>
              <div className="text-sm font-bold text-zinc-100">Web SEO AI</div>
              <div className="text-[11px] text-zinc-500">
                Autonomous SEO Automation Platform by Techboloy
              </div>
            </div>
          </div>

          <div className="flex flex-wrap items-center justify-center gap-5 text-xs text-zinc-400">
            <a href="#features" className="hover:text-zinc-200 transition">Features</a>
            <a href="#how-it-works" className="hover:text-zinc-200 transition">How It Works</a>
            <a href="#pricing" className="hover:text-zinc-200 transition">Pricing</a>
            <a href="#faq" className="hover:text-zinc-200 transition">FAQ</a>
            <Link href="/privacy" className="hover:text-emerald-400 transition">Privacy Policy</Link>
            <Link href="/terms" className="hover:text-emerald-400 transition">Terms of Service</Link>
          </div>

          <div className="text-[11px] text-zinc-500">
            &copy; {new Date().getFullYear()} Web SEO AI • Techboloy
          </div>
        </div>
      </footer>
    </div>
  );
}
