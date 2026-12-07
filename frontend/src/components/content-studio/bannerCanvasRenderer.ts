import { ArticleBannerConfig } from '@/types';

export type BannerGraphicTheme = NonNullable<ArticleBannerConfig['graphic_theme']>;

export function detectGraphicThemeFromTopic(text: string): BannerGraphicTheme {
  const lower = (text || '').toLowerCase();
  if (/baby|nanny|child|newborn|infant|pediatric|babysit|maternity|mother/.test(lower)) {
    return 'baby_nanny';
  }
  if (/ambulance|medical transport|hospital escort|patient transfer|clinic transfer|escort/.test(lower)) {
    return 'medical_transport';
  }
  if (/physio|rehab|mobility|stroke recovery|exercise therapy|occupational/.test(lower)) {
    return 'physiotherapy';
  }
  if (/home nurs|post-?surgery|post-?op|icu|injection|catheter|wound care|clinical nurse|nursing care/.test(lower)) {
    return 'home_nursing';
  }
  if (/elder|senior|aging parent|dementia|alzheimer|old age|geriatric|caregiver/.test(lower)) {
    return 'elderly_care';
  }
  if (/nurse|medical|health|patient|hospital|clinic|doctor|therapy|caremate/.test(lower)) {
    return 'healthcare';
  }
  if (/cost|price|pricing|rate|rates|fee|budget|salary|afford/.test(lower)) {
    return 'pricing_guide';
  }
  if (/handyman|plumb|repair|clean|electric|hvac|carpenter|paint|renovat|roof|moving|home service/.test(lower)) {
    return 'home_service';
  }
  if (/real estate|property|apartment|flat|rent|mortgage|housing|interior/.test(lower)) {
    return 'real_estate';
  }
  if (/seo|keyword|google|traffic|ranking|marketing|backlink|content|analytics|agency/.test(lower)) {
    return 'seo_growth';
  }
  if (/shop|store|buy|product|ecommerce|fashion|delivery|clothing|gadget/.test(lower)) {
    return 'ecommerce';
  }
  if (/loan|finance|tax|invest|accounting|bank|insurance/.test(lower)) {
    return 'finance';
  }
  if (/\bai\b|software|saas|app|code|cloud|developer|tech|automation/.test(lower)) {
    return 'tech_ai';
  }
  return 'editorial';
}

export function getTopicPalette(theme: BannerGraphicTheme): { primary: string; accent: string; background: string } {
  const map: Record<BannerGraphicTheme, { primary: string; accent: string; background: string }> = {
    elderly_care: { primary: '#0d9488', accent: '#10b981', background: '#061a23' },
    baby_nanny: { primary: '#f43f5e', accent: '#f59e0b', background: '#1c1018' },
    home_nursing: { primary: '#0284c7', accent: '#06b6d4', background: '#071829' },
    medical_transport: { primary: '#10b981', accent: '#0ea5e9', background: '#061922' },
    physiotherapy: { primary: '#8b5cf6', accent: '#14b8a6', background: '#111026' },
    healthcare: { primary: '#10b981', accent: '#0ea5e9', background: '#071a20' },
    pricing_guide: { primary: '#10b981', accent: '#eab308', background: '#0b1915' },
    home_service: { primary: '#f59e0b', accent: '#3b82f6', background: '#141210' },
    real_estate: { primary: '#0d9488', accent: '#f59e0b', background: '#0c181d' },
    seo_growth: { primary: '#10b981', accent: '#06b6d4', background: '#06141a' },
    ecommerce: { primary: '#a855f7', accent: '#ec4899', background: '#160d24' },
    finance: { primary: '#eab308', accent: '#10b981', background: '#12150e' },
    tech_ai: { primary: '#06b6d4', accent: '#6366f1', background: '#080c1f' },
    editorial: { primary: '#10b981', accent: '#3b82f6', background: '#09090b' },
  };
  return map[theme] || map.editorial;
}

function hashString(input: string): number {
  let h = 2166136261;
  for (let i = 0; i < input.length; i++) {
    h ^= input.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return Math.abs(h);
}

function drawRoundedRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number
) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

function wrapLines(ctx: CanvasRenderingContext2D, text: string, maxWidth: number, maxLines: number): string[] {
  const words = (text || '').trim().split(/\s+/);
  const lines: string[] = [];
  let current = '';

  for (const word of words) {
    const test = current ? `${current} ${word}` : word;
    if (ctx.measureText(test).width > maxWidth && current) {
      lines.push(current);
      current = word;
      if (lines.length === maxLines - 1) break;
    } else {
      current = test;
    }
  }
  if (current) lines.push(current);
  return lines.slice(0, maxLines);
}

