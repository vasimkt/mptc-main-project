import { useEffect, useRef } from 'react';
import { motion, useReducedMotion } from 'framer-motion';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

export function PageTransition({ children }) {
  const prefersReduced = useReducedMotion();
  return (
    <motion.div
      initial={prefersReduced ? { opacity: 1 } : { opacity: 0, y: 6 }}
      animate={{ opacity: 1, y: 0 }}
      exit={prefersReduced ? { opacity: 1 } : { opacity: 0, y: -4 }}
      transition={{ duration: prefersReduced ? 0 : 0.24, ease: [0.22, 1, 0.36, 1] }}
    >
      {children}
    </motion.div>
  );
}

export function RevealSection({ children, className = '', delay = 0, ...props }) {
  const prefersReduced = useReducedMotion();
  return (
    <motion.section
      {...props}
      initial={prefersReduced ? false : { opacity: 0, y: 14 }}
      whileInView={{ opacity: 1, y: 0 }}
      viewport={{ once: true, amount: 0.08 }}
      transition={{
        duration: prefersReduced ? 0 : 0.42,
        delay: prefersReduced ? 0 : delay,
        ease: [0.22, 1, 0.36, 1],
      }}
      className={className}
    >
      {children}
    </motion.section>
  );
}

export function GsapStaggerGrid({ children, className = '', itemSelector = '.gsap-card' }) {
  const gridRef = useRef(null);
  const prefersReduced = useReducedMotion();

  useEffect(() => {
    const el = gridRef.current;
    if (!el || prefersReduced) return undefined;

    const ctx = gsap.context(() => {
      const items = el.querySelectorAll(itemSelector);
      if (!items.length) return;
      gsap.fromTo(
        items,
        { opacity: 0, y: 14 },
        {
          opacity: 1,
          y: 0,
          duration: 0.44,
          stagger: 0.055,
          ease: 'power2.out',
          clearProps: 'transform',
          scrollTrigger: {
            trigger: el,
            start: 'top 86%',
            once: true,
          },
        }
      );
    }, gridRef);

    return () => ctx.revert();
  }, [prefersReduced, itemSelector]);

  return (
    <div ref={gridRef} className={className}>
      {children}
    </div>
  );
}

export function AnimatedStat({ value, suffix = '' }) {
  const ref = useRef(null);
  const prefersReduced = useReducedMotion();

  useEffect(() => {
    const el = ref.current;
    if (!el) return undefined;
    const numeric = Number(value);
    if (Number.isNaN(numeric) || prefersReduced) {
      el.textContent = `${value}${suffix}`;
      return undefined;
    }

    const obj = { current: 0 };
    const ctx = gsap.context(() => {
      gsap.to(obj, {
        current: numeric,
        duration: 1.1,
        ease: 'power2.out',
        scrollTrigger: {
          trigger: el,
          start: 'top 90%',
          once: true,
        },
        onUpdate: () => {
          el.textContent = `${Math.round(obj.current)}${suffix}`;
        },
      });
    }, ref);

    return () => ctx.revert();
  }, [value, suffix, prefersReduced]);

  return (
    <span ref={ref}>
      {value}
      {suffix}
    </span>
  );
}

/**
 * Subtle compositor-only GSAP ScrollTrigger parallax wrapper for campus imagery.
 * Skipped automatically on small mobile screens or prefers-reduced-motion.
 */
export function ParallaxCampusFrame({ children, className = '' }) {
  const wrapRef = useRef(null);
  const innerRef = useRef(null);
  const prefersReduced = useReducedMotion();

  useEffect(() => {
    const wrap = wrapRef.current;
    const inner = innerRef.current;
    if (!wrap || !inner || prefersReduced) return undefined;
    if (typeof window !== 'undefined' && window.innerWidth < 768) return undefined;

    const ctx = gsap.context(() => {
      gsap.fromTo(
        inner,
        { yPercent: -4 },
        {
          yPercent: 4,
          ease: 'none',
          scrollTrigger: {
            trigger: wrap,
            start: 'top bottom',
            end: 'bottom top',
            scrub: true,
          },
        }
      );
    }, wrapRef);

    return () => ctx.revert();
  }, [prefersReduced]);

  return (
    <div ref={wrapRef} className={`overflow-hidden ${className}`}>
      <div ref={innerRef} className="h-full w-full will-change-transform">
        {children}
      </div>
    </div>
  );
}
