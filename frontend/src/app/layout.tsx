import type { Metadata } from 'next';
import './globals.css';
import { Providers } from './providers';

export const metadata: Metadata = {
  metadataBase: new URL('https://webseoai.techboloy.com'),
  title: {
    default: 'Web SEO AI — Autonomous AI SEO Automation, Content Studio & Speed Lab',
    template: '%s | Web SEO AI',
  },
  description:
    'All-in-one AI-powered SEO automation platform for brands and agencies. Run deep technical SEO audits, dual-device Core Web Vitals speed scans, Google Search Console intelligence, AI blog & custom banner generation with 1-click publishing, and white-label reports.',
  keywords: [
    'AI SEO platform',
    'SEO automation software',
    'technical SEO audit tool',
    'Core Web Vitals speed optimizer',
    'AI blog writer with auto publish',
    'Google Search Console analytics',
    'SERP rank tracker',
    'white-label SEO agency platform',
    'Web SEO AI',
    'Techboloy',
  ],
  authors: [{ name: 'Web SEO AI by Techboloy', url: 'https://webseoai.techboloy.com' }],
  creator: 'Techboloy',
  publisher: 'Web SEO AI',
  alternates: {
    canonical: 'https://webseoai.techboloy.com',
  },
  robots: {
    index: true,
    follow: true,
    googleBot: {
      index: true,
      follow: true,
      'max-image-preview': 'large',
      'max-snippet': -1,
      'max-video-preview': -1,
    },
  },
  icons: {
    icon: [
      { url: '/favicon.ico', sizes: 'any' },
      { url: '/favicon-32x32.png', sizes: '32x32', type: 'image/png' },
      { url: '/favicon-16x16.png', sizes: '16x16', type: 'image/png' },
      { url: '/icon.png', sizes: '192x192', type: 'image/png' },
    ],
    shortcut: ['/favicon.ico'],
    apple: [{ url: '/apple-touch-icon.png', sizes: '180x180', type: 'image/png' }],
  },
  openGraph: {
    type: 'website',
    locale: 'en_US',
    url: 'https://webseoai.techboloy.com',
    siteName: 'Web SEO AI',
    title: 'Web SEO AI — Autonomous AI SEO Automation, Content Studio & Speed Lab',
    description:
      'Audit websites visually, optimize Mobile + Desktop Core Web Vitals, sync Google Search Console, generate SEO blog posts with custom topic banners, and publish in 1 click.',
    images: [
      {
        url: '/brand/webseoai-logo.png',
        width: 840,
        height: 280,
        alt: 'Web SEO AI — AI-Powered SEO Automation Platform',
      },
    ],
  },
  twitter: {
    card: 'summary_large_image',
    title: 'Web SEO AI — Autonomous AI SEO Automation Platform',
    description:
      'All-in-one AI SEO auditing, dual-device speed lab, Search Console analytics, AI blog & banner studio, and 1-click CMS publishing.',
    images: ['/brand/webseoai-logo.png'],
  },
};

const themeInitScript = `
(function() {
  try {
    var saved = localStorage.getItem('web_seo_ai_theme');
    var pref = (saved === 'light' || saved === 'dark' || saved === 'system') ? saved : 'dark';
    var resolved = pref === 'system'
      ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
      : pref;
    document.documentElement.classList.remove('light', 'dark');
    document.documentElement.classList.add(resolved);
    document.documentElement.dataset.theme = resolved;
    document.documentElement.style.colorScheme = resolved;
  } catch (e) {}
})();
`;

export default function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <html lang="en" className="dark h-full antialiased bg-black text-zinc-100" suppressHydrationWarning>
      <head>
        <script dangerouslySetInnerHTML={{ __html: themeInitScript }} />
      </head>
      <body className="min-h-full flex flex-col font-sans selection:bg-emerald-500/20 selection:text-emerald-300">
        <Providers>{children}</Providers>
      </body>
    </html>
  );
}
