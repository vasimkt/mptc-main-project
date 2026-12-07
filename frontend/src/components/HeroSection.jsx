import { useRef } from 'react';
import {
  motion,
  useReducedMotion,
  useScroll,
  useSpring,
  useTransform,
} from 'framer-motion';
import { ChevronDown, Layers, MapPin, ShieldCheck, Sparkles } from 'lucide-react';
import { appUrl } from '../lib/api';

const TEASER_PHOTOS = [
  {
    src: 'assets/image.png',
    label: 'Departmental Wing',
    sub: '5 Engineering Streams',
  },
  {
    src: 'assets/college-building.webp',
    label: 'Main Academic Building',
    sub: 'Vadakara Campus · Est. 1988',
  },
  {
    src: 'assets/college-courtyard.png',
    label: 'Central Campus Courtyard',
    sub: 'Green Quadrangle',
  },
  {
    src: 'departments/workshop-lab-image.webp',
    label: 'Central Workshop & Labs',
    sub: 'Hands-on Training',
  },
];

const HEADLINE_WORDS = ['Welcome', 'to', 'Model', 'Polytechnic', 'College'];

const HERO_PILLARS = [
  { label: 'Est. 1988 · IHRD Kerala', Icon: ShieldCheck },
  { label: '5 AICTE Diploma Branches', Icon: Layers },
  { label: 'BTE Kerala Curriculum', Icon: Sparkles },
];

