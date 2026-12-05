import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { AnimatePresence, motion, useReducedMotion, useScroll, useTransform } from 'framer-motion';
import {
  ArrowRight,
  BookOpen,
  GraduationCap,
  MapPin,
  Pause,
  Play,
  ShieldCheck,
  Sparkles,
  Users,
} from 'lucide-react';
import { appUrl } from '../lib/api';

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
  const [activeIdx, setActiveIdx] = useState(0);
  const [paused, setPaused] = useState(false);

  const { scrollYProgress } = useScroll({
    target: heroRef,
    offset: ['start start', 'end start'],
  });

  const bgY = useTransform(scrollYProgress, [0, 1], prefersReduced ? ['0%', '0%'] : ['0%', '18%']);
  const bgScale = useTransform(scrollYProgress, [0, 1], prefersReduced ? [1, 1] : [1.03, 1.12]);

  useEffect(() => {
    if (paused || prefersReduced) return undefined;
    const timer = window.setInterval(() => {
      setActiveIdx((prev) => (prev + 1) % HERO_SLIDES.length);
    }, 4800);
    return () => window.clearInterval(timer);
  }, [paused, prefersReduced]);

  const activeSlide = HERO_SLIDES[activeIdx];

  return (
    <section
      ref={heroRef}
      className="relative isolate overflow-hidden bg-[#072219] text-white"
      aria-label="Hero showcase"
    >
      {/* Parallax Background Campus Imagery */}
      <motion.div
        style={{ y: bgY, scale: bgScale }}
        className="pointer-events-none absolute inset-0 -z-10 grid grid-cols-1 sm:grid-cols-2"
        aria-hidden="true"
      >
        <img
          src={appUrl('assets/college-building.webp')}
          alt=""
          className="h-full w-full object-cover opacity-45"
        />
        <img
          src={appUrl('assets/college-courtyard.png')}
          alt=""
          className="hidden h-full w-full object-cover opacity-40 sm:block"
        />
      </motion.div>

      {/* Deep Forest Green Gradient & Subtle Radial Glow */}
      <div
        className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-br from-[#072219]/95 via-[#0f3d2e]/85 to-[#072219]/90"
        aria-hidden="true"
      />
      <div
        className="pointer-events-none absolute -top-28 -right-24 -z-10 h-96 w-96 rounded-full bg-emerald-400/15 blur-3xl"
        aria-hidden="true"
      />

      <div className="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 md:py-22 lg:grid-cols-12 lg:px-8">
        {/* Left: Editorial Copy & Sequential CTAs */}
        <div className="lg:col-span-7">
          <motion.div
            initial={prefersReduced ? false : { opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.45 }}
            className="mb-5 inline-flex items-center gap-2 rounded-full border border-emerald-300/30 bg-white/10 px-4 py-1.5 text-xs font-semibold tracking-widest text-emerald-200 uppercase backdrop-blur-md"
          >
            <Sparkles className="h-3.5 w-3.5 text-amber-300" aria-hidden="true" />
            Model Polytechnic College · Vadakara · Est. 1988
          </motion.div>

          <h1 className="font-serif text-4xl leading-[1.08] tracking-tight text-white sm:text-5xl lg:text-6xl">
            {HEADLINE_WORDS.map((word, idx) => (
              <motion.span
                key={word}
                initial={prefersReduced ? false : { opacity: 0, y: 22 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{
                  duration: prefersReduced ? 0 : 0.45,
                  delay: prefersReduced ? 0 : 0.08 + idx * 0.07,
                  ease: [0.22, 1, 0.36, 1],
                }}
                className={`mr-3 inline-block ${
                  word === 'Polytechnic' ? 'italic text-emerald-300' : ''
                }`}
              >
                {word}
              </motion.span>
            ))}
          </h1>

          <motion.p
            initial={prefersReduced ? false : { opacity: 0, y: 16 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.5, delay: prefersReduced ? 0 : 0.42 }}
            className="mt-5 max-w-xl text-base leading-relaxed text-emerald-100/90 sm:text-lg"
          >
            Managed by IHRD (Government of Kerala), approved by AICTE, and affiliated to the
            Board of Technical Education, Kerala. Empowering diploma engineers with modern
            laboratories, workshops, and practical excellence.
          </motion.p>

          <motion.div
            initial={prefersReduced ? false : { opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.45, delay: prefersReduced ? 0 : 0.52 }}
            className="mt-4 inline-flex items-center gap-2 text-sm text-emerald-200/90"
          >
            <MapPin className="h-4 w-4 shrink-0 text-amber-300" aria-hidden="true" />
            <span>Cherusseri Road, Nut Street PO, Vadakara – 673104, Kozhikode</span>
          </motion.div>

          {/* 3 Staggered CTA Buttons */}
          <div className="mt-8 flex flex-wrap gap-3.5">
            <motion.div
              initial={prefersReduced ? false : { opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.4, delay: prefersReduced ? 0 : 0.6 }}
            >
              <Link
                to="/question-banks"
                className="group inline-flex min-h-[48px] items-center gap-2.5 rounded-xl bg-white px-5 py-3 text-sm font-bold text-[#0f3d2e] shadow-lg transition hover:-translate-y-0.5 hover:bg-emerald-50"
              >
                <BookOpen className="h-4.5 w-4.5 text-[#1a5c45] transition-transform group-hover:scale-110" aria-hidden="true" />
                Question Banks &amp; Notes
                <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
              </Link>
            </motion.div>

            <motion.div
              initial={prefersReduced ? false : { opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.4, delay: prefersReduced ? 0 : 0.7 }}
            >
              <a
                href={appUrl('login/teacher-login.php')}
                className="group inline-flex min-h-[48px] items-center gap-2.5 rounded-xl border border-white/30 bg-white/12 px-5 py-3 text-sm font-semibold text-white backdrop-blur-md transition hover:-translate-y-0.5 hover:bg-white/22"
              >
                <Users className="h-4.5 w-4.5 text-emerald-300" aria-hidden="true" />
                Faculty &amp; HOD Portal
              </a>
            </motion.div>

            <motion.div
              initial={prefersReduced ? false : { opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.4, delay: prefersReduced ? 0 : 0.8 }}
            >
              <a
                href={appUrl('login/student-login.php')}
                className="group inline-flex min-h-[48px] items-center gap-2.5 rounded-xl border border-emerald-300/35 bg-emerald-500/20 px-5 py-3 text-sm font-semibold text-white backdrop-blur-md transition hover:-translate-y-0.5 hover:bg-emerald-500/30"
              >
                <GraduationCap className="h-4.5 w-4.5 text-amber-300" aria-hidden="true" />
                Student Portal
              </a>
            </motion.div>
          </div>

          {/* Quick Trust Pill */}
          <motion.div
            initial={prefersReduced ? false : { opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ delay: prefersReduced ? 0 : 0.9, duration: 0.5 }}
            className="mt-8 flex flex-wrap items-center gap-5 text-xs font-medium text-emerald-100/80"
          >
            <span className="inline-flex items-center gap-1.5">
              <ShieldCheck className="h-4 w-4 text-emerald-300" aria-hidden="true" />
              Role-Based Academic Portal
            </span>
            <span>·</span>
            <span>5 Engineering Diploma Branches</span>
            <span>·</span>
            <span>BTE Kerala Curriculum</span>
          </motion.div>
        </div>

        {/* Right: Interactive Animated Campus Showcase & Floating Gallery */}
        <motion.div
          initial={prefersReduced ? false : { opacity: 0, y: 24, scale: 0.96 }}
          animate={{ opacity: 1, y: 0, scale: 1 }}
          transition={{ duration: 0.65, delay: prefersReduced ? 0 : 0.35, ease: [0.22, 1, 0.36, 1] }}
          className="lg:col-span-5"
        >
          <div className="relative rounded-3xl border border-white/20 bg-white/10 p-3 shadow-2xl backdrop-blur-md">
            <div className="relative aspect-[4/3] overflow-hidden rounded-2xl bg-[#072219]">
              <AnimatePresence mode="wait">
                <motion.img
                  key={activeSlide.src}
                  src={appUrl(activeSlide.src)}
                  alt={activeSlide.label}
                  initial={prefersReduced ? { opacity: 1 } : { opacity: 0, scale: 1.05 }}
                  animate={{ opacity: 1, scale: 1 }}
                  exit={prefersReduced ? { opacity: 0 } : { opacity: 0, scale: 0.98 }}
                  transition={{ duration: prefersReduced ? 0 : 0.5, ease: [0.22, 1, 0.36, 1] }}
                  className="h-full w-full object-cover"
                />
              </AnimatePresence>
              <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-[#072219]/90 via-[#072219]/40 to-transparent p-4">
                <p className="text-sm font-bold text-white">{activeSlide.label}</p>
                <p className="text-xs text-emerald-200">{activeSlide.subtitle}</p>
              </div>
              <button
                type="button"
                onClick={() => setPaused((p) => !p)}
                aria-label={paused ? 'Play campus gallery slideshow' : 'Pause campus gallery slideshow'}
                className="absolute top-3 right-3 inline-flex h-9 w-9 items-center justify-center rounded-full border border-white/25 bg-[#072219]/70 text-white backdrop-blur-sm transition hover:bg-[#072219]"
              >
                {paused ? <Play className="h-4 w-4" /> : <Pause className="h-4 w-4" />}
              </button>
            </div>

            {/* Thumbnail Strip */}
            <div className="mt-3 grid grid-cols-4 gap-2.5">
              {HERO_SLIDES.map((slide, idx) => {
                const selected = idx === activeIdx;
                return (
                  <button
                    key={slide.src}
                    type="button"
                    onClick={() => setActiveIdx(idx)}
                    aria-label={`View ${slide.label}`}
                    aria-pressed={selected}
                    className={`group relative aspect-[4/3] overflow-hidden rounded-xl border-2 transition ${
                      selected
                        ? 'border-emerald-300 shadow-md scale-[1.03]'
                        : 'border-white/20 opacity-75 hover:opacity-100 hover:-translate-y-0.5'
                    }`}
                  >
                    <img
                      src={appUrl(slide.src)}
                      alt=""
                      className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-110"
                    />
                  </button>
                );
              })}
            </div>
          </div>
        </motion.div>
      </div>
    </section>
  );
}
