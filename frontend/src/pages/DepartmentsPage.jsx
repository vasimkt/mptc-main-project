import { Link } from 'react-router-dom';
import { ArrowRight, ChevronRight } from 'lucide-react';
import { FALLBACK_DEPARTMENTS } from '../data/collegeData';
import { appUrl } from '../lib/api';
import { GsapStaggerGrid, PageTransition } from '../components/MotionPrimitives';

export default function DepartmentsPage({ overview }) {
  const departments = overview?.departments?.length ? overview.departments : FALLBACK_DEPARTMENTS;

  return (
    <PageTransition>
      <div className="bg-[#0f3d2e] py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-3 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Departments</span>
          </nav>
          <h1 className="font-serif text-4xl sm:text-5xl">Academic Departments &amp; Labs</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/85">
            Five 3-year AICTE-approved Engineering Diploma programmes affiliated to BTE Kerala, plus
            central engineering workshops.
          </p>
        </div>
      </div>

      <div className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
        <GsapStaggerGrid className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {departments.map((dept) => (
            <Link
              key={dept.code}
              to={`/department/${dept.slug}`}
              className="gsap-card group flex flex-col overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-xs transition duration-300 hover:-translate-y-1.5 hover:shadow-xl"
            >
              <div className="relative h-48 overflow-hidden bg-[#0f3d2e]">
                <img
                  src={appUrl(dept.image)}
                  alt={dept.name}
                  className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-108"
                />
                <span className="absolute top-3 left-3 rounded-lg bg-[#072219]/80 px-2.5 py-1 text-xs font-bold text-white">
                  {dept.code}
                </span>
              </div>
              <div className="flex flex-1 flex-col justify-between p-5">
                <div>
                  <h2 className="font-sans text-lg font-bold text-[#0f3d2e]">{dept.name}</h2>
                  <p className="mt-2 text-sm text-slate-600">{dept.tagline}</p>
                </div>
                <div className="mt-4 flex items-center justify-between border-t border-emerald-950/8 pt-3 text-sm font-semibold text-[#1a5c45]">
                  <span>View Curriculum &amp; Labs</span>
                  <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" aria-hidden="true" />
                </div>
              </div>
            </Link>
          ))}
        </GsapStaggerGrid>
      </div>
    </PageTransition>
  );
}
