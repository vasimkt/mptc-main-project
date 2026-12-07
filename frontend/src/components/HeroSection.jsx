import { Suspense, lazy, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AnimatePresence,
  motion,
  useMotionValue,
  useReducedMotion,
  useScroll,
  useSpring,
  useTransform,
} from 'framer-motion';
import {
  ArrowRight,
  BookOpen,
  ChevronDown,
  GraduationCap,
  MapPin,
  Pause,
  Play,
  ShieldCheck,
  Users,
} from 'lucide-react';
import { appUrl } from '../lib/api';

const HeroWebGLBackdrop = lazy(() => import('./HeroWebGLBackdrop'));

function supportsWebGL() {
  if (typeof window === 'undefined') return false;
  try {
    const c = document.createElement('canvas');
    return !!(c.getContext('webgl') || c.getContext('experimental-webgl'));
  } catch {
    return false;
  }
}

const HERO_SLIDES = [
  {
    src: 'assets/college-building.webp',
    label: 'Main Academic Building',
    subtitle: 'IHRD Engineering Campus · Vadakara',
  },
  {
    src: 'assets/college-courtyard.png',
    label: 'Central Campus Courtyard',
    subtitle: 'Student Hub & Green Campus',
  },
  {
    src: 'assets/image.png',
    label: 'Departmental Blocks',
    subtitle: '5 AICTE-Approved Diploma Branches',
  },
  {
    src: 'assets/image copy.png',
    label: 'Campus Grounds',
    subtitle: 'Established in 1988 · Govt. of Kerala',
  },
];

const HEADLINE_WORDS = ['Welcome', 'to', 'Model', 'Polytechnic', 'College'];

