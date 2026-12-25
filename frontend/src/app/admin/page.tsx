'use client';

import React, { useState, useEffect, useCallback } from 'react';
import Link from 'next/link';
import {
  Shield,
  Lock,
  Mail,
  Eye,
  EyeOff,
  RefreshCw,
  LogOut,
  Activity,
  CreditCard,
  Users,
  UserPlus,
  History,
  Building2,
  KeyRound,
  Sliders,
  Crown,
  Menu,
  X,
  ArrowUpRight,
  AlertCircle,
} from 'lucide-react';
import { adminApi } from '@/lib/adminApi';
import { api } from '@/lib/api';
import { useToast } from '@/context/ToastContext';
import { User } from '@/types';
import { AdminPanelView, AdminTab } from '@/components/AdminPanelView';
import { ThemeToggle } from '@/components/ThemeToggle';

const ADMIN_NAV: Array<{ id: AdminTab; label: string; icon: React.ComponentType<{ className?: string }> }> = [
  { id: 'overview', label: 'Overview & Telemetry', icon: Activity },
  { id: 'payments', label: 'bKash Payments', icon: CreditCard },
  { id: 'users', label: 'Users & Plan Manager', icon: Users },
  { id: 'admins', label: 'Admin Accounts', icon: UserPlus },
  { id: 'activity', label: 'Live Activity & History', icon: History },
  { id: 'workspaces', label: 'Workspaces & Websites', icon: Building2 },
  { id: 'keys', label: 'SERP & API Key Pool', icon: KeyRound },
  { id: 'settings', label: 'Settings & bKash', icon: Sliders },
];

