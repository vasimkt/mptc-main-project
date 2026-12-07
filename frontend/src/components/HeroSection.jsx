import { useEffect, useRef, useState } from 'react';
import { motion, useReducedMotion } from 'framer-motion';
import { ArrowDown, ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { appUrl } from '../lib/api';

const HERO_RIBBON_PHOTOS = [
  {
    src: 'assets/college-building.webp',
    label: 'Main Academic Building',
    sub: 'Administrative & Academic Block · Vadakara',
  },
  {
    src: 'assets/college-courtyard.png',
    label: 'Central Campus Courtyard',
    sub: 'Green Student Quadrangle',
  },
  {
    src: 'departments/ce-image.webp',
    label: 'Computer Engineering Wing',
    sub: 'Software, Networking & Systems Labs',
  },
  {
    src: 'assets/image.png',
    label: 'Departmental Blocks',
    sub: '5 AICTE-Approved Engineering Streams',
  },
  {
    src: 'departments/workshop-lab-image.webp',
    label: 'Central Engineering Workshop',
    sub: 'Machining, Fabrication & Practical Training',
  },
  {
    src: 'assets/image copy.png',
    label: 'Campus Lawns & Grounds',
    sub: 'Established 1988 · IHRD Govt. of Kerala',
  },
  {
    src: 'departments/bme-image.webp',
    label: 'Biomedical Instrumentation Lab',
    sub: 'Healthcare Technology & Diagnostics',
  },
  {
    src: 'departments/ele-image.webp',
    label: 'Electronics & PCB Lab',
    sub: 'Embedded Systems & Automation',
  },
];

function formatIstTime() {
  try {
    return new Intl.DateTimeFormat('en-IN', {
      timeZone: 'Asia/Kolkata',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
    }).format(new Date());
  } catch {
    return '';
  }
}

export default function HeroSection() {
  const prefersReduced = useReducedMotion();
  const stageRef = useRef(null);
  const cardRefs = useRef([]);

  const phaseRef = useRef(0);
  const targetPhaseRef = useRef(null);
  const pointerTiltRef = useRef(0);
  const pausedRef = useRef(false);
  const stageWidthRef = useRef(1280);

  const [activeIdx, setActiveIdx] = useState(0);
  const [paused, setPaused] = useState(false);
  const [istClock, setIstClock] = useState(formatIstTime);

  useEffect(() => {
    pausedRef.current = paused;
  }, [paused]);

  useEffect(() => {
    const id = window.setInterval(() => setIstClock(formatIstTime()), 1000);
    return () => window.clearInterval(id);
  }, []);

  // Track responsive stage width cleanly with ResizeObserver
  useEffect(() => {
    const el = stageRef.current;
    if (!el || typeof ResizeObserver === 'undefined') return undefined;
    const measure = () => {
      stageWidthRef.current = el.clientWidth || window.innerWidth || 1280;
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  // Smooth 60fps 3D Concave Cylindrical Photo Carousel Engine (pure GPU transforms)
  useEffect(() => {
    let rafId = 0;
    let lastTs = performance.now();
    const N = HERO_RIBBON_PHOTOS.length;

    const tick = (now) => {
      const dt = Math.min(0.05, Math.max(0, (now - lastTs) * 0.001));
      lastTs = now;

      if (targetPhaseRef.current !== null) {
        // Shortest wrapped delta toward clicked photo target
        let diff = targetPhaseRef.current - phaseRef.current;
        while (diff > N / 2) diff -= N;
        while (diff < -N / 2) diff += N;
        if (Math.abs(diff) < 0.002 || prefersReduced) {
          phaseRef.current = targetPhaseRef.current;
          targetPhaseRef.current = null;
        } else {
          phaseRef.current += diff * Math.min(1, dt * 6.5);
        }
      } else if (!pausedRef.current && !prefersReduced && !document.hidden) {
        phaseRef.current = (phaseRef.current + dt * 0.24) % N;
      }

      const w = stageWidthRef.current;
      const isMobile = w < 640;
      const isTablet = w >= 640 && w < 1024;
      const cardW = isMobile ? Math.min(220, w * 0.62) : isTablet ? 250 : Math.min(310, w * 0.23);
      const gap = isMobile ? 14 : isTablet ? 18 : 22;
      const stepX = cardW + gap;
      const maxVisible = isMobile ? 1.85 : isTablet ? 2.55 : 3.25;

      const tiltBias = prefersReduced ? 0 : pointerTiltRef.current;
      const effPhase = phaseRef.current + tiltBias;

      // Nearest integer index for ruler & caption display
      const centeredIdx = ((Math.round(phaseRef.current) % N) + N) % N;
      setActiveIdx((prev) => (prev === centeredIdx ? prev : centeredIdx));

      for (let i = 0; i < N; i += 1) {
        const card = cardRefs.current[i];
        if (!card) continue;

        let d = ((i - effPhase) % N + N) % N;
        if (d > N / 2) d -= N;

        const absD = Math.abs(d);
        if (absD > maxVisible + 0.65) {
          card.style.opacity = '0';
          card.style.pointerEvents = 'none';
          card.style.transform = `translate3d(-50%, -50%, -400px) scale(0.8)`;
          continue;
        }

        // Concave cinema horizon curve: outer panels angle inward & expand vertically slightly
        const rotY = -d * (isMobile ? 13 : 10.5);
        const tz = Math.pow(absD, 1.55) * (isMobile ? 16 : 26);
        const tx = d * stepX * (1 - Math.min(0.14, absD * absD * 0.011));
        const sc = 1 + Math.min(0.24, absD * (isMobile ? 0.04 : 0.068));

        const fadeStart = maxVisible - 0.55;
        const opacity = absD <= fadeStart ? 1 : Math.max(0, 1 - (absD - fadeStart) / 0.95);

        card.style.width = `${cardW}px`;
        card.style.opacity = opacity.toFixed(3);
        card.style.pointerEvents = opacity > 0.2 ? 'auto' : 'none';
        card.style.zIndex = String(Math.round(10 + absD * 3));
        card.style.transform = `translate3d(calc(-50% + ${tx.toFixed(1)}px), -50%, ${tz.toFixed(1)}px) rotateY(${rotY.toFixed(2)}deg) scale(${sc.toFixed(3)})`;
      }

      rafId = window.requestAnimationFrame(tick);
    };

    rafId = window.requestAnimationFrame(tick);
    return () => window.cancelAnimationFrame(rafId);
  }, [prefersReduced]);

  const jumpTo = (idx) => {
    const N = HERO_RIBBON_PHOTOS.length;
    targetPhaseRef.current = ((idx % N) + N) % N;
  };

  const stepBy = (delta) => {
    const N = HERO_RIBBON_PHOTOS.length;
    const base = targetPhaseRef.current !== null ? targetPhaseRef.current : Math.round(phaseRef.current);
    targetPhaseRef.current = (((base + delta) % N) + N) % N;
  };

  const handlePointerMove = (e) => {
    if (prefersReduced || !stageRef.current) return;
    const rect = stageRef.current.getBoundingClientRect();
    if (!rect.width) return;
    const nx = (e.clientX - rect.left) / rect.width - 0.5;
    pointerTiltRef.current = nx * 0.35;
  };

  const resetPointer = () => {
    pointerTiltRef.current = 0;
  };

  const scrollToCampusIntro = () => {
    const target = document.getElementById('campus-intro');
    if (target) {
      target.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth' });
    }
  };

  const activePhoto = HERO_RIBBON_PHOTOS[activeIdx] || HERO_RIBBON_PHOTOS[0];

  return (
    <section
      data-surface="dark"
      className="relative isolate overflow-x-clip bg-[#041710] text-white"
      aria-label="Hero showcase"
    >
      {/* Atmospheric Deep Forest Glow & Subtle Edge Vignette */}
      <div
        className="pointer-events-none absolute inset-0 -z-20"
        style={{
          background:
            'radial-gradient(ellipse 90% 60% at 50% 42%, rgba(22, 88, 63, 0.42) 0%, rgba(5, 25, 17, 0.96) 72%, #03120c 100%)',
        }}
        aria-hidden="true"
      />
      <div
        className="pointer-events-none absolute inset-y-0 left-0 -z-10 w-24 bg-gradient-to-r from-[#1a5c45]/25 to-transparent sm:w-40"
        aria-hidden="true"
      />
      <div
        className="pointer-events-none absolute inset-y-0 right-0 -z-10 w-24 bg-gradient-to-l from-[#1a5c45]/25 to-transparent sm:w-40"
        aria-hidden="true"
      />

      <div className="mx-auto flex min-h-[calc(100dvh-6.25rem)] max-w-[1440px] flex-col justify-between px-4 pt-8 pb-6 sm:px-6 sm:pt-12 lg:px-8">
        {/* Top Centered High-Impact Architectural Lockup */}
        <motion.div
          initial={prefersReduced ? false : { opacity: 0, y: 14 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.5, ease: [0.22, 1, 0.36, 1] }}
          className="relative z-20 mx-auto max-w-6xl text-center"
        >
          <p className="mb-2 text-[11px] font-semibold tracking-[0.26em] text-[#9ae6c3]/85 uppercase sm:text-xs">
            IHRD · Government of Kerala · Est. 1988
          </p>
          <h1
            className="hero-display-title font-sans font-extrabold text-transparent bg-clip-text uppercase select-none"
            style={{
              backgroundImage: 'linear-gradient(180deg, #ffffff 15%, #b8d8c7 100%)',
            }}
          >
            Model Polytechnic College
          </h1>
        </motion.div>

        {/* Center: 3D Concave Panoramic Curved College Photo Arc */}
        <div
          ref={stageRef}
          onPointerMove={handlePointerMove}
          onPointerLeave={resetPointer}
          className="relative my-4 h-[250px] w-full select-none sm:my-6 sm:h-[310px] lg:h-[350px]"
          style={{
            perspective: '1150px',
            perspectiveOrigin: '50% 50%',
          }}
        >
          <div
            className="relative h-full w-full"
            style={{ transformStyle: 'preserve-3d' }}
          >
            {HERO_RIBBON_PHOTOS.map((photo, idx) => (
              <button
                key={photo.src}
                ref={(el) => {
                  cardRefs.current[idx] = el;
                }}
                type="button"
                onClick={() => jumpTo(idx)}
                aria-label={`Focus photo: ${photo.label}`}
                className="group absolute top-1/2 left-1/2 aspect-[16/10] overflow-hidden rounded-lg border border-white/15 bg-[#08271d] shadow-[0_24px_48px_-14px_rgba(0,0,0,0.85)] transition-[border-color] duration-200 hover:border-[#9ae6c3]/75 focus-visible:outline-2 focus-visible:outline-[#9ae6c3]"
                style={{
                  transformOrigin: 'center center',
                  willChange: 'transform, opacity',
                  backfaceVisibility: 'hidden',
                }}
              >
                <img
                  src={appUrl(photo.src)}
                  alt={photo.label}
                  fetchPriority={idx < 3 ? 'high' : 'auto'}
                  loading={idx < 3 ? 'eager' : 'lazy'}
                  className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                />
                <span
                  className="pointer-events-none absolute inset-x-0 bottom-0 h-14 bg-gradient-to-t from-[#03120c]/85 via-[#03120c]/30 to-transparent opacity-0 transition-opacity duration-300 group-hover:opacity-100"
                  aria-hidden="true"
                />
                <span className="pointer-events-none absolute inset-x-0 bottom-2 px-2.5 text-left text-[11px] font-semibold text-white opacity-0 transition-opacity duration-300 group-hover:opacity-100">
                  {photo.label}
                </span>
              </button>
            ))}
          </div>

          {/* Smooth Left & Right Deep Forest Rim Vignettes */}
          <div
            className="pointer-events-none absolute inset-y-0 left-0 z-30 w-10 bg-gradient-to-r from-[#041710] to-transparent sm:w-28 lg:w-36"
            aria-hidden="true"
          />
          <div
            className="pointer-events-none absolute inset-y-0 right-0 z-30 w-10 bg-gradient-to-l from-[#041710] to-transparent sm:w-28 lg:w-36"
            aria-hidden="true"
          />
        </div>

        {/* Lower Centered Copy + Cinematic Ruler Dial & Controls */}
        <motion.div
          initial={prefersReduced ? false : { opacity: 0, y: 10 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.45, delay: prefersReduced ? 0 : 0.2 }}
          className="relative z-20 mx-auto max-w-xl text-center"
        >
          <p className="text-[11px] font-medium tracking-[0.14em] text-emerald-100/80 uppercase sm:text-xs leading-relaxed">
            AICTE Approved &amp; Affiliated to BTE Kerala. Empowering Diploma Engineers Across Five
            Branches With Practical Laboratories &amp; Innovation.
          </p>

          {/* Scale Dial Ruler + Playback Controls */}
          <div className="mt-5 flex flex-col items-center gap-2.5">
            <div className="flex items-center gap-4 text-[11px] font-mono tracking-[0.22em] text-emerald-200/75 select-none">
              <button
                type="button"
                onClick={() => stepBy(-1)}
                aria-label="Previous campus photo"
                className="rounded-full p-1 text-emerald-100/70 transition hover:bg-white/10 hover:text-white"
              >
                <ChevronLeft className="h-3.5 w-3.5" aria-hidden="true" />
              </button>

              <div className="flex flex-col items-center">
                <span>
                  3 · · 2 · · 1 · · <strong className="text-white">0{activeIdx + 1}</strong> · · 1 · · 2 · · 3
                </span>
                <span className="mt-0.5 h-2.5 w-px bg-white/80" aria-hidden="true" />
              </div>

              <button
                type="button"
                onClick={() => stepBy(1)}
                aria-label="Next campus photo"
                className="rounded-full p-1 text-emerald-100/70 transition hover:bg-white/10 hover:text-white"
              >
                <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
              </button>
            </div>

            <div className="flex items-center gap-2.5 text-xs text-emerald-100/90">
              <span className="font-medium text-white">{activePhoto.label}</span>
              <span className="text-emerald-200/50" aria-hidden="true">·</span>
              <span className="hidden text-emerald-200/75 sm:inline">{activePhoto.sub}</span>
              <button
                type="button"
                onClick={() => setPaused((p) => !p)}
                aria-label={paused ? 'Play 3D photo ribbon' : 'Pause 3D photo ribbon'}
                className="ml-1 inline-flex h-6 w-6 items-center justify-center rounded-full border border-white/20 bg-white/8 text-white transition hover:bg-white/20"
              >
                {paused ? <Play className="h-3 w-3" aria-hidden="true" /> : <Pause className="h-3 w-3" aria-hidden="true" />}
              </button>
            </div>
          </div>
        </motion.div>

        {/* Bottom Architectural Perimeter Footer Row */}
        <div className="relative z-20 mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-4 text-[11px] font-mono tracking-widest text-emerald-200/65 uppercase">
          <span>VADAKARA · KERALA · 673104</span>
          <button
            type="button"
            onClick={scrollToCampusIntro}
            className="inline-flex items-center gap-1.5 font-sans text-xs font-medium tracking-normal normal-case text-emerald-100/85 transition hover:text-white"
          >
            <span>Explore Campus</span>
            <ArrowDown className="hero-scroll-bob h-3.5 w-3.5 text-[#c99a45]" aria-hidden="true" />
          </button>
          <span className="tabular-stat">{istClock ? `IST ${istClock}` : 'BTE KERALA'}</span>
        </div>
      </div>
    </section>
  );
}
