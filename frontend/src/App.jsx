import { useEffect, useState } from 'react';
import { BrowserRouter, Route, Routes, useLocation } from 'react-router-dom';
import { AnimatePresence, MotionConfig } from 'framer-motion';
import Preloader from './components/Preloader';
import Navbar from './components/Navbar';
import Footer from './components/Footer';
import HomePage from './pages/HomePage';
import DepartmentsPage from './pages/DepartmentsPage';
import DepartmentDetailPage from './pages/DepartmentDetailPage';
import ResourcesPage from './pages/ResourcesPage';
import AdministrationPage from './pages/AdministrationPage';
import AboutPage from './pages/AboutPage';
import ContactPage from './pages/ContactPage';
import PortalsPage from './pages/PortalsPage';
import { detectRouterBasename, fetchApi } from './lib/api';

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