function drawHeart(ctx: CanvasRenderingContext2D, cx: number, cy: number, size: number) {
  ctx.beginPath();
  ctx.moveTo(cx, cy + size * 0.35);
  ctx.bezierCurveTo(cx - size * 0.9, cy - size * 0.25, cx - size * 0.55, cy - size * 0.95, cx, cy - size * 0.35);
  ctx.bezierCurveTo(cx + size * 0.55, cy - size * 0.95, cx + size * 0.9, cy - size * 0.25, cx, cy + size * 0.35);
  ctx.closePath();
}

function drawStar(ctx: CanvasRenderingContext2D, cx: number, cy: number, rOuter: number, rInner: number) {
  ctx.beginPath();
  for (let i = 0; i < 10; i++) {
    const r = i % 2 === 0 ? rOuter : rInner;
    const angle = (Math.PI / 5) * i - Math.PI / 2;
    const x = cx + Math.cos(angle) * r;
    const y = cy + Math.sin(angle) * r;
    if (i === 0) ctx.moveTo(x, y);
    else ctx.lineTo(x, y);
  }
  ctx.closePath();
}

/**
 * Draws rich, topic-specific editorial illustration artwork on the right focal area of the 1200x630 banner.
 * Each of the 14 themes has a distinct visual scene, floating metric chips, and per-title subtle variation.
 */
