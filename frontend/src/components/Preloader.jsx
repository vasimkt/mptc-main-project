import { useEffect, useState } from 'react';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { appUrl } from '../lib/api';

export default function Preloader() {
  const prefersReduced = useReducedMotion();
  const [visible, setVisible] = useState(() => {
    if (typeof window === 'undefined') return false;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
    try {
      return !window.sessionStorage.getItem('mptc_intro_seen');
    } catch {
      return true; // storage blocked (privacy mode / sandboxed iframe)
    }
  });

  useEffect(() => {
    if (!visible) return undefined;
    try {
      window.sessionStorage.setItem('mptc_intro_seen', '1');
    } catch {
      // Ignore blocked storage - the preloader just shows once per page load.
    }
    const timer = window.setTimeout(() => setVisible(false), prefersReduced ? 100 : 550);
    return () => window.clearTimeout(timer);
  }, [visible, prefersReduced]);

  return (
    <AnimatePresence>
      {visible && (
        <motion.div
          key="mptc-preloader"
          initial={{ opacity: 1 }}
          exit={{ opacity: 0, transition: { duration: 0.45, ease: [0.22, 1, 0.36, 1] } }}
          className="fixed inset-0 z-[120] flex flex-col items-center justify-center bg-[#072219] px-6 text-white"
          role="status"
          aria-label="Loading Model Polytechnic College, Vadakara"
        >
          <motion.div
            initial={{ scale: 0.84, opacity: 0 }}
            animate={{ scale: 1, opacity: 1 }}
            transition={{ duration: 0.45, ease: [0.22, 1, 0.36, 1] }}
            className="relative flex flex-col items-center text-center"
          >
            <div className="relative mb-5 flex h-24 w-24 items-center justify-center rounded-full bg-white/10 p-2 ring-1 ring-emerald-300/30">
              <motion.span
                aria-hidden="true"
                animate={{ rotate: 360 }}
                transition={{ repeat: Infinity, duration: 2.2, ease: 'linear' }}
                className="absolute inset-0 rounded-full border-2 border-transparent border-t-emerald-300 border-r-amber-400/70"
              />
              <img
                src={appUrl('assets/college-logo.png')}
                alt="MPTC Vadakara Emblem"
                className="h-18 w-18 rounded-full bg-white object-contain p-1.5 shadow-lg"
              />
            </div>
            <p className="text-xs font-semibold tracking-[0.22em] text-emerald-300 uppercase">
              IHRD · Government of Kerala
            </p>
            <h2 className="mt-1 font-serif text-3xl tracking-tight text-white sm:text-4xl">
              Model Polytechnic College
            </h2>
            <p className="mt-1 text-sm text-emerald-100/80">Vadakara · Est. 1988</p>
          </motion.div>
        </motion.div>
      )}
    </AnimatePresence>
  );
}