export default function HeroSection() {
  const prefersReduced = useReducedMotion();
  const heroRef = useRef(null);
  const stageRef = useRef(null);
  const [activeIdx, setActiveIdx] = useState(0);
  const [paused, setPaused] = useState(false);
  const [enableWebGL, setEnableWebGL] = useState(false);

  useEffect(() => {
    if (prefersReduced || typeof window === 'undefined') {
      setEnableWebGL(false);
      return;
    }
    const isWideDesktop = window.matchMedia('(min-width: 768px) and (hover: hover)').matches;
    if (isWideDesktop && supportsWebGL()) {
      setEnableWebGL(true);
    }
  }, [prefersReduced]);

  const rawX = useMotionValue(0);
  const rawY = useMotionValue(0);
  const rotateY = useSpring(rawX, { stiffness: 130, damping: 24 });
  const rotateX = useSpring(rawY, { stiffness: 130, damping: 24 });

  const handleStagePointer = (e) => {
    if (prefersReduced || !stageRef.current) return;
    const rect = stageRef.current.getBoundingClientRect();
    if (!rect.width || !rect.height) return;
    const nx = (e.clientX - rect.left) / rect.width - 0.5;
    const ny = (e.clientY - rect.top) / rect.height - 0.5;
    rawX.set(nx * 2.5);
    rawY.set(-ny * 2.5);
  };

  const resetStagePointer = () => {
    rawX.set(0);
    rawY.set(0);
  };

  const { scrollYProgress } = useScroll({
    target: heroRef,
    offset: ['start start', 'end start'],
  });

  const bgY = useTransform(scrollYProgress, [0, 1], prefersReduced ? ['0%', '0%'] : ['0%', '12%']);
  const bgScale = useTransform(scrollYProgress, [0, 1], prefersReduced ? [1, 1] : [1.01, 1.07]);

  useEffect(() => {
    if (paused || prefersReduced) return undefined;
    const timer = window.setInterval(() => {
      setActiveIdx((prev) => (prev + 1) % HERO_SLIDES.length);
    }, 5200);
    return () => window.clearInterval(timer);
  }, [paused, prefersReduced]);

  const activeSlide = HERO_SLIDES[activeIdx];

  const scrollToCampusIntro = () => {
    const target = document.getElementById('campus-intro');
    if (target) {
      target.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth' });
    }
  };

  return (
    <section
      ref={heroRef}
      data-surface="dark"
      className={`relative isolate overflow-hidden bg-[#08271d] text-white ${
        paused ? 'hero-paused' : ''
      }`}
      aria-label="Hero showcase"
    >
      {/* Single Full-Bleed Architectural Campus Photography */}
      <motion.div
        style={{ y: bgY, scale: bgScale }}
        className="pointer-events-none absolute inset-0 -z-20"
        aria-hidden="true"
      >
        <img
          src={appUrl('assets/college-building.webp')}
          alt=""
          fetchPriority="high"
          className="h-full w-full object-cover object-center opacity-32"
        />
      </motion.div>

      {/* Calm Forest-Emerald Gradient Scrim */}
      <div
        className="pointer-events-none absolute inset-0 -z-10"
        style={{
          background:
            'linear-gradient(112deg var(--in-oklab), rgba(8, 39, 29, 0.95) 0%, rgba(13, 52, 38, 0.88) 54%, rgba(8, 35, 25, 0.86) 100%)',
        }}
        aria-hidden="true"
      />

      <div
        className="hero-orb-a pointer-events-none absolute -top-28 -right-24 -z-10 h-[26rem] w-[26rem] rounded-full bg-emerald-400/10 blur-3xl"
        aria-hidden="true"
      />

      {enableWebGL && (
        <Suspense fallback={null}>
          <HeroWebGLBackdrop paused={paused} />
        </Suspense>
      )}

      <div className="mx-auto grid max-w-7xl items-center gap-12 px-4 pt-12 pb-12 sm:px-6 md:pt-16 md:pb-16 lg:grid-cols-12 lg:px-8">
        {/* Left: Authoritative Institutional Editorial Copy & Balanced CTAs */}
        <div className="lg:col-span-7">
          <motion.div
            initial={prefersReduced ? false : { opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.42, ease: [0.22, 1, 0.36, 1] }}
            className="mb-4 flex items-center gap-3 text-xs font-semibold tracking-[0.14em] text-[#dceee4]/90 uppercase"
          >
            <span className="inline-block h-px w-8 bg-[#c99a45]" aria-hidden="true" />
            <span>Government Polytechnic · IHRD Kerala · Est. 1988</span>
          </motion.div>

          <h1 className="hero-display-title font-serif text-white">
            {HEADLINE_WORDS.map((word, idx) => (
              <span key={word} className="mr-3 inline-block overflow-hidden align-bottom pb-1">
                <motion.span
                  initial={prefersReduced ? false : { y: '100%', opacity: 0 }}
                  animate={{ y: 0, opacity: 1 }}
                  transition={{
                    duration: prefersReduced ? 0 : 0.48,
                    delay: prefersReduced ? 0 : 0.04 + idx * 0.055,
                    ease: [0.22, 1, 0.36, 1],
                  }}
                  className={`inline-block ${
                    word === 'Polytechnic' ? 'italic text-[#dceee4]' : ''
                  }`}
                >
                  {word}
                </motion.span>
              </span>
            ))}
          </h1>

          <motion.p
            initial={prefersReduced ? false : { opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.45, delay: prefersReduced ? 0 : 0.32, ease: [0.22, 1, 0.36, 1] }}
            className="text-pretty-copy mt-5 max-w-[54ch] text-base leading-[1.65] text-emerald-50/88 sm:text-[17px]"
          >
            Managed by IHRD (Government of Kerala), approved by AICTE, and affiliated to the Board of
            Technical Education, Kerala. Empowering diploma engineers with modern laboratories,
            workshops, and practical excellence.
          </motion.p>

          <motion.div
            initial={prefersReduced ? false : { opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.42, delay: prefersReduced ? 0 : 0.38 }}
            className="mt-4 flex items-center gap-2 text-sm text-[#c8e6d7]/90"
          >
            <MapPin className="h-4 w-4 shrink-0 text-[#c99a45]" aria-hidden="true" />
            <span>Cherusseri Road, Nut Street PO, Vadakara – 673104, Kozhikode</span>
          </motion.div>

          {/* Harmonized Hero Action Group */}
          <motion.div
            initial={prefersReduced ? false : { opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.45, delay: prefersReduced ? 0 : 0.44, ease: [0.22, 1, 0.36, 1] }}
            className="mt-8 flex flex-wrap items-center gap-3"
          >
            <Link
              to="/question-banks"
              className="group inline-flex min-h-[46px] items-center gap-2.5 rounded-xl bg-white px-5 py-3 text-sm font-bold text-[#0f3d2e] shadow-[0_8px_24px_-6px_rgba(4,18,13,0.45)] transition duration-200 hover:-translate-y-0.5 hover:bg-[#edf5f0] hover:shadow-[0_12px_28px_-6px_rgba(4,18,13,0.5)] active:scale-[0.985]"
            >
              <BookOpen className="h-4 w-4 text-[#1a5c45] transition-transform duration-200 group-hover:scale-105" aria-hidden="true" />
              <span>Question Banks &amp; Notes</span>
              <ArrowRight className="h-4 w-4 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
            </Link>

            <a
              href={appUrl('login/teacher-login.php')}
              className="group inline-flex min-h-[46px] items-center gap-2.5 rounded-xl border border-white/25 bg-[#124534]/85 px-5 py-3 text-sm font-semibold text-white shadow-[0_6px_18px_-6px_rgba(0,0,0,0.35)] transition duration-200 hover:-translate-y-0.5 hover:border-white/45 hover:bg-[#1a5c45] active:scale-[0.985]"
            >
              <Users className="h-4 w-4 text-[#b8e2cc]" aria-hidden="true" />
              <span>Faculty &amp; HOD Portal</span>
            </a>

            <a
              href={appUrl('login/student-login.php')}
              className="group inline-flex min-h-[46px] items-center gap-2.5 rounded-xl border border-white/25 bg-[#124534]/85 px-5 py-3 text-sm font-semibold text-white shadow-[0_6px_18px_-6px_rgba(0,0,0,0.35)] transition duration-200 hover:-translate-y-0.5 hover:border-white/45 hover:bg-[#1a5c45] active:scale-[0.985]"
            >
              <GraduationCap className="h-4 w-4 text-[#b8e2cc]" aria-hidden="true" />
              <span>Student Portal</span>
            </a>
          </motion.div>

          {/* Subtle Institutional Trust Metadata */}
          <motion.div
            initial={prefersReduced ? false : { opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ delay: prefersReduced ? 0 : 0.55, duration: 0.45 }}
            className="mt-8 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-white/12 pt-5 text-xs font-medium text-emerald-100/80"
          >
            <span className="inline-flex items-center gap-1.5">
              <ShieldCheck className="h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
              Role-Based Academic Portal
            </span>
            <span aria-hidden="true">·</span>
            <span>5 Engineering Diploma Branches</span>
            <span aria-hidden="true">·</span>
            <span>BTE Kerala Curriculum</span>
          </motion.div>
        </div>

        {/* Right: Clean Non-Overlapping Campus Gallery Showcase */}
        <motion.div
          ref={stageRef}
          onPointerMove={handleStagePointer}
          onPointerLeave={resetStagePointer}
          style={{ perspective: 1400 }}
          initial={prefersReduced ? false : { opacity: 0, y: 16 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.5, delay: prefersReduced ? 0 : 0.2, ease: [0.22, 1, 0.36, 1] }}
          className="relative lg:col-span-5"
        >
          <motion.div
            style={prefersReduced ? undefined : { rotateX, rotateY }}
            className="overflow-hidden rounded-2xl border border-white/15 bg-[#0a2b20]/92 p-3 shadow-[0_24px_60px_-15px_rgba(0,0,0,0.5)]"
          >
            <div className="relative aspect-[4/3] overflow-hidden rounded-xl bg-[#061e16]">
              <AnimatePresence mode="wait">
                <motion.img
                  key={activeSlide.src}
                  src={appUrl(activeSlide.src)}
                  alt={activeSlide.label}
                  initial={prefersReduced ? { opacity: 1 } : { opacity: 0, scale: 1.03 }}
                  animate={{ opacity: 1, scale: 1 }}
                  exit={prefersReduced ? { opacity: 0 } : { opacity: 0 }}
                  transition={{ duration: prefersReduced ? 0 : 0.45, ease: [0.22, 1, 0.36, 1] }}
                  className="h-full w-full object-cover"
                />
              </AnimatePresence>

              <button
                type="button"
                onClick={() => setPaused((p) => !p)}
                aria-label={paused ? 'Play campus slideshow' : 'Pause campus slideshow'}
                className="absolute top-3 right-3 inline-flex h-8 w-8 items-center justify-center rounded-full border border-white/25 bg-[#08271d]/80 text-white backdrop-blur-sm transition hover:bg-[#08271d] active:scale-[0.94]"
              >
                {paused ? <Play className="h-3.5 w-3.5" aria-hidden="true" /> : <Pause className="h-3.5 w-3.5" aria-hidden="true" />}
              </button>
            </div>

            {/* Structured Non-Overlapping Caption Strip */}
            <div className="mt-3 flex flex-wrap items-center justify-between gap-2 px-1">
              <div>
                <p className="text-sm font-semibold text-white">{activeSlide.label}</p>
                <p className="text-xs text-emerald-200/80">{activeSlide.subtitle}</p>
              </div>
              <span className="shrink-0 rounded-lg border border-white/15 bg-white/8 px-2.5 py-1 text-[11px] font-medium text-emerald-100">
                AICTE · BTE Kerala
              </span>
            </div>

            {/* Clean 4-Thumbnail Switcher Strip */}
            <div className="mt-3 grid grid-cols-4 gap-2">
              {HERO_SLIDES.map((slide, idx) => {
                const selected = idx === activeIdx;
                return (
                  <button
                    key={slide.src}
                    type="button"
                    onClick={() => setActiveIdx(idx)}
                    aria-label={`View ${slide.label}`}
                    aria-pressed={selected}
                    className={`group relative aspect-[4/3] overflow-hidden rounded-lg border transition duration-200 active:scale-[0.97] ${
                      selected
                        ? 'border-[#8fdab6] ring-2 ring-[#8fdab6]/60 opacity-100'
                        : 'border-white/15 opacity-70 hover:opacity-100'
                    }`}
                  >
                    <img
                      src={appUrl(slide.src)}
                      alt=""
                      decoding="async"
                      className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                    />
                  </button>
                );
              })}
            </div>
          </motion.div>
        </motion.div>
      </div>

      {/* Subtle Scroll Exploration Cue */}
      <div className="flex justify-center pb-6">
        <button
          type="button"
          onClick={scrollToCampusIntro}
          className="group inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/6 px-4 py-1.5 text-xs font-medium text-emerald-100/85 transition hover:border-white/30 hover:bg-white/12 hover:text-white active:scale-[0.98]"
        >
          <span>Explore Campus &amp; Academics</span>
          <ChevronDown className="hero-scroll-bob h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
        </button>
      </div>
    </section>
  );
}