function drawTopicGraphicArtwork(
  ctx: CanvasRenderingContext2D,
  theme: BannerGraphicTheme,
  primary: string,
  accent: string,
  isLight: boolean,
  seed: number
) {
  const cx = 955;
  const cy = 315;

  ctx.save();

  // Dynamic ambient radial glow
  const glow = ctx.createRadialGradient(cx + ((seed % 3) - 1) * 18, cy - 10, 24, cx, cy, 240);
  glow.addColorStop(0, primary + (isLight ? '38' : '55'));
  glow.addColorStop(0.55, accent + (isLight ? '1d' : '2c'));
  glow.addColorStop(1, 'transparent');
  ctx.fillStyle = glow;
  ctx.beginPath();
  ctx.arc(cx, cy, 240, 0, Math.PI * 2);
  ctx.fill();

  // Subtle decorative orbit rings
  ctx.strokeStyle = isLight ? 'rgba(15,23,42,0.08)' : 'rgba(255,255,255,0.11)';
  ctx.lineWidth = 1.5;
  ctx.beginPath();
  ctx.arc(cx, cy, 175, 0, Math.PI * 2);
  ctx.stroke();
  ctx.setLineDash([7, 9]);
  ctx.beginPath();
  ctx.arc(cx, cy, 212, 0, Math.PI * 2);
  ctx.stroke();
  ctx.setLineDash([]);

  // Floating glass card container
  drawRoundedRect(ctx, cx - 165, cy - 150, 330, 300, 28);
  ctx.fillStyle = isLight ? 'rgba(255,255,255,0.94)' : 'rgba(12, 20, 34, 0.78)';
  ctx.fill();
  ctx.strokeStyle = isLight ? primary + '45' : 'rgba(255,255,255,0.18)';
  ctx.lineWidth = 2;
  ctx.stroke();

  // Top subtle card highlight bar
  const topBar = ctx.createLinearGradient(cx - 140, cy - 150, cx + 140, cy - 150);
  topBar.addColorStop(0, primary);
  topBar.addColorStop(1, accent);
  ctx.fillStyle = topBar;
  drawRoundedRect(ctx, cx - 95, cy - 150, 190, 5, 3);
  ctx.fill();

  const fgMain = isLight ? '#0f172a' : '#ffffff';
  const fgMuted = isLight ? '#475569' : '#cbd5e1';

  const drawLabelChip = (label: string) => {
    drawRoundedRect(ctx, cx - 135, cy + 96, 270, 34, 17);
    ctx.fillStyle = isLight ? primary + '18' : primary + '28';
    ctx.fill();
    ctx.strokeStyle = primary + '70';
    ctx.lineWidth = 1.2;
    ctx.stroke();
    ctx.fillStyle = isLight ? '#0f172a' : '#f8fafc';
    ctx.font = '700 12px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(label, cx, cy + 117);
    ctx.textAlign = 'left';
  };

  if (theme === 'elderly_care') {
    // Warm Home Silhouette + Embracing Heart + Verified Care Badge
    const roofGrad = ctx.createLinearGradient(cx - 95, cy - 110, cx + 95, cy + 50);
    roofGrad.addColorStop(0, primary);
    roofGrad.addColorStop(1, accent);
    ctx.strokeStyle = roofGrad;
    ctx.lineWidth = 11;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.beginPath();
    ctx.moveTo(cx - 96, cy - 28);
    ctx.lineTo(cx, cy - 102);
    ctx.lineTo(cx + 96, cy - 28);
    ctx.stroke();

    // Home wall body
    drawRoundedRect(ctx, cx - 72, cy - 32, 144, 96, 18);
    ctx.fillStyle = isLight ? primary + '14' : 'rgba(13,148,136,0.18)';
    ctx.fill();
    ctx.strokeStyle = primary + '65';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Glowing Care Heart inside home
    const hGrad = ctx.createLinearGradient(cx - 45, cy - 30, cx + 45, cy + 45);
    hGrad.addColorStop(0, primary);
    hGrad.addColorStop(1, accent);
    ctx.fillStyle = hGrad;
    drawHeart(ctx, cx, cy + 18, 56);
    ctx.fill();

    // White checkmark inside heart
    ctx.beginPath();
    ctx.moveTo(cx - 17, cy + 8);
    ctx.lineTo(cx - 4, cy + 21);
    ctx.lineTo(cx + 20, cy - 5);
    ctx.strokeStyle = '#ffffff';
    ctx.lineWidth = 6;
    ctx.stroke();

    // Floating 24/7 verified badge
    drawRoundedRect(ctx, cx + 52, cy - 112, 92, 34, 17);
    ctx.fillStyle = '#10b981';
    ctx.fill();
    ctx.fillStyle = '#052e16';
    ctx.font = '800 13px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('24/7 CARE', cx + 98, cy - 90);
    ctx.textAlign = 'left';

    drawLabelChip('ELDERLY & SENIOR HOME CARE');
  } else if (theme === 'baby_nanny') {
    // Cozy Nursery Crescent Moon + Floating Stars + Gentle Heart
    const mGrad = ctx.createLinearGradient(cx - 80, cy - 100, cx + 60, cy + 40);
    mGrad.addColorStop(0, accent);
    mGrad.addColorStop(1, primary);
    ctx.fillStyle = mGrad;
    ctx.beginPath();
    ctx.arc(cx - 10, cy - 22, 70, 0.35, Math.PI * 1.65);
    ctx.arc(cx + 22, cy - 38, 56, Math.PI * 1.45, 0.55, true);
    ctx.closePath();
    ctx.fill();

    // Soft glowing stars
    ctx.fillStyle = '#fde68a';
    drawStar(ctx, cx + 68, cy - 78, 18, 8);
    ctx.fill();
    drawStar(ctx, cx + 96, cy - 26, 12, 5);
    ctx.fill();
    drawStar(ctx, cx - 95, cy - 72, 11, 5);
    ctx.fill();

    // Protective heart cradle below
    ctx.fillStyle = primary;
    drawHeart(ctx, cx + 42, cy + 36, 38);
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.arc(cx + 42, cy + 25, 8, 0, Math.PI * 2);
    ctx.fill();

    drawLabelChip('SAFE BABY & NANNY CARE');
  } else if (theme === 'home_nursing') {
    // Clinical Medical Cross Circle + Stethoscope Arc + Live Vitals ECG
    const cGrad = ctx.createLinearGradient(cx - 65, cy - 110, cx + 65, cy + 20);
    cGrad.addColorStop(0, primary);
    cGrad.addColorStop(1, accent);
    ctx.fillStyle = cGrad;
    ctx.beginPath();
    ctx.arc(cx, cy - 42, 62, 0, Math.PI * 2);
    ctx.fill();

    // Crisp Medical Cross
    ctx.fillStyle = '#ffffff';
    drawRoundedRect(ctx, cx - 12, cy - 76, 24, 68, 6);
    ctx.fill();
    drawRoundedRect(ctx, cx - 34, cy - 54, 68, 24, 6);
    ctx.fill();

    // Live Vitals Monitor Waveform
    drawRoundedRect(ctx, cx - 125, cy + 32, 250, 48, 14);
    ctx.fillStyle = isLight ? 'rgba(2,132,199,0.08)' : 'rgba(6,182,212,0.14)';
    ctx.fill();
    ctx.beginPath();
    ctx.moveTo(cx - 108, cy + 56);
    ctx.lineTo(cx - 56, cy + 56);
    ctx.lineTo(cx - 42, cy + 38);
    ctx.lineTo(cx - 24, cy + 74);
    ctx.lineTo(cx - 6, cy + 44);
    ctx.lineTo(cx + 12, cy + 56);
    ctx.lineTo(cx + 108, cy + 56);
    ctx.strokeStyle = accent;
    ctx.lineWidth = 4;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.stroke();

    drawLabelChip('REGISTERED HOME NURSING');
  } else if (theme === 'medical_transport') {
    // Safe Route Path + Location Pins + Medical Vehicle Card
    ctx.strokeStyle = primary;
    ctx.lineWidth = 4;
    ctx.setLineDash([8, 8]);
    ctx.beginPath();
    ctx.moveTo(cx - 105, cy + 46);
    ctx.bezierCurveTo(cx - 40, cy - 40, cx + 40, cy + 60, cx + 105, cy - 66);
    ctx.stroke();
    ctx.setLineDash([]);

    // Start & Destination Pins
    ctx.fillStyle = accent;
    ctx.beginPath();
    ctx.arc(cx - 105, cy + 46, 12, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = '#10b981';
    ctx.beginPath();
    ctx.arc(cx + 105, cy - 66, 16, 0, Math.PI * 2);
    ctx.fill();

    // Central Medical Transfer Badge
    drawRoundedRect(ctx, cx - 64, cy - 58, 128, 82, 18);
    const vGrad = ctx.createLinearGradient(cx - 64, cy - 58, cx + 64, cy + 24);
    vGrad.addColorStop(0, primary);
    vGrad.addColorStop(1, accent);
    ctx.fillStyle = vGrad;
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    drawRoundedRect(ctx, cx - 9, cy - 42, 18, 50, 4);
    ctx.fill();
    drawRoundedRect(ctx, cx - 25, cy - 26, 50, 18, 4);
    ctx.fill();

    drawLabelChip('SAFE MEDICAL ESCORT & TRANSFER');
  } else if (theme === 'physiotherapy') {
    // Dynamic Recovery Motion Arcs + Mobility Progress Bars
    for (let i = 0; i < 3; i++) {
      ctx.beginPath();
      ctx.arc(cx, cy - 22, 42 + i * 24, Math.PI * 1.15, Math.PI * 1.95);
      ctx.strokeStyle = i % 2 === 0 ? primary : accent;
      ctx.lineWidth = 8 - i * 1.5;
      ctx.lineCap = 'round';
      ctx.stroke();
    }
    // Progress bars at bottom
    const heights = [28, 46, 62, 82];
    heights.forEach((bh, idx) => {
      const bx = cx - 88 + idx * 48;
      drawRoundedRect(ctx, bx, cy + 72 - bh, 30, bh, 8);
      const bGrad = ctx.createLinearGradient(bx, cy + 72 - bh, bx, cy + 72);
      bGrad.addColorStop(0, accent);
      bGrad.addColorStop(1, primary);
      ctx.fillStyle = bGrad;
      ctx.fill();
    });
    drawLabelChip('HOME PHYSIOTHERAPY & REHAB');
  } else if (theme === 'healthcare') {
    // Protective Care Shield + White Cross + ECG Pulse
    ctx.beginPath();
    ctx.moveTo(cx, cy - 102);
    ctx.lineTo(cx + 72, cy - 70);
    ctx.quadraticCurveTo(cx + 72, cy + 12, cx, cy + 50);
    ctx.quadraticCurveTo(cx - 72, cy + 12, cx - 72, cy - 70);
    ctx.closePath();
    const sGrad = ctx.createLinearGradient(cx - 72, cy - 102, cx + 72, cy + 50);
    sGrad.addColorStop(0, primary);
    sGrad.addColorStop(1, accent);
    ctx.fillStyle = sGrad;
    ctx.fill();

    ctx.fillStyle = '#ffffff';
    drawRoundedRect(ctx, cx - 12, cy - 62, 24, 64, 6);
    ctx.fill();
    drawRoundedRect(ctx, cx - 32, cy - 42, 64, 24, 6);
    ctx.fill();

    ctx.beginPath();
    ctx.moveTo(cx - 110, cy + 74);
    ctx.lineTo(cx - 52, cy + 74);
    ctx.lineTo(cx - 38, cy + 52);
    ctx.lineTo(cx - 22, cy + 92);
    ctx.lineTo(cx - 6, cy + 62);
    ctx.lineTo(cx + 10, cy + 74);
    ctx.lineTo(cx + 110, cy + 74);
    ctx.strokeStyle = primary;
    ctx.lineWidth = 4;
    ctx.lineCap = 'round';
    ctx.stroke();

    drawLabelChip('VERIFIED HOME CARE & SAFETY');
  } else if (theme === 'pricing_guide' || theme === 'finance') {
    // Transparent Cost Comparison Cards & Rising Value Bars
    const bars = [
      { h: 52, label: 'DAY' },
      { h: 86, label: 'SHIFT' },
      { h: 118, label: '24/7' },
    ];
    bars.forEach((b, i) => {
      const bx = cx - 96 + i * 74;
      const by = cy + 62 - b.h;
      drawRoundedRect(ctx, bx, by, 48, b.h, 12);
      const g = ctx.createLinearGradient(bx, by, bx, cy + 62);
      g.addColorStop(0, i === 2 ? accent : primary);
      g.addColorStop(1, primary + '55');
      ctx.fillStyle = g;
      ctx.fill();
      ctx.fillStyle = fgMuted;
      ctx.font = '700 11px system-ui, -apple-system, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText(b.label, bx + 24, cy + 80);
    });
    ctx.textAlign = 'left';

    // Golden check coin
    ctx.fillStyle = accent;
    ctx.beginPath();
    ctx.arc(cx + 88, cy - 92, 28, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = '#0f172a';
    ctx.font = '800 22px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('$', cx + 88, cy - 84);
    ctx.textAlign = 'left';

    drawLabelChip(theme === 'pricing_guide' ? 'TRANSPARENT PRICING GUIDE' : 'COST & FINANCIAL PLANNING');
  } else if (theme === 'home_service' || theme === 'real_estate') {
    // Architectural Home + Sparkle Star
    ctx.beginPath();
    ctx.moveTo(cx, cy - 100);
    ctx.lineTo(cx + 90, cy - 30);
    ctx.lineTo(cx + 70, cy - 30);
    ctx.lineTo(cx + 70, cy + 52);
    ctx.lineTo(cx - 70, cy + 52);
    ctx.lineTo(cx - 70, cy - 30);
    ctx.lineTo(cx - 90, cy - 30);
    ctx.closePath();
    const hGrad = ctx.createLinearGradient(cx - 90, cy - 100, cx + 90, cy + 52);
    hGrad.addColorStop(0, primary);
    hGrad.addColorStop(1, accent);
    ctx.fillStyle = hGrad;
    ctx.fill();

    drawRoundedRect(ctx, cx - 22, cy - 6, 44, 58, 8);
    ctx.fillStyle = isLight ? '#ffffff' : '#09090b';
    ctx.fill();

    ctx.fillStyle = '#fde68a';
    drawStar(ctx, cx + 78, cy - 88, 16, 7);
    ctx.fill();

    drawLabelChip(theme === 'real_estate' ? 'PROPERTY & LIVING GUIDE' : 'EXPERT HOME SERVICES');
  } else if (theme === 'seo_growth') {
    // Exponential Growth Curve + Bar Chart + Magnifying Lens
    const bars = [44, 68, 92, 126];
    bars.forEach((bh, i) => {
      const bx = cx - 105 + i * 54;
      const by = cy + 62 - bh;
      drawRoundedRect(ctx, bx, by, 34, bh, 9);
      const bGrad = ctx.createLinearGradient(bx, by, bx, cy + 62);
      bGrad.addColorStop(0, i === 3 ? primary : accent);
      bGrad.addColorStop(1, primary + '45');
      ctx.fillStyle = bGrad;
      ctx.fill();
    });
    ctx.beginPath();
    ctx.moveTo(cx - 105, cy + 16);
    ctx.quadraticCurveTo(cx - 20, cy - 14, cx + 92, cy - 92);
    ctx.strokeStyle = primary;
    ctx.lineWidth = 5;
    ctx.lineCap = 'round';
    ctx.stroke();

    drawLabelChip('ORGANIC SEO & GROWTH');
  } else if (theme === 'ecommerce') {
    // Shopping Bag + 5-Star Quality Badge
    ctx.strokeStyle = accent;
    ctx.lineWidth = 6;
    ctx.beginPath();
    ctx.arc(cx, cy - 58, 34, Math.PI, 0);
    ctx.stroke();

    drawRoundedRect(ctx, cx - 64, cy - 58, 128, 114, 20);
    const bagGrad = ctx.createLinearGradient(cx - 64, cy - 58, cx + 64, cy + 56);
    bagGrad.addColorStop(0, primary);
    bagGrad.addColorStop(1, accent);
    ctx.fillStyle = bagGrad;
    ctx.fill();

    ctx.fillStyle = '#ffffff';
    drawStar(ctx, cx, cy - 2, 26, 12);
    ctx.fill();

    drawLabelChip('BUYER & PRODUCT GUIDE');
  } else if (theme === 'tech_ai') {
    // Glowing Neural Network Constellation
    const nodes = [
      { x: cx - 76, y: cy - 52 },
      { x: cx + 76, y: cy - 56 },
      { x: cx - 84, y: cy + 32 },
      { x: cx + 82, y: cy + 34 },
      { x: cx, y: cy - 12 },
      { x: cx, y: cy - 92 },
    ];
    ctx.strokeStyle = primary + '85';
    ctx.lineWidth = 2.5;
    nodes.forEach((n, idx) => {
      if (idx !== 4) {
        ctx.beginPath();
        ctx.moveTo(nodes[4].x, nodes[4].y);
        ctx.lineTo(n.x, n.y);
        ctx.stroke();
      }
    });
    nodes.forEach((n, idx) => {
      ctx.beginPath();
      ctx.arc(n.x, n.y, idx === 4 ? 22 : 12, 0, Math.PI * 2);
      ctx.fillStyle = idx === 4 ? primary : accent;
      ctx.fill();
      ctx.strokeStyle = '#ffffff';
      ctx.lineWidth = 2.5;
      ctx.stroke();
    });

    drawLabelChip('AI & MODERN SOFTWARE');
  } else {
    // Editorial Magazine Page + Checklist Ticks + Bookmark Ribbon
    drawRoundedRect(ctx, cx - 76, cy - 96, 152, 168, 18);
    ctx.fillStyle = isLight ? '#f1f5f9' : 'rgba(255,255,255,0.08)';
    ctx.fill();
    ctx.strokeStyle = primary + '95';
    ctx.lineWidth = 2.5;
    ctx.stroke();

    // Bookmark ribbon
    ctx.fillStyle = primary;
    ctx.beginPath();
    ctx.moveTo(cx + 34, cy - 96);
    ctx.lineTo(cx + 62, cy - 96);
    ctx.lineTo(cx + 62, cy - 42);
    ctx.lineTo(cx + 48, cy - 54);
    ctx.lineTo(cx + 34, cy - 42);
    ctx.closePath();
    ctx.fill();

    // Checklist lines
    [cy - 54, cy - 22, cy + 10, cy + 40].forEach((ly, i) => {
      ctx.fillStyle = i === 0 ? primary : accent;
      ctx.beginPath();
      ctx.arc(cx - 50, ly + 5, 6, 0, Math.PI * 2);
      ctx.fill();

      drawRoundedRect(ctx, cx - 32, ly, i === 0 ? 54 : 88 - i * 8, 10, 5);
      ctx.fillStyle = i === 0 ? fgMain : fgMuted + '66';
      ctx.fill();
    });

    drawLabelChip('EXPERT EDITORIAL GUIDE');
  }

  ctx.restore();
}

/**
 * Draws the 1200x630 Branded Blog Banner onto a Canvas element with:
 * - Authentic Original Website Logo (CORS-free data URI on frosted white pill preserving exact aspect ratio)
 * - Bespoke Gemini AI Topic Artwork (when provided) OR 14 rich multi-element topic scenes
 */
export function renderBannerToCanvas(
  canvas: HTMLCanvasElement,
  config: ArticleBannerConfig,
  loadedLogo: HTMLImageElement | null,
  loadedArtwork?: HTMLImageElement | null
): void {
  const ctx = canvas.getContext('2d');
  if (!ctx) return;

  const W = 1200;
  const H = 630;
  canvas.width = W;
  canvas.height = H;

  const graphicTheme =
    config.graphic_theme ||
    detectGraphicThemeFromTopic(`${config.headline || ''} ${config.subtitle || ''} ${config.badge_text || ''}`);
  const topicPalette = getTopicPalette(graphicTheme);
  const primary = config.primary_color || topicPalette.primary;
  const accent = config.accent_color || topicPalette.accent;
  const bgDark = config.background_color || topicPalette.background;
  const isLight = config.template === 'minimal_grid' && !loadedArtwork;
  const seed = hashString(`${config.headline || ''}|${config.subtitle || ''}|${graphicTheme}`);

  ctx.clearRect(0, 0, W, H);

  // 1. Background & Bespoke Artwork Layer
  if (loadedArtwork && loadedArtwork.width > 0 && loadedArtwork.height > 0) {
    // Full-bleed cover-crop of AI-generated topic artwork
    const imgRatio = loadedArtwork.width / loadedArtwork.height;
    const canvasRatio = W / H;
    let drawW = W;
    let drawH = H;
    let dx = 0;
    let dy = 0;
    if (imgRatio > canvasRatio) {
      drawH = H;
      drawW = H * imgRatio;
      dx = (W - drawW) / 2;
    } else {
      drawW = W;
      drawH = W / imgRatio;
      dy = (H - drawH) / 2;
    }
    ctx.drawImage(loadedArtwork, dx, dy, drawW, drawH);

    // Editorial directional dark scrim on left so headline + original logo have 100% WCAG contrast
    const scrim = ctx.createLinearGradient(0, 0, W, 0);
    scrim.addColorStop(0, 'rgba(6, 12, 22, 0.94)');
    scrim.addColorStop(0.46, 'rgba(6, 12, 22, 0.84)');
    scrim.addColorStop(0.68, 'rgba(6, 12, 22, 0.42)');
    scrim.addColorStop(1, 'rgba(6, 12, 22, 0.12)');
    ctx.fillStyle = scrim;
    ctx.fillRect(0, 0, W, H);

    // Subtle brand accent bar on bottom edge
    const bBar = ctx.createLinearGradient(0, 0, W, 0);
    bBar.addColorStop(0, primary);
    bBar.addColorStop(1, accent);
    ctx.fillStyle = bBar;
    ctx.fillRect(0, H - 8, W, 8);
  } else if (config.template === 'editorial_dark') {
    const grad = ctx.createLinearGradient(0, 0, W, H);
    grad.addColorStop(0, bgDark);
    grad.addColorStop(0.55, '#0b1322');
    grad.addColorStop(1, '#05080f');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, W, H);

    const orb1 = ctx.createRadialGradient(W * 0.84, H * 0.22, 20, W * 0.84, H * 0.22, 420);
    orb1.addColorStop(0, primary + '50');
    orb1.addColorStop(1, 'transparent');
    ctx.fillStyle = orb1;
    ctx.fillRect(0, 0, W, H);

    const orb2 = ctx.createRadialGradient(W * 0.14, H * 0.9, 10, W * 0.14, H * 0.9, 340);
    orb2.addColorStop(0, accent + '36');
    orb2.addColorStop(1, 'transparent');
    ctx.fillStyle = orb2;
    ctx.fillRect(0, 0, W, H);

    ctx.strokeStyle = 'rgba(255,255,255,0.035)';
    ctx.lineWidth = 1;
    for (let x = 0; x < W; x += 48) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x, H);
      ctx.stroke();
    }
    for (let y = 0; y < H; y += 48) {
      ctx.beginPath();
      ctx.moveTo(0, y);
      ctx.lineTo(W, y);
      ctx.stroke();
    }
  } else if (config.template === 'modern_split') {
    ctx.fillStyle = bgDark;
    ctx.fillRect(0, 0, W, H);

    const panelGrad = ctx.createLinearGradient(W * 0.64, 0, W, H);
    panelGrad.addColorStop(0, primary + '30');
    panelGrad.addColorStop(1, accent + '38');
    ctx.fillStyle = panelGrad;
    ctx.beginPath();
    ctx.moveTo(W * 0.66, 0);
    ctx.lineTo(W, 0);
    ctx.lineTo(W, H);
    ctx.lineTo(W * 0.57, H);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = primary;
    ctx.fillRect(0, 0, 12, H);
  } else if (config.template === 'bold_magazine') {
    const grad = ctx.createLinearGradient(0, 0, W, H);
    grad.addColorStop(0, primary);
    grad.addColorStop(0.55, bgDark);
    grad.addColorStop(1, accent);
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, W, H);

    drawRoundedRect(ctx, 32, 32, W - 64, H - 64, 28);
    ctx.fillStyle = 'rgba(8, 13, 22, 0.86)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.16)';
    ctx.lineWidth = 2;
    ctx.stroke();
  } else {
    ctx.fillStyle = '#f8fafc';
    ctx.fillRect(0, 0, W, H);

    ctx.strokeStyle = 'rgba(15,23,42,0.05)';
    ctx.lineWidth = 1;
    for (let x = 0; x < W; x += 48) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x, H);
      ctx.stroke();
    }
    for (let y = 0; y < H; y += 48) {
      ctx.beginPath();
      ctx.moveTo(0, y);
      ctx.lineTo(W, y);
      ctx.stroke();
    }

    const stripGrad = ctx.createLinearGradient(0, 0, W, 0);
    stripGrad.addColorStop(0, primary);
    stripGrad.addColorStop(1, accent);
    ctx.fillStyle = stripGrad;
    ctx.fillRect(0, 0, W, 12);
  }

  // 2. If no AI artwork is loaded, draw rich topic-matched vector illustration on right half!
  if (!loadedArtwork) {
    drawTopicGraphicArtwork(ctx, graphicTheme, primary, accent, isLight, seed);
  }

  const padX = config.template === 'bold_magazine' && !loadedArtwork ? 72 : 64;
  const textMaxW = 665;
  const textMain = isLight ? '#0f172a' : '#ffffff';
  const textMuted = isLight ? '#475569' : '#cbd5e1';

  // 3. Original Company Logo (crisp frosted white pill preserving exact natural aspect ratio!)
  const topY = config.template === 'bold_magazine' && !loadedArtwork ? 74 : 58;
  const hasRealLogo = Boolean((config.logo_data_uri || config.logo_url) && loadedLogo && loadedLogo.width > 0);

  if (hasRealLogo && loadedLogo) {
    const ratio = loadedLogo.width / Math.max(1, loadedLogo.height);
    const maxLogoH = 44;
    const maxLogoW = 220;
    let drawH = maxLogoH;
    let drawW = drawH * ratio;
    if (drawW > maxLogoW) {
      drawW = maxLogoW;
      drawH = drawW / Math.max(0.2, ratio);
    }

    const pillW = Math.round(drawW + 28);
    const pillH = 60;
    ctx.save();
    ctx.shadowColor = 'rgba(0, 0, 0, 0.28)';
    ctx.shadowBlur = 18;
    ctx.shadowOffsetY = 6;
    drawRoundedRect(ctx, padX, topY, pillW, pillH, 14);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.96)';
    ctx.fill();
    ctx.restore();

    ctx.strokeStyle = isLight ? 'rgba(15,23,42,0.12)' : 'rgba(255,255,255,0.4)';
    ctx.lineWidth = 1.5;
    drawRoundedRect(ctx, padX, topY, pillW, pillH, 14);
    ctx.stroke();

    ctx.drawImage(
      loadedLogo,
      padX + (pillW - drawW) / 2,
      topY + (pillH - drawH) / 2,
      drawW,
      drawH
    );

    const textStartX = padX + pillW + 18;
    // If logo is compact/square icon (ratio < 1.85), show Brand Name + Domain; if wide wordmark logo, show sleek Domain badge
    if (ratio < 1.85) {
      ctx.fillStyle = textMain;
      ctx.font = '700 22px system-ui, -apple-system, sans-serif';
      ctx.fillText(config.brand_name || 'Your Brand', textStartX, topY + 26);
      if (config.domain) {
        ctx.fillStyle = textMuted;
        ctx.font = '500 15px system-ui, -apple-system, sans-serif';
        ctx.fillText(config.domain, textStartX, topY + 48);
      }
    } else if (config.domain) {
      ctx.fillStyle = textMuted;
      ctx.font = '600 16px system-ui, -apple-system, sans-serif';
      ctx.fillText(config.domain.replace(/^www\./i, ''), textStartX, topY + 36);
    }
  } else {
    drawRoundedRect(ctx, padX, topY + 4, 52, 52, 14);
    ctx.fillStyle = primary;
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 25px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText((config.brand_name || 'W').charAt(0).toUpperCase(), padX + 26, topY + 31);
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';

    ctx.fillStyle = textMain;
    ctx.font = '700 22px system-ui, -apple-system, sans-serif';
    ctx.fillText(config.brand_name || 'Your Brand', padX + 68, topY + 27);
    if (config.domain) {
      ctx.fillStyle = textMuted;
      ctx.font = '500 15px system-ui, -apple-system, sans-serif';
      ctx.fillText(config.domain.replace(/^www\./i, ''), padX + 68, topY + 49);
    }
  }

  // 4. Category Pill
  const badge = (config.badge_text || 'SEO GUIDE').toUpperCase();
  ctx.font = '700 14px system-ui, -apple-system, sans-serif';
  const badgeW = Math.min(280, ctx.measureText(badge).width + 34);
  const badgeY = topY + 92;
  drawRoundedRect(ctx, padX, badgeY, badgeW, 34, 17);
  ctx.fillStyle = isLight ? primary + '22' : primary + '38';
  ctx.fill();
  ctx.strokeStyle = primary;
  ctx.lineWidth = 1.5;
  ctx.stroke();

  ctx.fillStyle = isLight ? primary : '#ecfdf5';
  ctx.fillText(badge, padX + 17, badgeY + 22);

  // 5. Bold Topic Headline
  const headlineY = badgeY + 86;
  ctx.fillStyle = textMain;
  ctx.font = '800 46px system-ui, -apple-system, sans-serif';
  const headlineLines = wrapLines(ctx, config.headline || 'Blog Post Title', textMaxW, 3);
  headlineLines.forEach((line, idx) => {
    ctx.fillText(line, padX, headlineY + idx * 58);
  });

  // 6. Subtitle
  const subY = headlineY + headlineLines.length * 58 + 14;
  if (config.subtitle) {
    ctx.fillStyle = textMuted;
    ctx.font = '500 20px system-ui, -apple-system, sans-serif';
    const subLines = wrapLines(ctx, config.subtitle, textMaxW, 2);
    subLines.forEach((line, idx) => {
      ctx.fillText(line, padX, subY + idx * 30);
    });
  }

  // 7. Footer Author + Reading Time
  const footerY = H - (config.template === 'bold_magazine' && !loadedArtwork ? 70 : 50);
  ctx.strokeStyle = isLight ? 'rgba(15,23,42,0.12)' : 'rgba(255,255,255,0.16)';
  ctx.lineWidth = 1;
  ctx.beginPath();
  ctx.moveTo(padX, footerY - 24);
  ctx.lineTo(padX + textMaxW, footerY - 24);
  ctx.stroke();

  ctx.fillStyle = textMuted;
  ctx.font = '600 17px system-ui, -apple-system, sans-serif';
  const footerLeft = [config.author_name, config.reading_time].filter(Boolean).join('  •  ');
  ctx.fillText(footerLeft, padX, footerY + 4);
}

function loadImgSafe(src: string | null | undefined): Promise<HTMLImageElement | null> {
  if (!src) return Promise.resolve(null);
  return new Promise((resolve) => {
    const img = new window.Image();
    if (!src.startsWith('data:')) {
      img.crossOrigin = 'anonymous';
    }
    img.onload = () => resolve(img);
    img.onerror = () => resolve(null);
    img.src = src;
  });
}

/**
 * Generates a 1200x630 PNG Data URI offscreen (used for auto-attaching banner during preview & 1-click publish).
 */
export async function generateBannerDataUrlOffscreen(config: ArticleBannerConfig): Promise<string> {
  if (typeof document === 'undefined') return '';
  const canvas = document.createElement('canvas');
  canvas.width = 1200;
  canvas.height = 630;

  const [loadedLogo, loadedArtwork] = await Promise.all([
    loadImgSafe(config.logo_data_uri || config.logo_url),
    loadImgSafe(config.ai_artwork_url),
  ]);

  renderBannerToCanvas(canvas, config, loadedLogo, loadedArtwork);
  try {
    return canvas.toDataURL('image/png', 0.92);
  } catch {
    return '';
  }
}