export default function StandaloneAdminPortalPage() {
  const toast = useToast();

  const [adminUser, setAdminUser] = useState<User | null>(null);
  const [checkingSession, setCheckingSession] = useState(true);
  const [activeTab, setActiveTab] = useState<AdminTab>('overview');
  const [pendingPaymentsCount, setPendingPaymentsCount] = useState(0);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  // Admin Login Form state
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [loggingIn, setLoggingIn] = useState(false);
  const [loginError, setLoginError] = useState<string | null>(null);
  const [hasExistingSuperAdminToken, setHasExistingSuperAdminToken] = useState(false);

  const verifyAdminSession = useCallback(async () => {
    setCheckingSession(true);
    try {
      const token = adminApi.getToken();
      if (!token) {
        // Check if browser already has a main-app Super Admin session to offer a quick bridge
        const mainToken = api.getToken();
        if (mainToken) {
          const checkMain = await api.get<{ user: User }>('/auth/me');
          if (checkMain.success && checkMain.data?.user?.is_super_admin) {
            setHasExistingSuperAdminToken(true);
          }
        }
        setAdminUser(null);
        return;
      }

      const res = await adminApi.get<{ admin: User; pending_payments_count: number }>('/admin/auth/me');
      if (res.success && res.data?.admin) {
        setAdminUser(res.data.admin);
        setPendingPaymentsCount(res.data.pending_payments_count ?? 0);
      } else {
        adminApi.setToken(null);
        setAdminUser(null);
      }
    } finally {
      setCheckingSession(false);
    }
  }, []);

  useEffect(() => {
    verifyAdminSession();
  }, [verifyAdminSession]);

  const handleAdminLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoginError(null);
    setLoggingIn(true);
    try {
      const res = await adminApi.post<{
        admin: User;
        token: string;
        pending_payments_count: number;
      }>('/admin/auth/login', {
        email: email.trim().toLowerCase(),
        password,
      });

      if (res.success && res.data?.token) {
        adminApi.setToken(res.data.token);
        setAdminUser(res.data.admin);
        setPendingPaymentsCount(res.data.pending_payments_count ?? 0);
        setPassword('');
        toast.success(`Welcome to Super Admin Portal, ${res.data.admin.name}!`);
      } else {
        const msg = res.error?.message || 'Invalid Super Admin credentials.';
        setLoginError(msg);
      }
    } finally {
      setLoggingIn(false);
    }
  };

  const handleContinueWithExistingSuperAdmin = async () => {
    const mainToken = api.getToken();
    if (!mainToken) return;
    adminApi.setToken(mainToken);
    await verifyAdminSession();
    toast.success('Authenticated into Super Admin Portal! You can set your standalone Admin password under Admin Accounts.');
  };

  const handleAdminLogout = async () => {
    try {
      await adminApi.post('/admin/auth/logout');
    } catch {
      // ignore network error on logout
    } finally {
      adminApi.setToken(null);
      setAdminUser(null);
      toast.info('Signed out of Super Admin Portal.');
    }
  };

  if (checkingSession) {
    return (
      <div className="min-h-screen bg-black flex flex-col items-center justify-center gap-3 text-zinc-400">
        <img src="/brand/webseoai-icon.png" alt="Web SEO AI" className="w-14 h-14 object-contain" />
        <RefreshCw className="w-5 h-5 animate-spin text-emerald-400" />
        <span className="text-xs font-mono uppercase tracking-wider text-zinc-500">
          Verifying Super Admin Session...
        </span>
      </div>
    );
  }

  /* ==========================================================================
   * STANDALONE ADMIN PORTAL LOGIN SCREEN (EMAIL + PASSWORD)
   * ========================================================================== */
  if (!adminUser) {
    return (
      <div className="min-h-screen bg-black text-zinc-100 flex flex-col items-center justify-center p-4 relative overflow-hidden">
        <div className="pointer-events-none absolute -top-40 left-1/2 -translate-x-1/2 w-[560px] h-[300px] bg-emerald-500/10 blur-[120px] rounded-full" />

        <div className="w-full max-w-md space-y-6 relative">
          <div className="text-center space-y-3">
            <div className="inline-flex bg-[#040712] border border-zinc-800 rounded-2xl px-4 py-2.5 shadow-xl">
              <img
                src="/brand/webseoai-logo.png"
                alt="Web SEO AI"
                className="h-10 w-auto object-contain"
              />
            </div>
            <div className="flex items-center justify-center gap-2">
              <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-500/15 border border-amber-500/35 text-[11px] font-bold uppercase tracking-wider text-amber-300">
                <Shield className="w-3.5 h-3.5" />
                Super Admin Portal
              </span>
            </div>
            <p className="text-xs text-zinc-400">
              Restricted platform administration for <span className="font-mono text-zinc-300">webseoai.techboloy.com/admin</span>
            </p>
          </div>

          <div className="p-7 rounded-2xl bg-zinc-950 border border-zinc-800 shadow-2xl space-y-5">
            <div>
              <h1 className="text-lg font-extrabold text-zinc-100">Admin Sign In</h1>
              <p className="text-xs text-zinc-400 mt-0.5">
                Sign in with your Super Administrator email and password.
              </p>
            </div>

            {loginError && (
              <div className="p-3.5 rounded-xl bg-rose-950/40 border border-rose-500/40 text-xs text-rose-300 flex items-start gap-2">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                <span>{loginError}</span>
              </div>
            )}

            <form onSubmit={handleAdminLogin} className="space-y-4">
              <div>
                <label className="block text-xs font-semibold text-zinc-300 mb-1.5">
                  Admin Email Address
                </label>
                <div className="relative">
                  <Mail className="w-4 h-4 text-zinc-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="email"
                    required
                    autoComplete="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="admin@techboloy.com"
                    className="w-full pl-10 pr-3.5 py-2.5 rounded-xl bg-zinc-900 border border-zinc-800 text-sm text-zinc-100 focus:outline-none focus:border-emerald-500"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-zinc-300 mb-1.5">
                  Admin Password
                </label>
                <div className="relative">
                  <Lock className="w-4 h-4 text-zinc-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type={showPassword ? 'text' : 'password'}
                    required
                    autoComplete="current-password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="Enter admin password"
                    className="w-full pl-10 pr-10 py-2.5 rounded-xl bg-zinc-900 border border-zinc-800 text-sm text-zinc-100 focus:outline-none focus:border-emerald-500"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword(!showPassword)}
                    className="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-500 hover:text-zinc-300"
                  >
                    {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                  </button>
                </div>
              </div>

              <button
                type="submit"
                disabled={loggingIn}
                className="w-full py-2.5 px-4 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-zinc-950 text-sm font-extrabold transition flex items-center justify-center gap-2 shadow-lg shadow-emerald-500/20"
              >
                {loggingIn ? (
                  <>
                    <RefreshCw className="w-4 h-4 animate-spin" />
                    <span>Authenticating...</span>
                  </>
                ) : (
                  <>
                    <Shield className="w-4 h-4" />
                    <span>Sign In to Admin Portal</span>
                  </>
                )}
              </button>
            </form>

            {hasExistingSuperAdminToken && (
              <div className="pt-4 border-t border-zinc-800 space-y-2">
                <div className="text-[11px] text-zinc-400 text-center">
                  Signed in via Google as Super Admin? Continue once to set your Admin password or create new Admin accounts:
                </div>
                <button
                  type="button"
                  onClick={handleContinueWithExistingSuperAdmin}
                  className="w-full py-2 px-3 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-700 text-xs font-semibold text-emerald-300 transition"
                >
                  Continue with Verified Super Admin Session →
                </button>
              </div>
            )}
          </div>

          <div className="flex items-center justify-between text-xs text-zinc-500 px-1">
            <Link href="/" className="hover:text-zinc-300 transition">
              ← Return to Web SEO AI App
            </Link>
            <ThemeToggle variant="compact" />
          </div>
        </div>
      </div>
    );
  }

  /* ==========================================================================
   * STANDALONE SUPER ADMIN PORTAL SHELL (/admin)
   * ========================================================================== */
  return (
    <div className="min-h-screen bg-black text-zinc-100 flex">
      {/* Mobile Sidebar Backdrop */}
      {mobileMenuOpen && (
        <div
          onClick={() => setMobileMenuOpen(false)}
          className="fixed inset-0 bg-black/70 backdrop-blur-sm z-40 lg:hidden"
        />
      )}

      {/* Dedicated Admin Left Sidebar */}
      <aside
        className={`fixed top-0 bottom-0 left-0 z-50 w-72 bg-zinc-950 border-r border-zinc-800/80 flex flex-col transition-transform duration-300 lg:translate-x-0 ${
          mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="h-[72px] px-4 border-b border-zinc-800/80 flex items-center justify-between gap-2">
          <div className="bg-[#040712] border border-zinc-800 rounded-xl px-2.5 py-1.5">
            <img src="/brand/webseoai-logo.png" alt="Web SEO AI" className="h-8 w-auto object-contain" />
          </div>
          <span className="px-2 py-0.5 rounded-md bg-amber-500/15 text-amber-300 border border-amber-500/35 text-[10px] font-extrabold uppercase tracking-wider">
            ADMIN
          </span>
          <button
            type="button"
            onClick={() => setMobileMenuOpen(false)}
            className="lg:hidden p-1.5 text-zinc-400 hover:text-zinc-100"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        <nav className="flex-1 p-3 space-y-1 overflow-y-auto">
          <div className="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-zinc-500">
            Control Center
          </div>
          {ADMIN_NAV.map((item) => {
            const Icon = item.icon;
            const active = activeTab === item.id;
            return (
              <button
                key={item.id}
                type="button"
                onClick={() => {
                  setActiveTab(item.id);
                  setMobileMenuOpen(false);
                }}
                className={`w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition ${
                  active
                    ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/35'
                    : 'text-zinc-400 hover:text-zinc-100 hover:bg-zinc-900/70'
                }`}
              >
                <span className="flex items-center gap-2.5">
                  <Icon className="w-4 h-4" />
                  <span>{item.label}</span>
                </span>
                {item.id === 'payments' && pendingPaymentsCount > 0 && (
                  <span className="px-2 py-0.5 rounded-full bg-[#E2136E] text-white text-[10px] font-extrabold">
                    {pendingPaymentsCount}
                  </span>
                )}
              </button>
            );
          })}
        </nav>

        <div className="p-4 border-t border-zinc-800/80 space-y-3">
          <ThemeToggle variant="segmented" />

          <div className="p-2.5 rounded-xl bg-zinc-900/70 border border-zinc-800 flex items-center justify-between gap-2">
            <div className="flex items-center gap-2.5 min-w-0">
              <div className="w-8 h-8 rounded-full bg-amber-500/15 border border-amber-500/35 flex items-center justify-center text-xs font-extrabold text-amber-300 shrink-0">
                {adminUser.name?.charAt(0)?.toUpperCase() || 'A'}
              </div>
              <div className="min-w-0">
                <div className="text-xs font-bold text-zinc-100 truncate">{adminUser.name}</div>
                <div className="text-[10px] text-amber-300 font-semibold flex items-center gap-1">
                  <Crown className="w-2.5 h-2.5" /> Super Admin
                </div>
              </div>
            </div>
            <button
              type="button"
              onClick={handleAdminLogout}
              title="Sign out of Admin Portal"
              className="p-1.5 rounded-lg text-zinc-400 hover:text-rose-400 hover:bg-zinc-800 transition shrink-0"
            >
              <LogOut className="w-4 h-4" />
            </button>
          </div>

          <Link
            href="/"
            className="w-full py-2 px-3 rounded-xl bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-[11px] font-semibold text-zinc-300 flex items-center justify-center gap-1.5 transition"
          >
            <span>Open Main User App</span>
            <ArrowUpRight className="w-3.5 h-3.5" />
          </Link>
        </div>
      </aside>

      {/* Main Content Area */}
      <div className="flex-1 lg:pl-72 flex flex-col min-w-0">
        <header className="sticky top-0 z-30 h-16 px-4 sm:px-6 border-b border-zinc-800/80 bg-zinc-950/90 backdrop-blur-xl flex items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileMenuOpen(true)}
              className="lg:hidden p-2 rounded-xl bg-zinc-900 border border-zinc-800 text-zinc-300"
            >
              <Menu className="w-4 h-4" />
            </button>
            <div>
              <h1 className="text-sm sm:text-base font-extrabold text-zinc-100">
                {ADMIN_NAV.find((n) => n.id === activeTab)?.label || 'Super Admin Portal'}
              </h1>
              <p className="text-[11px] text-zinc-400 hidden sm:block">
                Standalone Executive Admin Console • webseoai.techboloy.com/admin
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            {pendingPaymentsCount > 0 && activeTab !== 'payments' && (
              <button
                type="button"
                onClick={() => setActiveTab('payments')}
                className="px-3 py-1.5 rounded-xl bg-[#E2136E] hover:bg-[#c40f5e] text-white text-xs font-bold inline-flex items-center gap-1.5 transition"
              >
                <CreditCard className="w-3.5 h-3.5" />
                <span>{pendingPaymentsCount} Pending bKash</span>
              </button>
            )}
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
          <AdminPanelView
            adminUser={adminUser}
            apiClient={adminApi}
            controlledTab={activeTab}
            onTabChange={setActiveTab}
            onPendingPaymentsChange={setPendingPaymentsCount}
            hideInternalNav
          />
        </main>
      </div>
    </div>
  );
}
