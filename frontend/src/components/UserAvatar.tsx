'use client';

import React, { useState, useEffect } from 'react';

interface UserAvatarProps {
  name?: string | null;
  avatarUrl?: string | null;
  planId?: string | null;
  size?: 'sm' | 'md' | 'lg' | 'xl';
  className?: string;
}

const SIZE_MAP = {
  sm: { outer: 'w-9 h-9', pad: 'p-[2.5px]', gap: 'p-[1.5px]', text: 'text-xs' },
  md: { outer: 'w-10 h-10', pad: 'p-[3px]', gap: 'p-[2px]', text: 'text-xs' },
  lg: { outer: 'w-12 h-12', pad: 'p-[3px]', gap: 'p-[2px]', text: 'text-sm' },
  xl: { outer: 'w-[88px] h-[88px]', pad: 'p-[4px]', gap: 'p-[3px]', text: 'text-2xl' },
};

function getProRingTheme(planId?: string | null): {
  isPro: boolean;
  conic: string;
  glow: string;
} {
  const id = (planId || 'free').toLowerCase();

  if (id === 'starter') {
    return {
      isPro: true,
      conic: 'conic-gradient(from 0deg, #2563eb, #38bdf8, #818cf8, #22d3ee, #2563eb)',
      glow: '0 0 16px rgba(56, 189, 248, 0.55), 0 0 28px rgba(59, 130, 246, 0.35)',
    };
  }

  if (id === 'agency_pro' || id === 'agency' || id === 'pro') {
    return {
      isPro: true,
      conic: 'conic-gradient(from 0deg, #4285f4, #a78bfa, #38bdf8, #10b981, #4285f4)',
      glow: '0 0 18px rgba(99, 102, 241, 0.62), 0 0 32px rgba(56, 189, 248, 0.42)',
    };
  }

  if (id === 'enterprise') {
    return {
      isPro: true,
      conic: 'conic-gradient(from 0deg, #6366f1, #c084fc, #f472b6, #38bdf8, #6366f1)',
      glow: '0 0 20px rgba(192, 132, 252, 0.65), 0 0 34px rgba(99, 102, 241, 0.45)',
    };
  }

  if (id === 'agency_internal') {
    return {
      isPro: true,
      conic: 'conic-gradient(from 0deg, #4285f4, #b794f4, #38bdf8, #10b981, #4285f4)',
      glow: '0 0 18px rgba(96, 165, 250, 0.65), 0 0 32px rgba(167, 139, 250, 0.45)',
    };
  }

  return { isPro: false, conic: '', glow: '' };
}

export function UserAvatar({
  name,
  avatarUrl,
  planId,
  size = 'md',
  className = '',
}: UserAvatarProps) {
  const [imgFailed, setImgFailed] = useState(false);

  useEffect(() => {
    setImgFailed(false);
  }, [avatarUrl]);

  const dims = SIZE_MAP[size];
  const ring = getProRingTheme(planId);
  const initial = (name || 'U').trim().charAt(0).toUpperCase() || 'U';

  const innerContent =
    avatarUrl && !imgFailed ? (
      // eslint-disable-next-line @next/next/no-img-element
      <img
        src={avatarUrl}
        alt={name || 'User'}
        referrerPolicy="no-referrer"
        onError={() => setImgFailed(true)}
        className="w-full h-full rounded-full object-cover bg-zinc-800 block"
      />
    ) : (
      <div
        className={`w-full h-full rounded-full bg-zinc-800 flex items-center justify-center font-bold text-zinc-100 ${dims.text}`}
      >
        {initial}
      </div>
    );

  if (!ring.isPro) {
    return (
      <div
        className={`relative rounded-full shrink-0 border border-zinc-700 overflow-hidden bg-zinc-800 ${dims.outer} ${className}`}
      >
        {innerContent}
      </div>
    );
  }

  return (
    <div
      className={`relative rounded-full shrink-0 select-none ${dims.outer} ${className}`}
      style={{ boxShadow: ring.glow }}
    >
      {/* Rotating Luminous Google-Pro Conic Gradient Ring */}
      <span
        aria-hidden="true"
        className="pro-avatar-orbit absolute inset-0 rounded-full"
        style={{ background: ring.conic }}
      />
      {/* Crisp Inner Separator Ring + Upright Profile Image */}
      <div className={`relative w-full h-full rounded-full ${dims.pad}`}>
        <div className={`w-full h-full rounded-full bg-zinc-950 ${dims.gap} overflow-hidden`}>
          {innerContent}
        </div>
      </div>
    </div>
  );
}