export default function HeroSection() {
  const prefersReduced = useReducedMotion();
  const scrollZoneRef = useRef(null);

  const { scrollYProgress } = useScroll({
    target: scrollZoneRef,
    offset: ['start 72%', 'end end'],
  });

  const smoothProgress = useSpring(scrollYProgress, {
    stiffness: 95,
    damping: 26,
    mass: 0.6,
  });

  // Outer flanking college photos glide smoothly inward/upward from sides as you scroll
  const leftOuterX = useTransform(smoothProgress, [0, 0.85], prefersReduced ? ['0%', '0%'] : ['-28%', '0%']);
  const rightOuterX = useTransform(smoothProgress, [0, 0.85], prefersReduced ? ['0%', '0%'] : ['28%', '0%']);
  const outerOpacity = useTransform(smoothProgress, [0, 0.45, 0.85], prefersReduced ? [1, 1, 1] : [0.22, 0.85, 1]);
  const outerScale = useTransform(smoothProgress, [0, 0.85], prefersReduced ? [1, 1] : [0.84, 1]);
  const outerY = useTransform(smoothProgress, [0, 0.85], prefersReduced ? [0, 0] : [36, 0]);

  // Core centerpiece campus photos start slightly larger/closer as initial hero teaser, then settle cleanly into grid
  const centerLeftX = useTransform(smoothProgress, [0, 0.85], prefersReduced ? ['0%', '0%'] : ['8%', '0%']);
  const centerRightX = useTransform(smoothProgress, [0, 0.85], prefersReduced ? ['0%', '0%'] : ['-8%', '0%']);
  const centerScale = useTransform(smoothProgress, [0, 0.85], prefersReduced ? [1, 1] : [1.04, 1]);
  const centerY = useTransform(smoothProgress, [0, 0.85], prefersReduced ? [0, 0] : [-8, 0]);

  const stageCaptionOpacity = useTransform(smoothProgress, [0.15, 0.7], prefersReduced ? [1, 1] : [0, 1]);

  const scrollToCampusIntro = () => {
    const target = document.getElementById('campus-intro');
    if (target) {
      target.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth' });
    }
  };

  return (
    <section
      data-surface="dark"
      className="relative isolate overflow-x-clip bg-[#08271d] text-white"
      aria-label="Hero showcase"
    >
      {/* Subtle Architectural Campus Tint Behind Hero */}
      <div className="pointer-events-none absolute inset-0 -z-20 overflow-hidden" aria-hidden="true">
        <img
          src={appUrl('assets/college-building.webp')}
          alt=""
          fetchPriority="high"
          className="h-full w-full object-cover object-center opacity-22"
        />
      </div>

      {/* Deep Calm Emerald Scrim */}
      <div
        className="pointer-events-none absolute inset-0 -z-10"
        style={{
          background:
            'linear-gradient(180deg var(--in-oklab), rgba(7, 34, 25, 0.94) 0%, rgba(10, 44, 32, 0.88) 45%, rgba(7, 32, 23, 0.96) 100%)',
        }}
        aria-hidden="true"
      />

      {/* Centered Top Editorial Heading Stage */}
      <div className="mx-auto max-w-5xl px-4 pt-10 pb-6 text-center sm:px-6 sm:pt-12 sm:pb-8 lg:px-8">
        <motion.div
          initial={prefersReduced ? false : { opacity: 0, y: 10 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.42, ease: [0.22, 1, 0.36, 1] }}
          className="mb-3 inline-flex items-center justify-center gap-3 text-xs font-semibold tracking-[0.15em] text-[#dceee4]/90 uppercase"
        >
          <span className="inline-block h-px w-8 bg-[#c99a45]" aria-hidden="true" />
          <span>Government Polytechnic · IHRD Kerala · Est. 1988</span>
          <span className="inline-block h-px w-8 bg-[#c99a45]" aria-hidden="true" />
        </motion.div>

        <h1 className="hero-display-title mx-auto font-serif text-white">
          {HEADLINE_WORDS.map((word, idx) => (
            <span key={word} className="mr-2.5 inline-block overflow-hidden align-bottom pb-1 sm:mr-3">
              <motion.span
                initial={prefersReduced ? false : { y: '100%', opacity: 0 }}
                animate={{ y: 0, opacity: 1 }}
                transition={{
                  duration: prefersReduced ? 0 : 0.48,
                  delay: prefersReduced ? 0 : 0.04 + idx * 0.055,
                  ease: [0.22, 1, 0.36, 1],
                }}
                className={`inline-block ${word === 'Polytechnic' ? 'italic text-[#dceee4]' : ''}`}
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
          className="text-pretty-copy mx-auto mt-3.5 max-w-[56ch] text-sm leading-relaxed text-emerald-50/88 sm:text-base"
        >
          Managed by IHRD (Government of Kerala), approved by AICTE and affiliated to the Board of
          Technical Education, Kerala.
        </motion.p>

        <motion.div
          initial={prefersReduced ? false : { opacity: 0, y: 10 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.42, delay: prefersReduced ? 0 : 0.4 }}
          className="mt-4 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs font-medium text-[#c8e6d7]/95"
        >
          <span className="inline-flex items-center gap-1.5">
            <MapPin className="h-3.5 w-3.5 text-[#c99a45]" aria-hidden="true" />
            Cherusseri Road, Nut Street PO, Vadakara – 673104
          </span>
          {HERO_PILLARS.map(({ label, Icon }) => (
            <span key={label} className="hidden items-center gap-1.5 sm:inline-flex">
              <Icon className="h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
              {label}
            </span>
          ))}
        </motion.div>
      </div>

      {/* Desktop: Sticky Project Teaser Image Scroll Animation (>= lg) */}
      <div
        ref={scrollZoneRef}
        className="hidden lg:block relative mx-auto max-w-7xl px-6 lg:px-8 min-h-[145vh]"
      >
        <div className="sticky top-20 flex min-h-[72vh] flex-col justify-center py-6">
          <div className="grid grid-cols-12 items-center gap-4">
            {/* Far Left Flanking Photo */}
            <motion.div
              style={{
                x: leftOuterX,
                y: outerY,
                scale: outerScale,
                opacity: outerOpacity,
              }}
              className="col-span-3 will-change-transform"
            >
              <TeaserPhotoCard photo={TEASER_PHOTOS[0]} aspect="aspect-[4/5]" />
            </motion.div>

            {/* Center-Left Teaser Photo */}
            <motion.div
              style={{
                x: centerLeftX,
                y: centerY,
                scale: centerScale,
              }}
              className="col-span-3 will-change-transform"
            >
              <TeaserPhotoCard photo={TEASER_PHOTOS[1]} aspect="aspect-[4/5]" priority />
            </motion.div>

            {/* Center-Right Teaser Photo */}
            <motion.div
              style={{
                x: centerRightX,
                y: centerY,
                scale: centerScale,
              }}
              className="col-span-3 will-change-transform"
            >
              <TeaserPhotoCard photo={TEASER_PHOTOS[2]} aspect="aspect-[4/5]" priority />
            </motion.div>

            {/* Far Right Flanking Photo */}
            <motion.div
              style={{
                x: rightOuterX,
                y: outerY,
                scale: outerScale,
                opacity: outerOpacity,
              }}
              className="col-span-3 will-change-transform"
            >
              <TeaserPhotoCard photo={TEASER_PHOTOS[3]} aspect="aspect-[4/5]" />
            </motion.div>
          </div>

          <motion.div
            style={{ opacity: stageCaptionOpacity }}
            className="mt-7 flex items-center justify-between border-t border-white/12 pt-4 text-xs text-emerald-100/80"
          >
            <span>Model Polytechnic College, Vadakara · Campus &amp; Laboratories Showcase</span>
            <button
              type="button"
              onClick={scrollToCampusIntro}
              className="inline-flex items-center gap-1.5 rounded-full border border-white/18 bg-white/8 px-3.5 py-1.5 font-medium text-white transition hover:bg-white/16"
            >
              <span>Explore Academics</span>
              <ChevronDown className="hero-scroll-bob h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
            </button>
          </motion.div>
        </div>
      </div>

      {/* Tablet & Mobile (< lg): Clean Responsive Grid Without Scroll Lock */}
      <div className="mx-auto max-w-4xl px-4 pb-10 sm:px-6 lg:hidden">
        <div className="grid grid-cols-2 gap-3 sm:gap-4">
          {TEASER_PHOTOS.map((photo, idx) => (
            <motion.div
              key={photo.src}
              initial={prefersReduced ? false : { opacity: 0, y: 14 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true, amount: 0.15 }}
              transition={{ duration: prefersReduced ? 0 : 0.4, delay: prefersReduced ? 0 : idx * 0.06 }}
            >
              <TeaserPhotoCard photo={photo} aspect="aspect-[4/3]" priority={idx < 2} />
            </motion.div>
          ))}
        </div>

        <div className="mt-6 flex justify-center">
          <button
            type="button"
            onClick={scrollToCampusIntro}
            className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/8 px-4 py-1.5 text-xs font-medium text-emerald-100/90 transition hover:bg-white/15 hover:text-white"
          >
            <span>Explore Campus &amp; Academics</span>
            <ChevronDown className="hero-scroll-bob h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
          </button>
        </div>
      </div>
    </section>
  );
}

function TeaserPhotoCard({ photo, aspect = 'aspect-[4/5]', priority = false }) {
  return (
    <figure className="group relative overflow-hidden rounded-2xl border border-white/16 bg-[#0b2f23] p-1.5 shadow-[0_22px_50px_-14px_rgba(0,0,0,0.58)]">
      <div className={`relative ${aspect} overflow-hidden rounded-xl bg-[#061e16]`}>
        <img
          src={appUrl(photo.src)}
          alt={photo.label}
          fetchPriority={priority ? 'high' : 'auto'}
          loading={priority ? 'eager' : 'lazy'}
          className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
        />
        <div
          className="pointer-events-none absolute inset-x-0 bottom-0 h-20 bg-gradient-to-t from-[#061e16]/90 via-[#061e16]/40 to-transparent"
          aria-hidden="true"
        />
        <figcaption className="absolute inset-x-0 bottom-0 p-3">
          <p className="truncate text-xs font-bold text-white sm:text-sm">{photo.label}</p>
          <p className="truncate text-[11px] font-medium text-emerald-200/85">{photo.sub}</p>
        </figcaption>
      </div>
    </figure>
  );
}
