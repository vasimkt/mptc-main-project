import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { motion, useReducedMotion } from 'framer-motion';
import {
  ArrowRight,
  Award,
  Bell,
  BookOpen,
  Briefcase,
  Building2,
  Calendar,
  ChevronRight,
  Cloud,
  Cpu,
  ExternalLink,
  FileText,
  FolderOpen,
  GraduationCap,
  Layers,
  Mail,
  MapPin,
  Phone,
  Quote,
  ShieldCheck,
  Smartphone,
  Users,
  Wrench,
  X,
} from 'lucide-react';
import HeroSection from '../components/HeroSection';
import {
  AnimatedStat,
  GsapStaggerGrid,
  PageTransition,
  ParallaxCampusFrame,
  RevealSection,
} from '../components/MotionPrimitives';
import {
  ANNOUNCEMENTS,
  CAMPUS_EVENTS,
  CAMPUS_FACILITIES,
  COLLEGE_INFO,
  FALLBACK_DEPARTMENTS,
  GALLERY_IMAGES,
} from '../data/collegeData';
import { appUrl } from '../lib/api';

const FACILITY_ICONS = {
  Cpu,
  Wrench,
  BookOpen,
  ShieldCheck,
  Briefcase,
  Users,
};

export default function HomePage({ overview }) {
  const prefersReduced = useReducedMotion();
  const [annFilter, setAnnFilter] = useState('All');
  const [selectedAnn, setSelectedAnn] = useState(null);
  const [galleryCat, setGalleryCat] = useState('All');
  const [lightboxImg, setLightboxImg] = useState(null);

  const annDialogRef = useRef(null);
  const galleryDialogRef = useRef(null);

  const departments = overview?.departments?.length ? overview.departments : FALLBACK_DEPARTMENTS;
  const stats = overview?.stats || {
    departments: 6,
    students: 60,
    faculty: 55,
    subjects: 220,
    labs: 6,
    materials: 0,
  };
  const driveLinks = overview?.drive_links || {
    google_drive: 'https://drive.google.com/drive/folders/',
    onedrive: 'https://onedrive.live.com/',
  };
  const materials = overview?.materials || [];

  const filteredAnnouncements =
    annFilter === 'All'
      ? ANNOUNCEMENTS
      : ANNOUNCEMENTS.filter((a) => a.category === annFilter);

  const filteredGallery =
    galleryCat === 'All'
      ? GALLERY_IMAGES
      : GALLERY_IMAGES.filter((g) => g.category === galleryCat);

  useEffect(() => {
    const dlg = annDialogRef.current;
    if (!dlg) return;
    if (selectedAnn && !dlg.open) dlg.showModal();
    if (!selectedAnn && dlg.open) dlg.close();
  }, [selectedAnn]);

  useEffect(() => {
    const dlg = galleryDialogRef.current;
    if (!dlg) return;
    if (lightboxImg && !dlg.open) dlg.showModal();
    if (!lightboxImg && dlg.open) dlg.close();
  }, [lightboxImg]);

  return (
    <PageTransition>
      {/* 2. Hero Section */}
      <HeroSection />

      {/* 3. College Introduction & Live Institutional Metrics */}
      <RevealSection id="campus-intro" className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div className="grid items-center gap-10 lg:grid-cols-12">
          <div className="lg:col-span-6">
            <span className="inline-flex items-center gap-2 rounded-full bg-[#e7f2ec] px-3.5 py-1 text-xs font-bold tracking-wider text-[#0f3d2e] uppercase">
              <Building2 className="h-3.5 w-3.5" aria-hidden="true" />
              Established 1988 · Govt. of Kerala (IHRD)
            </span>
            <h2 className="text-balance-heading mt-3 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
              Three Decades of Practical Engineering Excellence in North Kerala
            </h2>
            <p className="text-pretty-copy mt-4 text-base leading-relaxed text-slate-600">
              Model Polytechnic College, Vadakara operates under the{' '}
              <strong className="text-[#0f3d2e]">Institute of Human Resources Development (IHRD)</strong>,
              an autonomous institution established by the Government of Kerala. Our three-year full-time
              Engineering Diploma programmes are approved by AICTE and affiliated to the Board of Technical
              Education (BTE), Kerala.
            </p>
            <div className="mt-6 flex flex-wrap gap-3">
              <Link
                to="/about-us"
                className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-2.5 text-sm font-semibold text-white shadow-[0_6px_16px_-6px_rgba(15,61,46,0.35)] transition hover:-translate-y-0.5 hover:bg-[#134735] active:scale-[0.985]"
              >
                About Institution <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </Link>
              <Link
                to="/administration-info/about-ihrd"
                className="inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-[#0f3d2e]/16 bg-white px-5 py-2.5 text-sm font-semibold text-[#0f3d2e] shadow-2xs transition hover:-translate-y-0.5 hover:bg-[#edf5f0] active:scale-[0.985]"
              >
                About IHRD
              </Link>
            </div>
          </div>

          <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:col-span-6">
            <StatTile label="Year Established" value={1988} note="Serving Vadakara" />
            <StatTile label="Diploma Branches" value={stats.departments} note="AICTE Approved" />
            <StatTile label="Subjects & Labs" value={stats.subjects} suffix="+" note="Semesters 1–6" />
            <StatTile label="Specialized Labs" value={stats.labs} note="Hands-on Training" />
            <StatTile label="Active Faculty" value={stats.faculty} note="HOD, Tutors & Staff" />
            <StatTile label="Study Resources" value={stats.materials} suffix="+" note="Drive & OneDrive" />
          </div>
        </div>
      </RevealSection>

      {/* 4. Principal's Message */}
      <RevealSection className="bg-white py-16 border-y border-[#0f3d2e]/10">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="grid items-center gap-10 rounded-3xl border border-[#0f3d2e]/10 bg-[#f7faf8] p-6 shadow-[0_4px_20px_-8px_rgba(15,61,46,0.08)] sm:p-10 lg:grid-cols-12">
            <div className="lg:col-span-4">
              <ParallaxCampusFrame className="rounded-2xl border border-[#0f3d2e]/12 bg-[#edf5f0] shadow-sm">
                <img
                  src={COLLEGE_INFO.principal.photoUrl}
                  alt={`${COLLEGE_INFO.principal.name}, Principal`}
                  loading="lazy"
                  onError={(e) => {
                    e.currentTarget.src = appUrl(COLLEGE_INFO.principal.fallbackPhoto);
                  }}
                  className="aspect-[4/5] w-full object-cover object-top"
                />
              </ParallaxCampusFrame>
              <div className="mt-4 text-center lg:text-left">
                <h3 className="text-lg font-bold text-[#0f3d2e]">
                  {COLLEGE_INFO.principal.name}
                </h3>
                <p className="text-sm font-medium text-[#1a5c45]">
                  {COLLEGE_INFO.principal.designation} · {COLLEGE_INFO.shortName}
                </p>
              </div>
            </div>

            <div className="lg:col-span-8">
              <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-widest text-[#1a5c45] uppercase">
                <Award className="h-4 w-4" aria-hidden="true" />
                From the Principal’s Desk
              </span>
              <h2 className="mt-2 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
                Message from the Principal
              </h2>
              <blockquote className="mt-5 flex gap-3 rounded-2xl border border-[#0f3d2e]/8 border-l-4 border-l-[#1a5c45] bg-white p-5 shadow-2xs">
                <Quote className="h-6 w-6 shrink-0 text-[#1a5c45]/75" aria-hidden="true" />
                <p className="font-serif text-xl italic leading-snug text-[#0f3d2e]">
                  “{COLLEGE_INFO.principal.quote}”
                </p>
              </blockquote>
              <div className="text-pretty-copy mt-5 space-y-3 text-sm leading-relaxed text-slate-600 sm:text-base">
                {COLLEGE_INFO.principal.paragraphs.map((para, i) => (
                  <p key={i}>{para}</p>
                ))}
              </div>
              <div className="mt-6 flex flex-wrap gap-3">
                <Link
                  to="/administration-info/principal"
                  className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#0f3d2e] px-5 py-2.5 text-sm font-semibold text-white shadow-[0_6px_16px_-6px_rgba(15,61,46,0.35)] transition hover:-translate-y-0.5 hover:bg-[#1a5c45] active:scale-[0.985]"
                >
                  Read Full Profile <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </Link>
                <Link
                  to="/administration-info/organization-chart"
                  className="inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-[#0f3d2e]/16 bg-white px-5 py-2.5 text-sm font-semibold text-[#0f3d2e] transition hover:-translate-y-0.5 hover:bg-[#edf5f0] active:scale-[0.985]"
                >
                  Organization Chart
                </Link>
              </div>
            </div>
          </div>
        </div>
      </RevealSection>

      {/* 5. Departments Showcase */}
      <RevealSection id="departments" className="mx-auto max-w-7xl px-4 py-18 sm:px-6 lg:px-8">
        <div className="mb-10 flex flex-wrap items-end justify-between gap-4">
          <div>
            <span className="text-xs font-bold tracking-widest text-[#1a5c45] uppercase">
              Academic Programmes
            </span>
            <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
              Our Engineering Departments
            </h2>
            <p className="mt-2 max-w-2xl text-slate-600">
              Explore five 3-year AICTE-approved Engineering Diploma departments and our central
              workshop laboratories.
            </p>
          </div>
          <Link
            to="/departments-info"
            className="inline-flex items-center gap-1.5 text-sm font-bold text-[#1a5c45] hover:underline"
          >
            View All Departments <ChevronRight className="h-4 w-4" aria-hidden="true" />
          </Link>
        </div>

        <GsapStaggerGrid className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {departments.map((dept) => (
            <Link
              key={dept.code}
              to={`/department/${dept.slug}`}
              className="gsap-card academic-card group flex flex-col overflow-hidden active:scale-[0.99]"
            >
              <div className="relative h-48 overflow-hidden bg-[#0f3d2e]">
                <img
                  src={appUrl(dept.image)}
                  alt={dept.name}
                  loading="lazy"
                  className="h-full w-full object-cover transition-transform duration-400 group-hover:scale-[1.03]"
                />
                <span className="absolute top-3 left-3 rounded-lg bg-[#08271d]/85 px-2.5 py-1 text-xs font-bold tracking-wider text-white backdrop-blur-xs">
                  {dept.code}
                </span>
                <span className="absolute right-3 bottom-3 rounded-full bg-white/95 px-2.5 py-0.5 text-[11px] font-semibold text-[#0f3d2e] shadow-2xs">
                  {dept.subject_count > 0 ? `${dept.subject_count} Subjects` : `${dept.lab_count} Labs`}
                </span>
              </div>
              <div className="flex flex-1 flex-col justify-between p-5">
                <div>
                  <h3 className="text-lg font-bold text-[#0f3d2e] transition-colors group-hover:text-[#1a5c45]">
                    {dept.name}
                  </h3>
                  <p className="text-pretty-copy mt-2 text-sm leading-relaxed text-slate-600 line-clamp-3">
                    {dept.tagline}
                  </p>
                </div>
                <div className="mt-4 flex items-center justify-between border-t border-[#0f3d2e]/8 pt-3.5 text-sm font-semibold text-[#1a5c45]">
                  <span>Explore Department</span>
                  <ArrowRight className="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true" />
                </div>
              </div>
            </Link>
          ))}
        </GsapStaggerGrid>
      </RevealSection>

      {/* 6. Campus Facilities */}
      <RevealSection data-surface="dark" className="bg-[#0f3d2e] py-18 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="mb-10 max-w-2xl">
            <span className="text-xs font-bold tracking-widest text-[#9ae6c3] uppercase">
              Infrastructure &amp; Student Support
            </span>
            <h2 className="mt-1 font-serif text-3xl text-white sm:text-4xl">
              Campus Facilities &amp; Digital Ecosystem
            </h2>
            <p className="mt-2 text-emerald-100/80">
              Practical workshops, department laboratories, library archives, and integrated academic
              portals designed for diploma success.
            </p>
          </div>

          <GsapStaggerGrid className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {CAMPUS_FACILITIES.map((fac) => {
              const IconComp = FACILITY_ICONS[fac.icon] || Cpu;
              return (
                <div
                  key={fac.title}
                  className="gsap-card group rounded-2xl border border-white/14 bg-[#144736]/75 p-6 transition duration-200 hover:-translate-y-0.5 hover:border-white/30 hover:bg-[#18523f]"
                >
                  <div className="mb-4 flex items-center justify-between">
                    <span className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-white/12 text-[#b8e2cc] transition-transform duration-200 group-hover:scale-105">
                      <IconComp className="h-5 w-5" aria-hidden="true" />
                    </span>
                    <span className="rounded-lg border border-white/15 bg-white/8 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-100">
                      {fac.tag}
                    </span>
                  </div>
                  <h3 className="text-lg font-bold text-white">{fac.title}</h3>
                  <p className="text-pretty-copy mt-2 text-sm leading-relaxed text-emerald-100/80">{fac.desc}</p>
                </div>
              );
            })}
          </GsapStaggerGrid>
        </div>
      </RevealSection>

      {/* 7. Latest Announcements & 8. Events and Activities */}
      <RevealSection className="mx-auto max-w-7xl px-4 py-18 sm:px-6 lg:px-8">
        <div className="grid gap-12 lg:grid-cols-12">
          {/* Announcements */}
          <div className="lg:col-span-6">
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
              <div>
                <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-widest text-emerald-700 uppercase">
                  <Bell className="h-3.5 w-3.5" aria-hidden="true" /> Campus Circulars
                </span>
                <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e]">Latest Announcements</h2>
              </div>
              <div className="flex flex-wrap gap-1.5" role="group" aria-label="Filter announcements">
                {['All', 'Academics', 'Resources', 'Examinations'].map((cat) => (
                  <button
                    key={cat}
                    type="button"
                    onClick={() => setAnnFilter(cat)}
                    className={`rounded-full px-3 py-1.5 text-xs font-semibold transition ${
                      annFilter === cat
                        ? 'bg-[#1a5c45] text-white'
                        : 'bg-white text-slate-600 border border-emerald-950/10 hover:bg-[#e7f2ec]'
                    }`}
                  >
                    {cat}
                  </button>
                ))}
              </div>
            </div>

            <div className="space-y-3.5">
              {filteredAnnouncements.map((ann) => (
                <button
                  key={ann.id}
                  type="button"
                  onClick={() => setSelectedAnn(ann)}
                  className="academic-card w-full p-5 text-left active:scale-[0.995]"
                >
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="rounded-full bg-[#edf5f0] px-2.5 py-0.5 text-[11px] font-bold text-[#0f3d2e]">
                      {ann.badge}
                    </span>
                    <span className="text-xs font-medium text-slate-500">{ann.date}</span>
                  </div>
                  <h3 className="mt-2.5 text-base font-bold text-[#0f3d2e]">{ann.title}</h3>
                  <p className="text-pretty-copy mt-1.5 text-sm text-slate-600">{ann.summary}</p>
                </button>
              ))}
            </div>
          </div>

          {/* Events & Activities */}
          <div className="lg:col-span-6">
            <div className="mb-6">
              <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-widest text-[#1a5c45] uppercase">
                <Calendar className="h-3.5 w-3.5" aria-hidden="true" /> Campus Highlights
              </span>
              <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e]">Events &amp; Activities</h2>
            </div>

            <div className="space-y-4">
              {CAMPUS_EVENTS.map((ev) => (
                <div
                  key={ev.title}
                  className="academic-card group grid overflow-hidden sm:grid-cols-12"
                >
                  <div className="sm:col-span-4 overflow-hidden bg-[#0f3d2e]">
                    <img
                      src={appUrl(ev.image)}
                      alt={ev.title}
                      loading="lazy"
                      className="h-44 w-full object-cover transition-transform duration-400 group-hover:scale-[1.03] sm:h-full"
                    />
                  </div>
                  <div className="p-5 sm:col-span-8">
                    <div className="flex items-center justify-between gap-2 text-xs">
                      <span className="rounded-full bg-[#fef6ea] px-2.5 py-0.5 font-bold text-[#8f4c09]">
                        {ev.tag}
                      </span>
                      <span className="font-medium text-slate-500">{ev.date}</span>
                    </div>
                    <h3 className="mt-2 text-base font-bold text-[#0f3d2e]">{ev.title}</h3>
                    <p className="text-pretty-copy mt-1.5 text-sm leading-relaxed text-slate-600">
                      {ev.description}
                    </p>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </RevealSection>

      {/* 9. Question Banks & Study Notes (Google Drive & OneDrive) */}
      <RevealSection id="resources" className="bg-[#edf5f0] py-18 border-y border-[#0f3d2e]/10">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="grid items-center gap-10 rounded-3xl border border-[#0f3d2e]/12 bg-white p-6 shadow-[0_6px_24px_-8px_rgba(15,61,46,0.08)] sm:p-10 lg:grid-cols-12">
            <div className="lg:col-span-6">
              <span className="inline-flex items-center gap-2 rounded-full bg-[#edf5f0] px-3.5 py-1 text-xs font-bold text-[#0f3d2e]">
                <FolderOpen className="h-3.5 w-3.5 text-[#1a5c45]" aria-hidden="true" />
                Academic Resource Sharing
              </span>
              <h2 className="mt-3 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
                Question Banks &amp; Study Notes
              </h2>
              <p className="text-pretty-copy mt-3 text-base leading-relaxed text-slate-600">
                Access department-wise lecture notes, BTE Kerala previous question papers, solved
                papers, and lab manuals uploaded by faculty via Google Drive and OneDrive.
              </p>

              <div className="mt-6 flex flex-wrap gap-3">
                <Link
                  to="/question-banks"
                  className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-2.5 text-sm font-bold text-white shadow-[0_6px_16px_-6px_rgba(15,61,46,0.35)] transition hover:-translate-y-0.5 hover:bg-[#0f3d2e] active:scale-[0.985]"
                >
                  Browse All Resources <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </Link>
                <a
                  href={appUrl('login/teacher-login.php')}
                  className="inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-[#0f3d2e]/16 bg-[#f7faf8] px-5 py-2.5 text-sm font-semibold text-[#0f3d2e] transition hover:-translate-y-0.5 hover:bg-[#edf5f0] active:scale-[0.985]"
                >
                  Faculty Upload Portal
                </a>
              </div>
            </div>

            <div className="grid gap-3.5 lg:col-span-6">
              <a
                href={driveLinks.google_drive}
                target="_blank"
                rel="noopener noreferrer"
                className="group flex items-center justify-between rounded-2xl border border-[#0f3d2e]/10 bg-[#f7faf8] p-4 transition duration-200 hover:-translate-y-0.5 hover:border-[#1a5c45]/40 hover:bg-white hover:shadow-md"
              >
                <div className="flex items-center gap-3.5">
                  <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#e8f2ec] text-[#1a5c45] transition-transform duration-200 group-hover:scale-105">
                    <Cloud className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <div>
                    <strong className="block text-sm font-bold text-[#0f3d2e]">
                      Google Drive Repository
                    </strong>
                    <span className="text-xs text-slate-600">
                      Lecture Notes, BTE Question Papers &amp; Lab Manuals
                    </span>
                  </div>
                </div>
                <ExternalLink className="h-4 w-4 text-[#1a5c45]" aria-hidden="true" />
              </a>

              <a
                href={driveLinks.onedrive}
                target="_blank"
                rel="noopener noreferrer"
                className="group flex items-center justify-between rounded-2xl border border-[#0f3d2e]/10 bg-[#f7faf8] p-4 transition duration-200 hover:-translate-y-0.5 hover:border-[#1a5c45]/40 hover:bg-white hover:shadow-md"
              >
                <div className="flex items-center gap-3.5">
                  <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-700 transition-transform duration-200 group-hover:scale-105">
                    <FileText className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <div>
                    <strong className="block text-sm font-bold text-[#0f3d2e]">
                      OneDrive Study Archive
                    </strong>
                    <span className="text-xs text-slate-600">
                      Department Slides, Circuit Schematics &amp; Reference PDFs
                    </span>
                  </div>
                </div>
                <ExternalLink className="h-4 w-4 text-blue-700" aria-hidden="true" />
              </a>

              <Link
                to="/question-banks"
                className="group flex items-center justify-between rounded-2xl border border-[#0f3d2e]/10 bg-[#f7faf8] p-4 transition duration-200 hover:-translate-y-0.5 hover:border-[#1a5c45]/40 hover:bg-white hover:shadow-md"
              >
                <div className="flex items-center gap-3.5">
                  <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#fef6ea] text-[#8f4c09] transition-transform duration-200 group-hover:scale-105">
                    <Layers className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <div>
                    <strong className="block text-sm font-bold text-[#0f3d2e]">
                      Department-Wise Question Bank Explorer
                    </strong>
                    <span className="text-xs text-slate-600">
                      Filter across BM, CT, CG, EL, EE (Semesters 1–6)
                    </span>
                  </div>
                </div>
                <ArrowRight className="h-4 w-4 text-[#1a5c45] transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true" />
              </Link>
            </div>
          </div>

          {materials.length > 0 && (
            <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {materials.slice(0, 3).map((mat) => (
                <a
                  key={mat.id}
                  href={mat.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="group flex flex-col justify-between rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs transition hover:-translate-y-1 hover:border-[#1a5c45] hover:shadow-md"
                >
                  <div>
                    <div className="flex items-center justify-between gap-2 text-[11px] font-bold">
                      <span className="rounded-full bg-[#e7f2ec] px-2.5 py-0.5 text-[#0f3d2e]">
                        {mat.type}
                      </span>
                      <span className="text-blue-700">{mat.provider}</span>
                    </div>
                    <h3 className="mt-3 text-base font-bold text-[#0f3d2e] group-hover:text-[#1a5c45]">
                      {mat.title}
                    </h3>
                    <p className="mt-1 text-xs font-semibold text-emerald-700">
                      {mat.department} · Semester {mat.semester} · {mat.subject_code}
                    </p>
                  </div>
                  <div className="mt-4 flex items-center justify-between border-t border-emerald-950/8 pt-3 text-xs font-semibold text-[#1a5c45]">
                    <span>By {mat.uploaded_by_name}</span>
                    <span className="inline-flex items-center gap-1">
                      Download <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                    </span>
                  </div>
                </a>
              ))}
            </div>
          )}
        </div>
      </RevealSection>

      {/* 10. Faculty & Student Portal Shortcuts */}
      <RevealSection className="mx-auto max-w-7xl px-4 py-18 sm:px-6 lg:px-8">
        <div className="mb-10 text-center">
          <span className="text-xs font-bold tracking-widest text-emerald-700 uppercase">
            Role-Based Academic Operations
          </span>
          <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
            Faculty, Student &amp; Administration Portals
          </h2>
          <p className="mx-auto mt-2 max-w-2xl text-slate-600">
            Connected PHP portals maintaining Department → Class → Batch → Subject → Teacher → Student
            relationships.
          </p>
        </div>

        <GsapStaggerGrid className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <PortalCard
            tag="HOD & Sub HOD"
            title="Department Governance"
            desc="Create departments, subjects, internal batches (B1–B3), labs, Class Tutors, and view all reports."
            href="login/teacher-login.php"
            cta="Faculty Login"
          />
          <PortalCard
            tag="Teacher & Class Tutor"
            title="Teaching & Assessments"
            desc="Period-wise checkbox attendance, internal/test/schematic marks, lesson plans, and notes."
            href="login/teacher-login.php"
            cta="Teacher Login"
          />
          <PortalCard
            tag="Student"
            title="Student Academic View"
            desc="View period attendance, internal/assignment/test/schematic marks, reports, and notes."
            href="login/student-login.php"
            cta="Student Login"
          />
          <PortalCard
            tag="Admin & Parent"
            title="Admin & Parent Access"
            desc="Institutional administration, security audit logs, and parent ward attendance monitoring."
            href="admin/login.php"
            secondaryHref="login/parent-login.php"
            cta="Admin Login"
            secondaryCta="Parent Login"
          />
        </GsapStaggerGrid>
      </RevealSection>

      {/* 11. College Image Gallery */}
      <RevealSection className="bg-white py-18 border-y border-emerald-950/10">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div>
              <span className="text-xs font-bold tracking-widest text-emerald-700 uppercase">
                Campus Life &amp; Infrastructure
              </span>
              <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
                College Image Gallery
              </h2>
            </div>
            <div className="flex flex-wrap gap-2" role="group" aria-label="Filter campus gallery">
              {['All', 'Campus', 'Buildings', 'Labs'].map((cat) => (
                <button
                  key={cat}
                  type="button"
                  onClick={() => setGalleryCat(cat)}
                  className={`rounded-full px-4 py-1.5 text-xs font-semibold transition ${
                    galleryCat === cat
                      ? 'bg-[#0f3d2e] text-white'
                      : 'bg-[#f5f7f6] text-slate-700 hover:bg-[#e7f2ec]'
                  }`}
                >
                  {cat}
                </button>
              ))}
            </div>
          </div>

          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {filteredGallery.map((item) => (
              <motion.button
                key={item.src}
                type="button"
                layout={!prefersReduced}
                onClick={() => setLightboxImg(item)}
                className="group relative aspect-[16/10] overflow-hidden rounded-2xl border border-[#0f3d2e]/12 bg-[#0f3d2e] text-left shadow-2xs transition hover:shadow-md"
              >
                <img
                  src={appUrl(item.src)}
                  alt={item.title}
                  loading="lazy"
                  className="h-full w-full object-cover transition-transform duration-400 group-hover:scale-[1.03]"
                />
                <div className="absolute inset-0 bg-gradient-to-t from-[#072219]/85 via-transparent to-transparent opacity-90 transition-opacity" />
                <div className="absolute inset-x-0 bottom-0 p-4 text-white">
                  <span className="inline-block rounded-md bg-white/20 px-2 py-0.5 text-[10px] font-bold uppercase backdrop-blur-xs">
                    {item.category}
                  </span>
                  <h3 className="mt-1 text-sm font-bold">{item.title}</h3>
                </div>
              </motion.button>
            ))}
          </div>
        </div>
      </RevealSection>

      {/* 12. Contact Information */}
      <RevealSection className="mx-auto max-w-7xl px-4 py-18 sm:px-6 lg:px-8">
        <div className="grid items-center gap-8 rounded-3xl border border-emerald-950/10 bg-white p-6 shadow-sm sm:p-10 lg:grid-cols-12">
          <div className="lg:col-span-6">
            <span className="text-xs font-bold tracking-widest text-emerald-700 uppercase">
              Get in Touch
            </span>
            <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
              Visit or Contact MPTC Vadakara
            </h2>
            <p className="mt-2 text-slate-600">
              Reach our college office for admissions, academic enquiries, certificates, and
              department information.
            </p>
            <div className="mt-6 space-y-3.5 text-sm text-slate-700">
              <div className="flex items-start gap-3">
                <MapPin className="mt-0.5 h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                <span>
                  {COLLEGE_INFO.addressLine1}, {COLLEGE_INFO.addressLine2}
                </span>
              </div>
              <div className="flex items-center gap-3">
                <Phone className="h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                <a href="tel:04962524920" className="font-semibold hover:text-[#1a5c45]">
                  {COLLEGE_INFO.phone} (Office)
                </a>
              </div>
              <div className="flex items-center gap-3">
                <Smartphone className="h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                <a href="tel:8547005079" className="font-semibold hover:text-[#1a5c45]">
                  {COLLEGE_INFO.mobile}
                </a>
              </div>
              <div className="flex items-center gap-3">
                <Mail className="h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                <a href={`mailto:${COLLEGE_INFO.email}`} className="font-semibold hover:text-[#1a5c45]">
                  {COLLEGE_INFO.email}
                </a>
              </div>
            </div>
            <div className="mt-7 flex flex-wrap gap-3">
              <Link
                to="/contact-us"
                className="inline-flex items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#0f3d2e]"
              >
                Open Enquiry Form <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </Link>
              <a
                href={appUrl('contact/')}
                className="inline-flex items-center gap-2 rounded-xl border border-emerald-950/15 bg-[#f5f7f6] px-5 py-3 text-sm font-semibold text-[#0f3d2e] transition hover:bg-[#e7f2ec]"
              >
                PHP Contact Page
              </a>
            </div>
          </div>

          <div className="overflow-hidden rounded-2xl border border-emerald-950/10 lg:col-span-6">
            <iframe
              title="Campus Map — Model Polytechnic College, Vadakara"
              src="https://maps.google.com/maps?q=Model+Polytechnic+College+Vadakara&t=&z=15&ie=UTF8&iwloc=&output=embed"
              className="h-80 w-full border-0"
              loading="lazy"
            />
          </div>
        </div>
      </RevealSection>

      {/* Native Accessible Announcement Modal */}
      <dialog
        ref={annDialogRef}
        closedby="any"
        onClose={() => setSelectedAnn(null)}
        aria-labelledby="ann-modal-title"
        className="m-auto w-[min(92vw,520px)] rounded-2xl border border-emerald-950/15 bg-white p-6 shadow-2xl backdrop:bg-[#072219]/60 backdrop:backdrop-blur-xs"
      >
        {selectedAnn && (
          <div>
            <div className="flex items-center justify-between gap-4">
              <span className="rounded-full bg-[#e7f2ec] px-3 py-1 text-xs font-bold text-[#0f3d2e]">
                {selectedAnn.badge} · {selectedAnn.category}
              </span>
              <button
                type="button"
                onClick={() => setSelectedAnn(null)}
                aria-label="Close announcement"
                className="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-[#f5f7f6] text-slate-700 hover:bg-[#e7f2ec]"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
            <h3 id="ann-modal-title" className="mt-4 font-serif text-2xl text-[#0f3d2e]">
              {selectedAnn.title}
            </h3>
            <p className="mt-1 text-xs font-medium text-slate-500">{selectedAnn.date}</p>
            <p className="mt-4 text-sm leading-relaxed text-slate-700">{selectedAnn.summary}</p>
            <div className="mt-6 flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setSelectedAnn(null)}
                className="rounded-xl bg-[#0f3d2e] px-4 py-2 text-sm font-semibold text-white"
              >
                Close
              </button>
            </div>
          </div>
        )}
      </dialog>

      {/* Native Accessible Gallery Lightbox */}
      <dialog
        ref={galleryDialogRef}
        closedby="any"
        onClose={() => setLightboxImg(null)}
        aria-labelledby="lightbox-title"
        className="m-auto w-[min(94vw,760px)] rounded-2xl border border-white/20 bg-[#072219] p-4 text-white shadow-2xl backdrop:bg-black/75 backdrop:backdrop-blur-xs"
      >
        {lightboxImg && (
          <div>
            <div className="mb-3 flex items-center justify-between gap-4 px-1">
              <h3 id="lightbox-title" className="font-serif text-2xl">
                {lightboxImg.title}
              </h3>
              <button
                type="button"
                onClick={() => setLightboxImg(null)}
                aria-label="Close image preview"
                className="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-white hover:bg-white/20"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
            <img
              src={appUrl(lightboxImg.src)}
              alt={lightboxImg.title}
              className="max-h-[68vh] w-full rounded-xl object-cover"
            />
            <p className="mt-3 px-1 text-sm text-emerald-100/85">{lightboxImg.caption}</p>
          </div>
        )}
      </dialog>
    </PageTransition>
  );
}

function StatTile({ label, value, suffix = '', note }) {
  return (
    <div className="academic-card group relative overflow-hidden p-5">
      <div
        className="pointer-events-none absolute inset-x-0 top-0 h-[3px] bg-[#1a5c45]/75 transition-opacity group-hover:bg-[#1a5c45]"
        aria-hidden="true"
      />
      <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">{label}</div>
      <div className="tabular-stat mt-1 font-serif text-4xl text-[#0f3d2e]">
        <AnimatedStat value={value} suffix={suffix} />
      </div>
      <div className="mt-1 text-xs font-medium text-[#1a5c45]">{note}</div>
    </div>
  );
}

function PortalCard({ tag, title, desc, href, cta, secondaryHref, secondaryCta }) {
  return (
    <div className="gsap-card academic-card flex flex-col justify-between p-6">
      <div>
        <span className="inline-block rounded-full bg-[#edf5f0] px-3 py-1 text-xs font-bold text-[#0f3d2e]">
          {tag}
        </span>
        <h3 className="mt-3 text-lg font-bold text-[#0f3d2e]">{title}</h3>
        <p className="text-pretty-copy mt-2 text-sm leading-relaxed text-slate-600">{desc}</p>
      </div>
      <div className="mt-5 flex flex-wrap gap-2 pt-3 border-t border-[#0f3d2e]/8">
        <a
          href={appUrl(href)}
          className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-[#1a5c45] px-4 py-2 text-xs font-bold text-white shadow-2xs transition hover:-translate-y-0.5 hover:bg-[#0f3d2e] active:scale-[0.985]"
        >
          {cta} <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
        </a>
        {secondaryHref && (
          <a
            href={appUrl(secondaryHref)}
            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-[#0f3d2e]/16 bg-[#f7faf8] px-3.5 py-2 text-xs font-semibold text-[#0f3d2e] transition hover:bg-[#edf5f0] active:scale-[0.985]"
          >
            {secondaryCta}
          </a>
        )}
      </div>
    </div>
  );
}
