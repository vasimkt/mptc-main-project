import { useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import {
  BookOpen,
  ChevronDown,
  GraduationCap,
  LogIn,
  Mail,
  Menu,
  Phone,
  ShieldCheck,
  Users,
  X,
} from 'lucide-react';
import { appUrl } from '../lib/api';

const ADMIN_ITEMS = [
  { label: 'Administration Overview', to: '/administration-info' },
  { label: 'Principal’s Desk', to: '/administration-info/principal' },
  { label: 'Organization Chart', to: '/administration-info/organization-chart' },
  { label: 'Parents & Teachers Assoc.', to: '/administration-info/pta' },
  { label: 'Staff Club', to: '/administration-info/staff-club' },
  { label: 'About IHRD', to: '/administration-info/about-ihrd' },
];

const DEPT_ITEMS = [
  { label: 'All Departments', to: '/departments-info' },
  { label: 'Computer Engineering (CT)', to: '/department/ce' },
  { label: 'Biomedical Engineering (BM)', to: '/department/bme' },
  { label: 'Computer Hardware (CG)', to: '/department/che' },
  { label: 'Electronics Engineering (EL)', to: '/department/ele' },
  { label: 'Electrical & Electronics (EE)', to: '/department/eee' },
  { label: 'Workshop & Central Labs', to: '/department/workshop' },
];

const PORTAL_ITEMS = [
  { label: 'Student Portal', href: 'login/student-login.php', desc: 'Attendance, Marks, Reports & Notes' },
  { label: 'Faculty & HOD Portal', href: 'login/teacher-login.php', desc: 'HOD, Sub HOD, Class Tutor & Teacher' },
  { label: 'Parent Portal', href: 'login/parent-login.php', desc: 'Ward Attendance & Progress' },
  { label: 'College Admin Panel', href: 'admin/login.php', desc: 'Users, Security & Audit Control' },
];

export default function Navbar({ session }) {
  const { pathname } = useLocation();
  const prefersReduced = useReducedMotion();
  const isHome = pathname === '/' || pathname === '/index.html';

  const [scrolled, setScrolled] = useState(false);
  const [openDropdown, setOpenDropdown] = useState(null);
  const [drawerOpen, setDrawerOpen] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 36);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  useEffect(() => {
    setOpenDropdown(null);
    setDrawerOpen(false);
  }, [pathname]);

  useEffect(() => {
    const onKey = (e) => {
      if (e.key === 'Escape') {
        setOpenDropdown(null);
        setDrawerOpen(false);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  const solidHeader = !isHome || scrolled;

  return (
    <>
      {/* Top Bar */}
      <div data-surface="dark" className="bg-[#062017] text-emerald-100/90 text-xs border-b border-white/10">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-2 sm:px-6 lg:px-8">
          <span className="font-medium tracking-wide text-emerald-100/85">
            Institute of Human Resources Development (Govt. of Kerala)
          </span>
          <div className="flex flex-wrap items-center gap-4">
            <a
              href="tel:04962524920"
              className="inline-flex items-center gap-1.5 transition hover:text-white"
            >
              <Phone className="h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
              0496-2524920
            </a>
            <a
              href="mailto:mptvadakara.ihrd@gmail.com"
              className="inline-flex items-center gap-1.5 transition hover:text-white"
            >
              <Mail className="h-3.5 w-3.5 text-[#9ae6c3]" aria-hidden="true" />
              mptvadakara.ihrd@gmail.com
            </a>
          </div>
        </div>
      </div>

      {/* Main Sticky Navigation */}
      <header
        data-surface={solidHeader ? 'light' : 'dark'}
        className={`sticky top-0 z-50 transition-all duration-300 ${
          solidHeader
            ? 'border-b border-[#0f3d2e]/10 bg-white/96 shadow-[0_4px_20px_-8px_rgba(15,61,46,0.12)] backdrop-blur-md'
            : 'border-b border-white/12 bg-[#08271d]/90 text-white backdrop-blur-md'
        }`}
      >
        <nav
          aria-label="Primary navigation"
          className="mx-auto flex min-h-[4.25rem] max-w-7xl items-center justify-between gap-4 px-4 py-2 sm:px-6 lg:px-8"
        >
          <Link to="/" className="group flex items-center gap-3">
            <img
              src={appUrl('assets/college-logo.png')}
              alt="Model Polytechnic College Vadakara Logo"
              className="h-11 w-11 rounded-full border border-emerald-200 bg-white object-contain p-1 shadow-xs transition-transform duration-300 group-hover:scale-105"
            />
            <div className="leading-tight">
              <span
                className={`block text-[15px] font-bold tracking-tight ${
                  solidHeader ? 'text-[#0f3d2e]' : 'text-white'
                }`}
              >
                Model Polytechnic College
              </span>
              <span
                className={`block text-xs font-medium ${
                  solidHeader ? 'text-emerald-700' : 'text-emerald-200'
                }`}
              >
                Vadakara · Est. 1988
              </span>
            </div>
          </Link>

          {/* Desktop Navigation */}
          <ul className="hidden items-center gap-1 lg:flex">
            <li>
              <NavLinkItem to="/" label="Home" active={isHome} solidHeader={solidHeader} />
            </li>

            <DropdownNavItem
              id="admin"
              label="Administration"
              openDropdown={openDropdown}
              setOpenDropdown={setOpenDropdown}
              solidHeader={solidHeader}
              active={pathname.startsWith('/administration-info')}
              items={ADMIN_ITEMS.map((item) => ({ type: 'route', ...item }))}
            />

            <DropdownNavItem
              id="depts"
              label="Departments"
              openDropdown={openDropdown}
              setOpenDropdown={setOpenDropdown}
              solidHeader={solidHeader}
              active={pathname.startsWith('/department')}
              items={DEPT_ITEMS.map((item) => ({ type: 'route', ...item }))}
            />

            <li>
              <NavLinkItem
                to="/about-us"
                label="About"
                active={pathname === '/about-us'}
                solidHeader={solidHeader}
              />
            </li>

            <li>
              <NavLinkItem
                to="/contact-us"
                label="Contact"
                active={pathname === '/contact-us'}
                solidHeader={solidHeader}
              />
            </li>

            <li>
              <Link
                to="/question-banks"
                className={`ml-1 inline-flex min-h-[38px] items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-semibold transition active:scale-[0.98] ${
                  solidHeader
                    ? 'border border-[#0f3d2e]/12 bg-[#edf5f0] text-[#0f3d2e] hover:bg-[#dfece5]'
                    : 'border border-white/22 bg-[#124534]/80 text-white hover:border-white/40 hover:bg-[#1a5c45]'
                }`}
              >
                <BookOpen className="h-4 w-4" aria-hidden="true" />
                Q-Banks &amp; Notes
              </Link>
            </li>

            <DropdownNavItem
              id="portals"
              label={session?.authenticated ? 'My Dashboard' : 'Portals'}
              openDropdown={openDropdown}
              setOpenDropdown={setOpenDropdown}
              solidHeader={solidHeader}
              highlight
              active={pathname === '/portals'}
              items={[
                ...(session?.authenticated
                  ? [
                      {
                        type: 'external',
                        label: `Open ${session.role} Dashboard`,
                        href: session.dashboard_url,
                        desc: `Signed in as ${session.name}`,
                      },
                    ]
                  : []),
                ...PORTAL_ITEMS.map((p) => ({ type: 'external', ...p })),
              ]}
            />
          </ul>

          {/* Mobile Drawer Trigger */}
          <button
            type="button"
            onClick={() => setDrawerOpen(true)}
            aria-label="Open navigation menu"
            aria-expanded={drawerOpen}
            aria-controls="mobile-nav-drawer"
            className={`inline-flex min-h-[44px] items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-semibold transition active:scale-[0.97] lg:hidden ${
              solidHeader
                ? 'border-emerald-900/15 bg-[#f5f7f6] text-[#0f3d2e] hover:bg-[#e7f2ec]'
                : 'border-white/25 bg-white/10 text-white hover:bg-white/20'
            }`}
          >
            <Menu className="h-5 w-5" aria-hidden="true" />
            <span>Menu</span>
          </button>
        </nav>
      </header>

      {/* Mobile Navigation Drawer */}
      <AnimatePresence>
        {drawerOpen && (
          <div className="fixed inset-0 z-[100] lg:hidden" id="mobile-nav-drawer">
            <motion.div
              initial={{ opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={{ opacity: 0 }}
              transition={{ duration: prefersReduced ? 0 : 0.22 }}
              onClick={() => setDrawerOpen(false)}
              className="fixed inset-0 bg-[#072219]/60 backdrop-blur-xs"
              aria-hidden="true"
            />
            <motion.aside
              role="dialog"
              aria-modal="true"
              aria-label="Mobile navigation"
              initial={prefersReduced ? { x: 0 } : { x: '100%' }}
              animate={{ x: 0 }}
              exit={prefersReduced ? { x: 0 } : { x: '100%' }}
              transition={{ duration: prefersReduced ? 0 : 0.28, ease: [0.22, 1, 0.36, 1] }}
              className="fixed inset-y-0 right-0 flex w-[min(86vw,360px)] flex-col bg-white shadow-2xl"
            >
              <div className="flex items-center justify-between border-b border-emerald-950/10 bg-[#0f3d2e] px-5 py-4 text-white">
                <div className="flex items-center gap-2.5">
                  <img
                    src={appUrl('assets/college-logo.png')}
                    alt="MPTC Logo"
                    className="h-9 w-9 rounded-full bg-white object-contain p-0.5"
                  />
                  <div>
                    <div className="text-sm font-bold">MPTC Vadakara</div>
                    <div className="text-[11px] text-emerald-200">IHRD · Govt. of Kerala</div>
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() => setDrawerOpen(false)}
                  aria-label="Close navigation menu"
                  className="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-white/10 text-white hover:bg-white/20"
                >
                  <X className="h-5 w-5" aria-hidden="true" />
                </button>
              </div>

              <div className="flex-1 space-y-5 overflow-y-auto p-5">
                <div className="space-y-1">
                  <DrawerLink to="/" label="Home" />
                  <DrawerLink to="/question-banks" label="Question Banks & Notes" />
                  <DrawerLink to="/departments-info" label="Departments & Labs" />
                  <DrawerLink to="/administration-info" label="Administration" />
                  <DrawerLink to="/about-us" label="About College" />
                  <DrawerLink to="/contact-us" label="Contact Us" />
                  <DrawerLink to="/portals" label="All Role Portals" />
                </div>

                <div className="border-t border-emerald-950/10 pt-4">
                  <p className="mb-2.5 text-xs font-bold tracking-wider text-emerald-800 uppercase">
                    Authenticated Portals
                  </p>
                  <div className="grid gap-2">
                    {PORTAL_ITEMS.map((item) => (
                      <a
                        key={item.href}
                        href={appUrl(item.href)}
                        className="flex items-center justify-between rounded-xl border border-emerald-950/10 bg-[#f5f7f6] px-3.5 py-2.5 text-sm font-semibold text-[#0f3d2e] hover:bg-[#e7f2ec]"
                      >
                        <span>{item.label}</span>
                        <LogIn className="h-4 w-4 text-emerald-700" aria-hidden="true" />
                      </a>
                    ))}
                  </div>
                </div>
              </div>
            </motion.aside>
          </div>
        )}
      </AnimatePresence>
    </>
  );
}

function NavLinkItem({ to, label, active, solidHeader }) {
  return (
    <Link
      to={to}
      aria-current={active ? 'page' : undefined}
      className={`relative rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
        solidHeader
          ? active
            ? 'text-[#0f3d2e] font-semibold'
            : 'text-slate-700 hover:bg-[#e7f2ec] hover:text-[#0f3d2e]'
          : active
          ? 'text-white font-semibold'
          : 'text-emerald-100 hover:bg-white/10 hover:text-white'
      }`}
    >
      {label}
      {active && (
        <motion.span
          layoutId="nav-active-underline"
          className={`absolute inset-x-3 bottom-1 h-0.5 rounded-full ${
            solidHeader ? 'bg-[#1a5c45]' : 'bg-emerald-300'
          }`}
        />
      )}
    </Link>
  );
}

function DropdownNavItem({
  id,
  label,
  items,
  openDropdown,
  setOpenDropdown,
  solidHeader,
  active,
  highlight = false,
}) {
  const isOpen = openDropdown === id;
  const prefersReduced = useReducedMotion();

  return (
    <li
      className="relative"
      onMouseEnter={() => setOpenDropdown(id)}
      onMouseLeave={() => setOpenDropdown(null)}
    >
      <button
        type="button"
        aria-expanded={isOpen}
        onClick={() => setOpenDropdown(isOpen ? null : id)}
        className={`inline-flex min-h-[38px] items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-semibold transition active:scale-[0.98] ${
          highlight
            ? solidHeader
              ? 'bg-[#1a5c45] text-white shadow-xs hover:bg-[#0f3d2e]'
              : 'bg-white text-[#0f3d2e] shadow-xs hover:bg-[#edf5f0]'
            : solidHeader
            ? active
              ? 'bg-[#edf5f0] text-[#0f3d2e]'
              : 'text-slate-700 hover:bg-[#edf5f0] hover:text-[#0f3d2e]'
            : active
            ? 'bg-white/18 text-white'
            : 'text-emerald-100 hover:bg-white/10 hover:text-white'
        }`}
      >
        {highlight && <ShieldCheck className="h-4 w-4" aria-hidden="true" />}
        {label}
        <ChevronDown
          className={`h-3.5 w-3.5 transition-transform duration-200 ${isOpen ? 'rotate-180' : ''}`}
          aria-hidden="true"
        />
      </button>

      <AnimatePresence>
        {isOpen && (
          <motion.div
            style={{ transformOrigin: 'top right' }}
            initial={prefersReduced ? { opacity: 1 } : { opacity: 0, y: 6, scale: 0.96 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={prefersReduced ? { opacity: 0 } : { opacity: 0, y: 4, scale: 0.96 }}
            transition={{ duration: prefersReduced ? 0 : 0.18, ease: [0.22, 1, 0.36, 1] }}
            className="absolute right-0 top-full mt-2 w-72 rounded-2xl border border-[#0f3d2e]/12 bg-white p-2 text-slate-800 shadow-[0_18px_40px_-12px_rgba(10,36,26,0.18)]"
          >
            {items.map((item) =>
              item.type === 'route' ? (
                <Link
                  key={item.to}
                  to={item.to}
                  onClick={() => setOpenDropdown(null)}
                  className="block rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-[#e7f2ec] hover:text-[#0f3d2e]"
                >
                  {item.label}
                </Link>
              ) : (
                <a
                  key={item.href}
                  href={appUrl(item.href)}
                  className="flex items-start gap-2.5 rounded-xl px-3.5 py-2.5 transition hover:bg-[#e7f2ec]"
                >
                  <span className="mt-0.5 rounded-lg bg-[#e7f2ec] p-1.5 text-[#1a5c45]">
                    {item.href.includes('student') ? (
                      <GraduationCap className="h-4 w-4" />
                    ) : (
                      <Users className="h-4 w-4" />
                    )}
                  </span>
                  <span>
                    <span className="block text-sm font-semibold text-[#0f3d2e]">{item.label}</span>
                    {item.desc && <span className="block text-xs text-slate-500">{item.desc}</span>}
                  </span>
                </a>
              )
            )}
          </motion.div>
        )}
      </AnimatePresence>
    </li>
  );
}

function DrawerLink({ to, label }) {
  return (
    <Link
      to={to}
      className="block rounded-xl px-3.5 py-2.5 text-sm font-semibold text-slate-800 transition hover:bg-[#e7f2ec] hover:text-[#0f3d2e]"
    >
      {label}
    </Link>
  );
}
