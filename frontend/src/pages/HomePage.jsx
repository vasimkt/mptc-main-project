import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  Award,
  Bell,
  Building2,
  Calendar,
  ChevronRight,
  Quote,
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
  COLLEGE_INFO,
  FALLBACK_DEPARTMENTS,
} from '../data/collegeData';
import { appUrl } from '../lib/api';

export default function HomePage({ overview }) {
  const [annFilter, setAnnFilter] = useState('All');
  const [selectedAnn, setSelectedAnn] = useState(null);
  const annDialogRef = useRef(null);

  const departments = overview?.departments?.length ? overview.departments : FALLBACK_DEPARTMENTS;
  const stats = overview?.stats || {
    departments: 6,
    students: 240,
    faculty: 55,
    subjects: 220,
    labs: 11,
  };

  const filteredAnnouncements = (
    annFilter === 'All'
      ? ANNOUNCEMENTS
      : ANNOUNCEMENTS.filter((a) => a.category === annFilter)
  ).slice(0, 3);

  useEffect(() => {
    const dlg = annDialogRef.current;
    if (!dlg) return;
    if (selectedAnn && !dlg.open) dlg.showModal();
    if (!selectedAnn && dlg.open) dlg.close();
  }, [selectedAnn]);

  return (
    <PageTransition>
      {/* 1. Calm Hero Canvas */}
      <HeroSection />

      {/* 2. Concise Institutional Overview & Core Metrics */}
      <RevealSection id="campus-intro" className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div className="grid items-center gap-10 lg:grid-cols-12">
          <div className="lg:col-span-6">
            <span className="inline-flex items-center gap-2 rounded-full bg-[#e7f2ec] px-3.5 py-1 text-xs font-bold tracking-wider text-[#0f3d2e] uppercase">
              <Building2 className="h-3.5 w-3.5" aria-hidden="true" />
              Est. 1988 · Govt. of Kerala (IHRD)
            </span>
            <h2 className="text-balance-heading mt-3 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
              Practical Engineering Education in North Kerala
            </h2>
            <p className="text-pretty-copy mt-4 max-w-[54ch] text-base leading-relaxed text-slate-600">
              Operating under the Institute of Human Resources Development (IHRD), our 3-year
              Engineering Diploma programmes are AICTE approved and affiliated to the Board of
              Technical Education (BTE), Kerala.
            </p>
            <div className="mt-6">
              <Link
                to="/about-us"
                className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#1a5c45] transition hover:text-[#0f3d2e] hover:underline"
              >
                About Model Polytechnic College <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </Link>
            </div>
          </div>

          <div className="grid grid-cols-2 gap-4 lg:col-span-6">
            <StatTile label="Established" value={1988} note="Vadakara Campus" />
            <StatTile label="Diploma Branches" value={stats.departments} note="AICTE Approved" />
            <StatTile label="Specialized Labs" value={stats.labs} note="Hands-on Training" />
            <StatTile label="Faculty & Staff" value={stats.faculty} note="Dedicated Educators" />
          </div>
        </div>
      </RevealSection>

      {/* 3. Principal's Message (Prominent Portrait & Responsive Framing) */}
      <RevealSection className="border-y border-[#0f3d2e]/10 bg-white py-14 sm:py-16">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="grid items-center gap-8 rounded-3xl border border-[#0f3d2e]/12 bg-[#f7faf8] p-5 shadow-[0_12px_36px_-14px_rgba(15,61,46,0.1)] sm:p-8 md:grid-cols-12 lg:gap-12 lg:p-10">
            {/* Large Framed Portrait Column */}
            <div className="mx-auto w-full max-w-[300px] sm:max-w-[340px] md:col-span-5 lg:col-span-4 lg:max-w-none">
              <div className="group relative rounded-2xl bg-white p-2.5 shadow-[0_18px_40px_-14px_rgba(15,61,46,0.2)] ring-1 ring-[#0f3d2e]/12 transition-transform duration-300 hover:-translate-y-1">
                <ParallaxCampusFrame className="rounded-xl bg-[#edf5f0]">
                  <img
                    src={COLLEGE_INFO.principal.photoUrl}
                    alt={`${COLLEGE_INFO.principal.name}, Principal`}
                    loading="lazy"
                    onError={(e) => {
                      e.currentTarget.src = appUrl(COLLEGE_INFO.principal.fallbackPhoto);
                    }}
                    className="aspect-[4/5] w-full rounded-xl object-cover object-top transition-transform duration-500 group-hover:scale-[1.02]"
                  />
                </ParallaxCampusFrame>
                <div className="mt-3 rounded-xl bg-[#0f3d2e] px-4 py-3 text-center text-white sm:text-left">
                  <h3 className="font-serif text-xl tracking-wide text-white">
                    {COLLEGE_INFO.principal.name}
                  </h3>
                  <p className="mt-0.5 text-xs font-medium text-[#b8e2cc]">
                    {COLLEGE_INFO.principal.designation} · {COLLEGE_INFO.shortName}
                  </p>
                </div>
              </div>
            </div>

            {/* Balanced Message Column */}
            <div className="md:col-span-7 lg:col-span-8">
              <span className="inline-flex items-center gap-1.5 rounded-full bg-[#e7f2ec] px-3 py-1 text-xs font-bold tracking-widest text-[#1a5c45] uppercase">
                <Award className="h-3.5 w-3.5" aria-hidden="true" />
                From the Principal’s Desk
              </span>
              <h2 className="mt-3 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
                Message from the Principal
              </h2>
              <blockquote className="mt-5 flex gap-3.5 rounded-2xl border border-[#0f3d2e]/10 border-l-4 border-l-[#1a5c45] bg-white p-5 shadow-2xs sm:p-6">
                <Quote className="h-6 w-6 shrink-0 text-[#1a5c45]/75" aria-hidden="true" />
                <p className="font-serif text-xl italic leading-snug text-[#0f3d2e] sm:text-2xl">
                  “{COLLEGE_INFO.principal.quote}”
                </p>
              </blockquote>
              <p className="text-pretty-copy mt-5 text-sm leading-relaxed text-slate-600 sm:text-base">
                {COLLEGE_INFO.principal.paragraphs[0]}
              </p>
              <div className="mt-6 flex flex-wrap items-center gap-4">
                <Link
                  to="/administration-info/principal"
                  className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-[#0f3d2e] px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:-translate-y-0.5 hover:bg-[#1a5c45]"
                >
                  Read Full Message <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </Link>
                <Link
                  to="/administration-info/organization-chart"
                  className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#1a5c45] transition hover:text-[#0f3d2e] hover:underline"
                >
                  Organization Chart →
                </Link>
              </div>
            </div>
          </div>
        </div>
      </RevealSection>

      {/* 4. Departments Showcase */}
      <RevealSection id="departments" className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
          <div>
            <span className="text-xs font-bold tracking-widest text-[#1a5c45] uppercase">
              Academic Programmes
            </span>
            <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e] sm:text-4xl">
              Engineering Departments
            </h2>
          </div>
          <Link
            to="/departments-info"
            className="inline-flex items-center gap-1 text-sm font-semibold text-[#1a5c45] hover:underline"
          >
            All departments <ChevronRight className="h-4 w-4" aria-hidden="true" />
          </Link>
        </div>

        <GsapStaggerGrid className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {departments.map((dept) => (
            <Link
              key={dept.code}
              to={`/department/${dept.slug}`}
              className="gsap-card academic-card group flex flex-col overflow-hidden active:scale-[0.99]"
            >
              <div className="relative h-44 overflow-hidden bg-[#0f3d2e]">
                <img
                  src={appUrl(dept.image)}
                  alt={dept.name}
                  loading="lazy"
                  className="h-full w-full object-cover transition-transform duration-400 group-hover:scale-[1.03]"
                />
                <span className="absolute top-3 left-3 rounded-lg bg-[#08271d]/85 px-2.5 py-1 text-xs font-bold tracking-wider text-white backdrop-blur-xs">
                  {dept.code}
                </span>
              </div>
              <div className="flex flex-1 flex-col justify-between p-5">
                <div>
                  <h3 className="text-lg font-bold text-[#0f3d2e] transition-colors group-hover:text-[#1a5c45]">
                    {dept.name}
                  </h3>
                  <p className="text-pretty-copy mt-1.5 text-sm leading-relaxed text-slate-600 line-clamp-2">
                    {dept.tagline}
                  </p>
                </div>
                <div className="mt-4 flex items-center justify-between border-t border-[#0f3d2e]/8 pt-3 text-sm font-semibold text-[#1a5c45]">
                  <span>View Department</span>
                  <ArrowRight className="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true" />
                </div>
              </div>
            </Link>
          ))}
        </GsapStaggerGrid>
      </RevealSection>

      {/* 5. Concise Notices & Campus Highlights */}
      <RevealSection className="border-t border-[#0f3d2e]/10 bg-white py-16">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="grid gap-10 lg:grid-cols-12">
            {/* Announcements */}
            <div className="lg:col-span-6">
              <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                  <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-widest text-emerald-700 uppercase">
                    <Bell className="h-3.5 w-3.5" aria-hidden="true" /> Circulars
                  </span>
                  <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e]">Latest Notices</h2>
                </div>
                <div className="flex flex-wrap gap-1.5" role="group" aria-label="Filter announcements">
                  {['All', 'Academics', 'Examinations'].map((cat) => (
                    <button
                      key={cat}
                      type="button"
                      onClick={() => setAnnFilter(cat)}
                      className={`rounded-full px-3 py-1 text-xs font-semibold transition ${
                        annFilter === cat
                          ? 'bg-[#1a5c45] text-white'
                          : 'border border-emerald-950/10 bg-[#f7faf8] text-slate-600 hover:bg-[#e7f2ec]'
                      }`}
                    >
                      {cat}
                    </button>
                  ))}
                </div>
              </div>

              <div className="space-y-3">
                {filteredAnnouncements.map((ann) => (
                  <button
                    key={ann.id}
                    type="button"
                    onClick={() => setSelectedAnn(ann)}
                    className="academic-card w-full p-4 text-left active:scale-[0.995]"
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="rounded-full bg-[#edf5f0] px-2.5 py-0.5 text-[11px] font-bold text-[#0f3d2e]">
                        {ann.badge}
                      </span>
                      <span className="text-xs font-medium text-slate-500">{ann.date}</span>
                    </div>
                    <h3 className="mt-2 text-base font-bold text-[#0f3d2e]">{ann.title}</h3>
                    <p className="text-pretty-copy mt-1 text-sm text-slate-600 line-clamp-2">{ann.summary}</p>
                  </button>
                ))}
              </div>
            </div>

            {/* Campus Highlights */}
            <div className="lg:col-span-6">
              <div className="mb-5">
                <span className="inline-flex items-center gap-1.5 text-xs font-bold tracking-widest text-[#1a5c45] uppercase">
                  <Calendar className="h-3.5 w-3.5" aria-hidden="true" /> Campus Life
                </span>
                <h2 className="mt-1 font-serif text-3xl text-[#0f3d2e]">Events &amp; Highlights</h2>
              </div>

              <div className="space-y-3">
                {CAMPUS_EVENTS.slice(0, 3).map((ev) => (
                  <div key={ev.title} className="academic-card flex items-start gap-4 p-4">
                    <img
                      src={appUrl(ev.image)}
                      alt={ev.title}
                      loading="lazy"
                      className="h-20 w-24 shrink-0 rounded-xl bg-[#0f3d2e] object-cover"
                    />
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span className="rounded-full bg-[#fef6ea] px-2.5 py-0.5 font-bold text-[#8f4c09]">
                          {ev.tag}
                        </span>
                        <span className="font-medium text-slate-500">{ev.date}</span>
                      </div>
                      <h3 className="mt-1.5 text-base font-bold text-[#0f3d2e]">{ev.title}</h3>
                      <p className="text-pretty-copy mt-1 text-sm text-slate-600 line-clamp-2">
                        {ev.description}
                      </p>
                    </div>
                  </div>
                ))}
              </div>
            </div>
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
