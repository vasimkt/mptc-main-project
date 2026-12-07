import { Suspense, lazy, useEffect, useState } from 'react';
import { BrowserRouter, Route, Routes, useLocation } from 'react-router-dom';
import { AnimatePresence, MotionConfig } from 'framer-motion';
import Preloader from './components/Preloader';
import Navbar from './components/Navbar';
import Footer from './components/Footer';
import HomePage from './pages/HomePage';
import { detectRouterBasename, fetchApi } from './lib/api';

const DepartmentsPage = lazy(() => import('./pages/DepartmentsPage'));
const DepartmentDetailPage = lazy(() => import('./pages/DepartmentDetailPage'));
const ResourcesPage = lazy(() => import('./pages/ResourcesPage'));
const AdministrationPage = lazy(() => import('./pages/AdministrationPage'));
const AboutPage = lazy(() => import('./pages/AboutPage'));
const ContactPage = lazy(() => import('./pages/ContactPage'));
const PortalsPage = lazy(() => import('./pages/PortalsPage'));

function RouteSkeleton() {
  return (
    <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8" aria-busy="true" aria-label="Loading page content">
      <div className="h-8 w-56 animate-pulse rounded-xl bg-emerald-950/10" />
      <div className="mt-4 h-4 w-96 max-w-full animate-pulse rounded-lg bg-emerald-950/10" />
      <div className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        {[1, 2, 3].map((k) => (
          <div key={k} className="h-52 animate-pulse rounded-2xl border border-emerald-950/10 bg-white p-5" />
        ))}
      </div>
    </div>
  );
}

function ScrollToTop() {
  const { pathname } = useLocation();
  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'instant' });
  }, [pathname]);
  return null;
}

function AppShell() {
  const location = useLocation();
  const [overview, setOverview] = useState(null);

  useEffect(() => {
    let active = true;
    fetchApi('overview')
      .then((res) => {
        if (active && res?.ok) {
          setOverview(res);
        }
      })
      .catch(() => {});
    return () => {
      active = false;
    };
  }, []);

  return (
    <div className="flex min-h-dvh flex-col">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[150] focus:rounded-lg focus:bg-[#0f3d2e] focus:px-4 focus:py-2 focus:text-sm focus:font-bold focus:text-white"
      >
        Skip to main content
      </a>
      <Preloader />
      <Navbar session={overview?.session} />
      <main id="main-content" className="flex-1">
        <AnimatePresence mode="wait">
          <Suspense fallback={<RouteSkeleton />}>
            <Routes location={location} key={location.pathname}>
              <Route path="/" element={<HomePage overview={overview} />} />
              <Route path="/index.html" element={<HomePage overview={overview} />} />
              <Route path="/departments-info" element={<DepartmentsPage overview={overview} />} />
              <Route path="/department/:code" element={<DepartmentDetailPage />} />
              <Route path="/question-banks" element={<ResourcesPage />} />
              <Route path="/resources" element={<ResourcesPage />} />
              <Route path="/administration-info" element={<AdministrationPage />} />
              <Route path="/administration-info/:section" element={<AdministrationPage />} />
              <Route path="/about-us" element={<AboutPage />} />
              <Route path="/contact-us" element={<ContactPage />} />
              <Route path="/portals" element={<PortalsPage session={overview?.session} />} />
              <Route path="*" element={<HomePage overview={overview} />} />
            </Routes>
          </Suspense>
        </AnimatePresence>
      </main>
      <Footer />
    </div>
  );
}

export default function App() {
  const basename = detectRouterBasename();
  return (
    <MotionConfig reducedMotion="user">
      <BrowserRouter basename={basename}>
        <ScrollToTop />
        <AppShell />
      </BrowserRouter>
    </MotionConfig>
  );
}
