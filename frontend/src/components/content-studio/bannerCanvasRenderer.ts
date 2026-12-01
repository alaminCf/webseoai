import { ArticleBannerConfig } from '@/types';

export type BannerGraphicTheme = NonNullable<ArticleBannerConfig['graphic_theme']>;

export function detectGraphicThemeFromTopic(text: string): BannerGraphicTheme {
  const lower = (text || '').toLowerCase();
  if (/caregiver|nursing|nurse|medical|health|elder|senior|patient|physio|hospital|clinic|doctor|therapy|caremate/.test(lower)) {
    return 'healthcare';
  }
  if (/handyman|plumb|repair|clean|electric|hvac|carpenter|paint|renovat|roof|moving|home service/.test(lower)) {
    return 'home_service';
  }
  if (/seo|keyword|google|traffic|ranking|marketing|backlink|content|analytics|agency/.test(lower)) {
    return 'seo_growth';
  }
  if (/shop|store|buy|product|ecommerce|fashion|delivery|clothing|gadget/.test(lower)) {
    return 'ecommerce';
  }
  if (/cost|price|pricing|budget|loan|finance|tax|salary|invest|accounting/.test(lower)) {
    return 'finance';
  }
  if (/\bai\b|software|saas|app|code|cloud|developer|tech|automation/.test(lower)) {
    return 'tech_ai';
  }
  return 'editorial';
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

/**
 * Draws rich, topic-matched vector illustration artwork on the right focal area of the 1200x630 banner.
 */
function drawTopicGraphicArtwork(
  ctx: CanvasRenderingContext2D,
  theme: BannerGraphicTheme,
  primary: string,
  accent: string,
  isLight: boolean
) {
  const cx = 965;
  const cy = 310;

  ctx.save();

  // Outer glowing circular backdrop behind illustration
  const glow = ctx.createRadialGradient(cx, cy, 20, cx, cy, 210);
  glow.addColorStop(0, primary + (isLight ? '30' : '48'));
  glow.addColorStop(0.6, accent + (isLight ? '18' : '22'));
  glow.addColorStop(1, 'transparent');
  ctx.fillStyle = glow;
  ctx.beginPath();
  ctx.arc(cx, cy, 210, 0, Math.PI * 2);
  ctx.fill();

  // Subtle concentric rings
  ctx.strokeStyle = isLight ? 'rgba(15,23,42,0.08)' : 'rgba(255,255,255,0.12)';
  ctx.lineWidth = 1.5;
  ctx.beginPath();
  ctx.arc(cx, cy, 155, 0, Math.PI * 2);
  ctx.stroke();
  ctx.setLineDash([6, 8]);
  ctx.beginPath();
  ctx.arc(cx, cy, 192, 0, Math.PI * 2);
  ctx.stroke();
  ctx.setLineDash([]);

  // Floating glass card container
  drawRoundedRect(ctx, cx - 150, cy - 135, 300, 270, 26);
  ctx.fillStyle = isLight ? 'rgba(255,255,255,0.92)' : 'rgba(15, 23, 42, 0.72)';
  ctx.fill();
  ctx.strokeStyle = isLight ? primary + '45' : 'rgba(255,255,255,0.18)';
  ctx.lineWidth = 2;
  ctx.stroke();

  const fgMain = isLight ? '#0f172a' : '#ffffff';
  const fgMuted = isLight ? '#475569' : '#cbd5e1';

  if (theme === 'healthcare') {
    // Protective Care Shield
    ctx.beginPath();
    ctx.moveTo(cx, cy - 95);
    ctx.lineTo(cx + 68, cy - 66);
    ctx.quadraticCurveTo(cx + 68, cy + 12, cx, cy + 48);
    ctx.quadraticCurveTo(cx - 68, cy + 12, cx - 68, cy - 66);
    ctx.closePath();
    const sGrad = ctx.createLinearGradient(cx - 68, cy - 95, cx + 68, cy + 48);
    sGrad.addColorStop(0, primary);
    sGrad.addColorStop(1, accent);
    ctx.fillStyle = sGrad;
    ctx.fill();

    // Crisp White Medical Cross / Heart Core
    ctx.fillStyle = '#ffffff';
    drawRoundedRect(ctx, cx - 12, cy - 58, 24, 62, 6);
    ctx.fill();
    drawRoundedRect(ctx, cx - 31, cy - 39, 62, 24, 6);
    ctx.fill();

    // Live ECG Heartbeat Wave below shield
    ctx.beginPath();
    ctx.moveTo(cx - 115, cy + 82);
    ctx.lineTo(cx - 58, cy + 82);
    ctx.lineTo(cx - 42, cy + 56);
    ctx.lineTo(cx - 24, cy + 104);
    ctx.lineTo(cx - 6, cy + 66);
    ctx.lineTo(cx + 12, cy + 82);
    ctx.lineTo(cx + 115, cy + 82);
    ctx.strokeStyle = primary;
    ctx.lineWidth = 4;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.stroke();

    // Label pill
    ctx.fillStyle = fgMuted;
    ctx.font = '700 13px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('VERIFIED HOME CARE & SAFETY', cx, cy + 118);
  } else if (theme === 'home_service') {
    // Architectural Home Roof
    ctx.beginPath();
    ctx.moveTo(cx, cy - 92);
    ctx.lineTo(cx + 84, cy - 26);
    ctx.lineTo(cx + 64, cy - 26);
    ctx.lineTo(cx + 64, cy + 36);
    ctx.lineTo(cx - 64, cy + 36);
    ctx.lineTo(cx - 64, cy - 26);
    ctx.lineTo(cx - 84, cy - 26);
    ctx.closePath();
    const hGrad = ctx.createLinearGradient(cx - 80, cy - 90, cx + 80, cy + 40);
    hGrad.addColorStop(0, primary);
    hGrad.addColorStop(1, accent);
    ctx.fillStyle = hGrad;
    ctx.fill();

    // Center Checkmark Badge inside House
    ctx.beginPath();
    ctx.arc(cx, cy - 6, 26, 0, Math.PI * 2);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.beginPath();
    ctx.moveTo(cx - 11, cy - 6);
    ctx.lineTo(cx - 3, cy + 3);
    ctx.lineTo(cx + 13, cy - 14);
    ctx.strokeStyle = primary;
    ctx.lineWidth = 5;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.stroke();

    // 5-Star Trusted Row
    ctx.fillStyle = '#fbbf24';
    ctx.font = '700 26px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('★ ★ ★ ★ ★', cx, cy + 84);
    ctx.fillStyle = fgMuted;
    ctx.font = '700 13px system-ui, -apple-system, sans-serif';
    ctx.fillText('TRUSTED LOCAL EXPERTS', cx, cy + 114);
  } else if (theme === 'seo_growth') {
    // Rising Growth Bars
    const bars = [44, 68, 92, 126, 162];
    bars.forEach((bh, idx) => {
      const bx = cx - 108 + idx * 46;
      const by = cy + 62 - bh;
      drawRoundedRect(ctx, bx, by, 30, bh, 8);
      ctx.fillStyle = idx === bars.length - 1 ? primary : accent + '99';
      ctx.fill();
    });
    // Upward Trend Line
    ctx.beginPath();
    ctx.moveTo(cx - 95, cy + 25);
    ctx.lineTo(cx - 46, cy - 2);
    ctx.lineTo(cx + 2, cy - 22);
    ctx.lineTo(cx + 50, cy - 58);
    ctx.lineTo(cx + 96, cy - 94);
    ctx.strokeStyle = '#ffffff';
    ctx.lineWidth = 4;
    ctx.stroke();

    // Peak Glow Dot
    ctx.beginPath();
    ctx.arc(cx + 96, cy - 94, 8, 0, Math.PI * 2);
    ctx.fillStyle = primary;
    ctx.fill();

    ctx.fillStyle = fgMuted;
    ctx.font = '700 13px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('ORGANIC GROWTH INSIGHTS', cx, cy + 104);
  } else if (theme === 'finance') {
    // Stacked Budget / Pricing Card Visual
    drawRoundedRect(ctx, cx - 105, cy - 88, 210, 56, 14);
    ctx.fillStyle = primary + '30';
    ctx.fill();
    ctx.strokeStyle = primary;
    ctx.lineWidth = 1.5;
    ctx.stroke();
    ctx.fillStyle = fgMain;
    ctx.font = '800 22px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('TRANSPARENT COST', cx, cy - 52);

    // Checklist bars
    for (let i = 0; i < 3; i++) {
      const ry = cy - 8 + i * 36;
      ctx.beginPath();
      ctx.arc(cx - 88, ry, 10, 0, Math.PI * 2);
      ctx.fillStyle = primary;
      ctx.fill();
      drawRoundedRect(ctx, cx - 64, ry - 7, 150 - i * 22, 14, 7);
      ctx.fillStyle = isLight ? '#cbd5e1' : 'rgba(255,255,255,0.22)';
      ctx.fill();
    }
    ctx.fillStyle = fgMuted;
    ctx.font = '700 13px system-ui, sans-serif';
    ctx.fillText('CLEAR PRICING BREAKDOWN', cx, cy + 114);
  } else if (theme === 'tech_ai') {
    // Neural Node Constellation
    const nodes = [
      [cx - 82, cy - 58],
      [cx + 72, cy - 72],
      [cx, cy - 10],
      [cx - 70, cy + 44],
      [cx + 82, cy + 36],
    ];
    ctx.strokeStyle = primary + '99';
    ctx.lineWidth = 2.5;
    nodes.forEach(([x1, y1], i) => {
      nodes.slice(i + 1).forEach(([x2, y2]) => {
        ctx.beginPath();
        ctx.moveTo(x1, y1);
        ctx.lineTo(x2, y2);
        ctx.stroke();
      });
    });
    nodes.forEach(([nx, ny], i) => {
      ctx.beginPath();
      ctx.arc(nx, ny, i === 2 ? 18 : 11, 0, Math.PI * 2);
      ctx.fillStyle = i === 2 ? primary : accent;
      ctx.fill();
      ctx.strokeStyle = '#ffffff';
      ctx.lineWidth = 2;
      ctx.stroke();
    });
    ctx.fillStyle = fgMuted;
    ctx.font = '700 13px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('MODERN TECH PLAYBOOK', cx, cy + 108);
  } else {
    // Editorial / E-Commerce Highlight Book & Checklist Visual
    drawRoundedRect(ctx, cx - 96, cy - 86, 192, 148, 18);
    const eGrad = ctx.createLinearGradient(cx - 96, cy - 86, cx + 96, cy + 62);
    eGrad.addColorStop(0, primary);
    eGrad.addColorStop(1, accent);
    ctx.fillStyle = eGrad;
    ctx.fill();

    // Inner document lines
    for (let i = 0; i < 4; i++) {
      drawRoundedRect(ctx, cx - 68, cy - 52 + i * 26, i === 0 ? 136 : 110 - i * 12, 11, 5);
      ctx.fillStyle = i === 0 ? '#ffffff' : 'rgba(255,255,255,0.65)';
      ctx.fill();
    }
    ctx.fillStyle = fgMuted;
    ctx.font = '700 13px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(theme === 'ecommerce' ? 'EXPERT BUYER GUIDE' : 'PRACTICAL GUIDE & CHECKLIST', cx, cy + 106);
  }

  ctx.textAlign = 'left';
  ctx.restore();
}

export function renderBannerToCanvas(
  canvas: HTMLCanvasElement,
  config: ArticleBannerConfig,
  loadedLogo: HTMLImageElement | null
): void {
  const ctx = canvas.getContext('2d');
  if (!ctx) return;

  const W = 1200;
  const H = 630;
  const primary = config.primary_color || '#10b981';
  const accent = config.accent_color || '#3b82f6';
  const bgDark = config.background_color || '#09090b';
  const isLight = config.template === 'minimal_grid';
  const graphicTheme = config.graphic_theme || detectGraphicThemeFromTopic(`${config.headline} ${config.subtitle || ''}`);

  ctx.clearRect(0, 0, W, H);

  // 1. Background Template
  if (config.template === 'editorial_dark') {
    const grad = ctx.createLinearGradient(0, 0, W, H);
    grad.addColorStop(0, bgDark);
    grad.addColorStop(1, '#111827');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, W, H);

    const orb1 = ctx.createRadialGradient(W * 0.82, H * 0.25, 10, W * 0.82, H * 0.25, 420);
    orb1.addColorStop(0, primary + '50');
    orb1.addColorStop(1, 'transparent');
    ctx.fillStyle = orb1;
    ctx.fillRect(0, 0, W, H);

    const orb2 = ctx.createRadialGradient(W * 0.12, H * 0.9, 10, W * 0.12, H * 0.9, 340);
    orb2.addColorStop(0, accent + '38');
    orb2.addColorStop(1, 'transparent');
    ctx.fillStyle = orb2;
    ctx.fillRect(0, 0, W, H);

    ctx.strokeStyle = 'rgba(255,255,255,0.035)';
    ctx.lineWidth = 1;
    for (let x = 0; x < W; x += 60) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x, H);
      ctx.stroke();
    }
    for (let y = 0; y < H; y += 60) {
      ctx.beginPath();
      ctx.moveTo(0, y);
      ctx.lineTo(W, y);
      ctx.stroke();
    }

    ctx.fillStyle = primary;
    ctx.fillRect(0, 0, 12, H);
  } else if (config.template === 'modern_split') {
    ctx.fillStyle = bgDark;
    ctx.fillRect(0, 0, W, H);

    ctx.save();
    ctx.beginPath();
    ctx.moveTo(W * 0.68, 0);
    ctx.lineTo(W, 0);
    ctx.lineTo(W, H);
    ctx.lineTo(W * 0.58, H);
    ctx.closePath();
    const splitGrad = ctx.createLinearGradient(W * 0.58, 0, W, H);
    splitGrad.addColorStop(0, primary + 'cc');
    splitGrad.addColorStop(1, accent + 'dd');
    ctx.fillStyle = splitGrad;
    ctx.fill();
    ctx.restore();
  } else if (config.template === 'bold_magazine') {
    const grad = ctx.createLinearGradient(0, 0, W, H);
    grad.addColorStop(0, primary);
    grad.addColorStop(0.55, bgDark);
    grad.addColorStop(1, accent);
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, W, H);

    drawRoundedRect(ctx, 36, 36, W - 72, H - 72, 28);
    ctx.fillStyle = 'rgba(9, 9, 11, 0.82)';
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
    ctx.fillRect(0, 0, W, 14);
  }

  // 2. Draw Topic-Specific Graphic Illustration Artwork on Right Half!
  drawTopicGraphicArtwork(ctx, graphicTheme, primary, accent, isLight);

  const padX = config.template === 'bold_magazine' ? 76 : 68;
  const textMaxW = 670;
  const textMain = isLight ? '#0f172a' : '#ffffff';
  const textMuted = isLight ? '#475569' : '#cbd5e1';

  // 3. Company Logo + Brand Name + Domain
  const topY = config.template === 'bold_magazine' ? 78 : 64;
  let brandX = padX;

  if (config.logo_url && loadedLogo) {
    const boxH = 50;
    const ratio = loadedLogo.width / Math.max(1, loadedLogo.height);
    const drawW = Math.min(165, Math.max(42, boxH * ratio));
    const drawH = drawW / Math.max(0.2, ratio);

    drawRoundedRect(ctx, brandX, topY - 4, drawW + 16, 58, 12);
    ctx.fillStyle = isLight ? 'rgba(15,23,42,0.06)' : 'rgba(255,255,255,0.12)';
    ctx.fill();
    ctx.drawImage(loadedLogo, brandX + 8, topY + (50 - Math.min(44, drawH)) / 2, drawW, Math.min(44, drawH));
    brandX += drawW + 28;
  } else {
    drawRoundedRect(ctx, brandX, topY, 50, 50, 12);
    ctx.fillStyle = primary;
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 24px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText((config.brand_name || 'W').charAt(0).toUpperCase(), brandX + 25, topY + 26);
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    brandX += 64;
  }

  ctx.fillStyle = textMain;
  ctx.font = '700 22px system-ui, -apple-system, sans-serif';
  ctx.fillText(config.brand_name || 'Your Brand', brandX, topY + 22);
  if (config.domain) {
    ctx.fillStyle = textMuted;
    ctx.font = '500 15px system-ui, -apple-system, sans-serif';
    ctx.fillText(config.domain, brandX, topY + 44);
  }

  // 4. Category Pill
  const badge = (config.badge_text || 'SEO GUIDE').toUpperCase();
  ctx.font = '700 14px system-ui, -apple-system, sans-serif';
  const badgeW = Math.min(260, ctx.measureText(badge).width + 32);
  const badgeY = topY + 84;
  drawRoundedRect(ctx, padX, badgeY, badgeW, 34, 17);
  ctx.fillStyle = isLight ? primary + '22' : primary + '32';
  ctx.fill();
  ctx.strokeStyle = primary;
  ctx.lineWidth = 1.5;
  ctx.stroke();

  ctx.fillStyle = isLight ? primary : '#ecfdf5';
  ctx.fillText(badge, padX + 16, badgeY + 22);

  // 5. Bold Topic Headline (left column — cleanly framed beside right graphic artwork!)
  const headlineY = badgeY + 88;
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

  // 7. Footer Author + Reading Time + Domain
  const footerY = H - (config.template === 'bold_magazine' ? 72 : 52);
  ctx.strokeStyle = isLight ? 'rgba(15,23,42,0.12)' : 'rgba(255,255,255,0.14)';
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

/**
 * Generates a 1200x630 PNG Data URI offscreen (used for auto-attaching banner during preview & 1-click publish).
 */
export async function generateBannerDataUrlOffscreen(config: ArticleBannerConfig): Promise<string> {
  if (typeof document === 'undefined') return '';
  const canvas = document.createElement('canvas');
  canvas.width = 1200;
  canvas.height = 630;

  let loadedLogo: HTMLImageElement | null = null;
  if (config.logo_url) {
    loadedLogo = await new Promise<HTMLImageElement | null>((resolve) => {
      const img = new window.Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => resolve(img);
      img.onerror = () => resolve(null);
      img.src = config.logo_url as string;
    });
  }

  renderBannerToCanvas(canvas, config, loadedLogo);
  try {
    return canvas.toDataURL('image/png', 0.92);
  } catch {
    return '';
  }
}
