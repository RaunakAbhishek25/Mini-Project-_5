<?php
/**
 * Ultra-Premium 2027 Cinematic Logo Cutout Reveal Intro
 * Plays once per browser session on the homepage only.
 */
?>
<div id="hsLogoIntroOverlay" class="hs-intro-overlay" role="dialog" aria-modal="true" aria-label="HomeServices brand introduction" aria-hidden="true">
    <!-- Stage 1 & 2: Charcoal Backdrop + Subtle Ambient Luxury Home Interior Scene -->
    <div class="hs-intro-scene" aria-hidden="true">
        <div class="hs-intro-interior-bg"></div>
        <div class="hs-intro-interior-tint"></div>
        <div class="hs-intro-ambient-halo"></div>
    </div>

    <!-- Stage 3: Minimal Floating Gold Particles (26 subtle bokeh motes converging to logo) -->
    <canvas id="hsGoldParticleCanvas" class="hs-intro-particles-canvas" aria-hidden="true"></canvas>

    <!-- Stage 3-5: SVG Cutout Mask, 3D Metallic Champagne-Gold Bevel & Golden Light Sweep -->
    <svg class="hs-intro-mask-svg" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
            <!-- Realistic 3D Brushed Champagne-Gold Metallic Gradient -->
            <linearGradient id="hsMetallicGoldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#8C6B32" />
                <stop offset="22%" stop-color="#DFC48E" />
                <stop offset="46%" stop-color="#FFF4D8" />
                <stop offset="68%" stop-color="#C6A66B" />
                <stop offset="100%" stop-color="#765624" />
            </linearGradient>

            <!-- Specular Rim Reflection Gradient -->
            <linearGradient id="hsGoldRimGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                <stop offset="0%" stop-color="#FFF6DF" stop-opacity="0.95" />
                <stop offset="50%" stop-color="#C6A66B" stop-opacity="0.65" />
                <stop offset="100%" stop-color="#6B4E1E" stop-opacity="0.9" />
            </linearGradient>

            <!-- Diagonal Golden Light Sweep Gradient -->
            <linearGradient id="hsGoldSweepGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                <stop offset="0%" stop-color="#C6A66B" stop-opacity="0" />
                <stop offset="32%" stop-color="#C6A66B" stop-opacity="0.24" />
                <stop offset="50%" stop-color="#FFF8E6" stop-opacity="0.98" />
                <stop offset="68%" stop-color="#C6A66B" stop-opacity="0.24" />
                <stop offset="100%" stop-color="#C6A66B" stop-opacity="0" />
            </linearGradient>

            <!-- Subtle 3D Metallic Depth Glow Filter -->
            <filter id="hsMetallicDepth" x="-15%" y="-15%" width="130%" height="130%">
                <feDropShadow dx="0" dy="6" stdDeviation="8" flood-color="#0B0B0A" flood-opacity="0.65" />
                <feDropShadow dx="0" dy="0" stdDeviation="4" flood-color="#C6A66B" flood-opacity="0.28" />
            </filter>

            <!-- SVG Mask: White = Charcoal Veil (#20201E), Black = Cutout Revealing Luxury Interior -->
            <mask id="hsLogoCutoutMask" maskUnits="userSpaceOnUse">
                <rect x="0" y="0" width="100%" height="100%" fill="#ffffff" />
                <svg x="6%" y="25%" width="88%" height="46%" viewBox="0 0 760 230" preserveAspectRatio="xMidYMid meet">
                    <g class="hs-cutout-transform" fill="#000000">
                        <!-- Wordmark Cutout revealing interior scene through typography -->
                        <text x="166" y="122"
                              font-family="'Playfair Display', Georgia, serif"
                              font-size="80"
                              font-weight="700"
                              letter-spacing="-0.8"
                              fill="#000000">HomeServices</text>
                    </g>
                </svg>
            </mask>

            <!-- Clip Path matching Emblem + Wordmark for Metallic Light Sweep -->
            <clipPath id="hsLogoSweepClip">
                <rect x="26" y="36" width="120" height="120" rx="30" />
                <text x="166" y="122"
                      font-family="'Playfair Display', Georgia, serif"
                      font-size="80"
                      font-weight="700"
                      letter-spacing="-0.8">HomeServices</text>
            </clipPath>
        </defs>

        <!-- Deep Charcoal Veil (#20201E) with Hollow Typography Cutout -->
        <rect class="hs-intro-charcoal-veil" x="0" y="0" width="100%" height="100%" fill="#20201E" mask="url(#hsLogoCutoutMask)" />

        <!-- Synchronized 3D Metallic House Emblem, Specular Lighting, Typography & Tagline -->
        <svg x="6%" y="25%" width="88%" height="46%" viewBox="0 0 760 230" preserveAspectRatio="xMidYMid meet" class="hs-intro-gold-layer">
            <g class="hs-cutout-transform">
                <!-- 3D Architectural Home Emblem Badge (Replaces Flat Cutout Photo) -->
                <g transform="translate(26, 36)" filter="url(#hsMetallicDepth)">
                    <g class="hs-intro-emblem-reveal">
                        <!-- Dark Charcoal Metallic Pedestal Backing -->
                        <rect x="0" y="0" width="120" height="120" rx="30"
                              fill="#171715"
                              stroke="url(#hsMetallicGoldGrad)"
                              stroke-width="2.6"
                              class="hs-intro-stroke-trace" />
                        <!-- Inner Specular Bevel Rim -->
                        <rect x="4.5" y="4.5" width="111" height="111" rx="26"
                              fill="none"
                              stroke="url(#hsGoldRimGrad)"
                              stroke-width="0.9"
                              stroke-opacity="0.72" />

                        <!-- Warm Ambient Halo Behind 3D Home -->
                        <ellipse cx="60" cy="68" rx="40" ry="30" fill="#C6A66B" fill-opacity="0.14" />

                        <!-- Ground Contact Shadow -->
                        <polygon points="24,84 56,99 98,81 64,66" fill="#090908" fill-opacity="0.7" />

                        <!-- 3D Isometric House Structure -->
                        <!-- Right Shaded Side Wall -->
                        <polygon points="56,56 92,43 92,77 56,93" fill="#7D5D28" stroke="#5E4318" stroke-width="0.7" />
                        <!-- Left Lit Front Wall -->
                        <polygon points="26,44 56,56 56,93 26,78" fill="url(#hsMetallicGoldGrad)" stroke="#FFF5D9" stroke-width="0.55" stroke-opacity="0.55" />

                        <!-- Front Wall Glowing Arched Doorway -->
                        <path d="M36,83 L36,66 Q36,61 41,63 Q46,65 46,70 L46,88 Z" fill="#20201E" stroke="#FFF4D8" stroke-width="0.65" />
                        <path d="M38,83 L38,67 Q38,63.5 41,64.8 Q44,66 44,69.5 L44,86.5 Z" fill="#FFF1C7" fill-opacity="0.78" />

                        <!-- Right Side Wall Glowing Dual Windows -->
                        <polygon points="65,60 73,57 73,67 65,70" fill="#FFF2CA" fill-opacity="0.88" stroke="#5A4018" stroke-width="0.6" />
                        <polygon points="79,55 86,52.5 86,62 79,64.5" fill="#FFE6A3" fill-opacity="0.78" stroke="#5A4018" stroke-width="0.6" />

                        <!-- 3D Chimney -->
                        <polygon points="74,23 82,20 82,36 74,39" fill="#9A763B" />
                        <polygon points="69,21 74,23 74,39 69,36" fill="#DFC48E" />
                        <polygon points="69,21 77,18 82,20 74,23" fill="#FFF6DF" />

                        <!-- 3D Roof Under-Eave Shadow -->
                        <polygon points="24,45 56,58 95,43 60,33" fill="#3D2C10" fill-opacity="0.55" />

                        <!-- Right Shaded Roof Slope -->
                        <polygon points="60,18 98,42 56,57 42,30" fill="#A58246" stroke="#6E501F" stroke-width="0.7" />
                        <!-- Left Sunlit Front Gable Roof Facet -->
                        <polygon points="21,44 42,27 57,57 26,45" fill="#E8CE99" stroke="#FFF8E6" stroke-width="0.7" />
                        <!-- Roof Ridge & Front Metallic Trim Highlight -->
                        <polyline points="21,44 42,27 60,18 98,42" fill="none" stroke="#FFF8E6" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" />
                        <line x1="42" y1="27" x2="57" y2="57" stroke="#FFF5D8" stroke-width="1.15" stroke-opacity="0.85" />
                    </g>
                </g>

                <!-- HomeServices Brand Name: Crisp Locked Coordinates (Zero Ghosting) -->
                <text x="166" y="122"
                      font-family="'Playfair Display', Georgia, serif"
                      font-size="80"
                      font-weight="700"
                      letter-spacing="-0.8"
                      fill="none"
                      stroke="url(#hsMetallicGoldGrad)"
                      stroke-width="1.6"
                      class="hs-intro-stroke-trace hs-intro-brand-text">HomeServices</text>

                <text x="166" y="122"
                      font-family="'Playfair Display', Georgia, serif"
                      font-size="80"
                      font-weight="700"
                      letter-spacing="-0.8"
                      fill="url(#hsMetallicGoldGrad)"
                      fill-opacity="0.22"
                      class="hs-intro-brand-fill">HomeServices</text>

                <!-- Stage 4: Animated Golden Specular Light Sweep Across Logo & Brand Mark -->
                <g clip-path="url(#hsLogoSweepClip)">
                    <rect class="hs-intro-light-sweep" x="-280" y="0" width="260" height="230" transform="skewX(-22)" fill="url(#hsGoldSweepGrad)" />
                </g>

                <!-- Stage 5: Hairline Champagne Accent Rule & Tagline -->
                <line x1="168" y1="142" x2="710" y2="142"
                      stroke="url(#hsMetallicGoldGrad)"
                      stroke-width="1"
                      stroke-opacity="0.65"
                      class="hs-intro-rule-reveal" />

                <text x="168" y="168"
                      font-family="'Inter', system-ui, sans-serif"
                      font-size="14.5"
                      font-weight="600"
                      letter-spacing="5.2"
                      fill="#F7F3EB"
                      class="hs-intro-tagline-reveal">YOUR HOME, OUR PRIORITY.</text>
            </g>
        </svg>
    </svg>

    <!-- Minimal Bottom Controls & Skip Intro -->
    <div class="hs-intro-controls">
        <span class="hs-intro-eyebrow">BESPOKE CONCIERGE CARE</span>
        <button type="button" id="hsSkipIntroBtn" class="hs-skip-intro-btn" aria-label="Skip brand introduction animation">
            <span>Skip Intro</span>
            <i class="bi bi-arrow-right-short"></i>
        </button>
    </div>
</div>

<script>
(function () {
    const STORAGE_KEY = 'hs_intro_seen';
    const overlay = document.getElementById('hsLogoIntroOverlay');
    const skipBtn = document.getElementById('hsSkipIntroBtn');
    const canvas = document.getElementById('hsGoldParticleCanvas');
    const root = document.documentElement;

    if (!overlay) return;

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let alreadySeen = false;
    try {
        alreadySeen = sessionStorage.getItem(STORAGE_KEY) === '1';
    } catch (e) {
        alreadySeen = false;
    }

    let particleRaf = null;
    let ambientTimer = null;
    let sweepTimer = null;
    let exitTimer = null;
    let hideTimer = null;

    function markIntroDone() {
        try {
            sessionStorage.setItem(STORAGE_KEY, '1');
        } catch (e) {}
    }

    function stopParticles() {
        if (particleRaf !== null) {
            cancelAnimationFrame(particleRaf);
            particleRaf = null;
        }
    }

    function cleanupIntro(immediate = false) {
        markIntroDone();
        clearTimeout(ambientTimer);
        clearTimeout(sweepTimer);
        clearTimeout(exitTimer);
        clearTimeout(hideTimer);

        if (immediate) {
            stopParticles();
            overlay.style.display = 'none';
            overlay.setAttribute('aria-hidden', 'true');
            root.classList.remove('hs-intro-pending', 'hs-intro-playing');
            return;
        }

        overlay.classList.add('is-exiting');
        hideTimer = setTimeout(() => {
            stopParticles();
            overlay.style.display = 'none';
            overlay.setAttribute('aria-hidden', 'true');
            root.classList.remove('hs-intro-pending', 'hs-intro-playing');
        }, 950);
    }

    if (alreadySeen || prefersReduced) {
        cleanupIntro(true);
        return;
    }

    // Subtle Floating Champagne-Gold Particles Converging Toward House Logo
    function startGoldParticles() {
        if (!canvas || !canvas.getContext) return;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        let w = window.innerWidth;
        let h = window.innerHeight;
        const dpr = Math.min(window.devicePixelRatio || 1, 2);

        function resizeCanvas() {
            w = window.innerWidth;
            h = window.innerHeight;
            canvas.width = Math.floor(w * dpr);
            canvas.height = Math.floor(h * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        }
        resizeCanvas();
        window.addEventListener('resize', resizeCanvas, { passive: true });

        // Approximate house-emblem target center relative to responsive centered SVG
        const getLogoFocus = () => ({
            x: w < 576 ? w * 0.24 : w * 0.34,
            y: h * 0.48
        });

        const count = w < 640 ? 16 : 26;
        const particles = [];
        for (let i = 0; i < count; i++) {
            const angle = (Math.PI * 2 * i) / count + (Math.random() * 0.45 - 0.22);
            const radius = Math.max(w, h) * (0.2 + Math.random() * 0.28);
            const focus = getLogoFocus();
            const isConverger = i < Math.floor(count * 0.65);

            particles.push({
                x: focus.x + Math.cos(angle) * radius,
                y: focus.y + Math.sin(angle) * (radius * 0.65),
                vx: (Math.random() - 0.5) * 0.25,
                vy: -(0.12 + Math.random() * 0.28),
                offsetX: (Math.random() - 0.5) * 64,
                offsetY: (Math.random() - 0.5) * 64,
                size: 1.1 + Math.random() * 1.9,
                alpha: 0.28 + Math.random() * 0.52,
                phase: Math.random() * Math.PI * 2,
                converger: isConverger
            });
        }

        const startTime = performance.now();

        function render(now) {
            const elapsed = (now - startTime) / 1000;
            const focus = getLogoFocus();
            ctx.clearRect(0, 0, w, h);

            // Fade particles out smoothly during zoom-out exit
            const globalFade = elapsed > 2.45 ? Math.max(0, 1 - (elapsed - 2.45) / 0.85) : Math.min(1, elapsed / 0.45);

            for (let i = 0; i < particles.length; i++) {
                const p = particles[i];

                if (p.converger && elapsed < 1.5) {
                    // Gently pull particle inward toward the house emblem
                    const tx = focus.x + p.offsetX * (1 - Math.min(1, elapsed / 1.35));
                    const ty = focus.y + p.offsetY * (1 - Math.min(1, elapsed / 1.35));
                    p.x += (tx - p.x) * 0.055;
                    p.y += (ty - p.y) * 0.055;
                } else {
                    // Calm ambient upward champagne shimmer
                    p.x += p.vx + Math.sin(elapsed * 0.9 + p.phase) * 0.14;
                    p.y += p.vy;
                }

                const shimmer = 0.65 + 0.35 * Math.sin(elapsed * 2.2 + p.phase);
                const convergeDim = p.converger && elapsed > 1.25 ? Math.max(0.18, 1 - (elapsed - 1.25) * 0.75) : 1;
                const a = p.alpha * shimmer * globalFade * convergeDim;

                if (a <= 0.01) continue;

                const grad = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.size * 2.8);
                grad.addColorStop(0, `rgba(255, 244, 214, ${a})`);
                grad.addColorStop(0.45, `rgba(198, 166, 107, ${a * 0.7})`);
                grad.addColorStop(1, 'rgba(198, 166, 107, 0)');

                ctx.fillStyle = grad;
                ctx.beginPath();
                ctx.arc(p.x, p.y, p.size * 2.8, 0, Math.PI * 2);
                ctx.fill();
            }

            particleRaf = requestAnimationFrame(render);
        }

        particleRaf = requestAnimationFrame(render);
    }

    // Play 6-stage cinematic brand reveal
    overlay.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(() => {
        root.classList.add('hs-intro-playing');
        startGoldParticles();
    });

    if (skipBtn) {
        skipBtn.addEventListener('click', function () {
            cleanupIntro(false);
        });
    }

    document.addEventListener('keydown', function onKey(e) {
        if (e.key === 'Escape' && root.classList.contains('hs-intro-playing')) {
            document.removeEventListener('keydown', onKey);
            cleanupIntro(false);
        }
    });

    // Stage 2: Subtle ambient glow & interior warmth (~150ms)
    ambientTimer = setTimeout(() => {
        overlay.classList.add('is-lit');
    }, 150);

    // Stage 4: Specular golden sweep emphasis (~950ms)
    sweepTimer = setTimeout(() => {
        overlay.classList.add('is-sweeping');
    }, 950);

    // Stage 6: Smooth cinematic zoom-out & fade into homepage (~2.65s)
    exitTimer = setTimeout(() => {
        cleanupIntro(false);
    }, 2650);
})();
</script>
