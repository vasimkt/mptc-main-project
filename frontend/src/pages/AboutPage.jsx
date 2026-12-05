import { Link } from 'react-router-dom';
import { ArrowRight, ChevronRight, Compass, Target } from 'lucide-react';
import { appUrl } from '../lib/api';
import { PageTransition, RevealSection } from '../components/MotionPrimitives';

export default function AboutPage() {
  return (
    <PageTransition>
      <div className="bg-[#0f3d2e] py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-3 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>About Us</span>
          </nav>
          <h1 className="font-serif text-4xl sm:text-5xl">About Model Polytechnic College</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/85">
            A premier Government of Kerala (IHRD) polytechnic institution advancing practical
            technical education in Vadakara since 1988.
          </p>
        </div>
      </div>

      <div className="mx-auto max-w-7xl space-y-12 px-4 py-14 sm:px-6 lg:px-8">
        <RevealSection className="grid items-center gap-8 lg:grid-cols-12">
          <div className="space-y-4 rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs sm:p-8 lg:col-span-7">
            <h2 className="font-serif text-3xl text-[#0f3d2e]">Institution Overview</h2>
            <p className="leading-relaxed text-slate-600">
              Model Polytechnic College, Vadakara was established in <strong>1988</strong> and is
              managed by the <strong>Institute of Human Resources Development (IHRD)</strong>, an
              autonomous organization founded by the Government of Kerala.
            </p>
            <p className="leading-relaxed text-slate-600">
              Located at Cherusseri Road, Nut Street PO, Vadakara in Kozhikode district, the college
              offers three-year full-time Engineering Diploma programmes after SSLC/10th standard.
              All programmes are approved by <strong>AICTE</strong>, New Delhi, and affiliated to the{' '}
              <strong>Board of Technical Education (BTE)</strong>, Kerala.
            </p>
          </div>
          <figure className="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-xs lg:col-span-5">
            <img
              src={appUrl('assets/college-building.webp')}
              alt="Model Polytechnic College main building"
              className="h-68 w-full object-cover"
            />
            <figcaption className="px-4 py-3 text-xs font-medium text-slate-600">
              Main academic block at Cherusseri Road, Vadakara.
            </figcaption>
          </figure>
        </RevealSection>

        <RevealSection className="grid gap-6 md:grid-cols-2">
          <div className="rounded-2xl border border-emerald-950/10 bg-white p-7 shadow-xs">
            <span className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-[#e7f2ec] text-[#1a5c45]">
              <Target className="h-5 w-5" aria-hidden="true" />
            </span>
            <h2 className="mt-4 font-serif text-2xl text-[#0f3d2e]">Our Vision</h2>
            <p className="mt-2 leading-relaxed text-slate-600">
              To develop competent, ethical, and socially responsible diploma engineers capable of
              contributing to industry, healthcare technology, infrastructure, and sustainable
              technological progress.
            </p>
          </div>

          <div className="rounded-2xl border border-emerald-950/10 bg-white p-7 shadow-xs">
            <span className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-[#e7f2ec] text-[#1a5c45]">
              <Compass className="h-5 w-5" aria-hidden="true" />
            </span>
            <h2 className="mt-4 font-serif text-2xl text-[#0f3d2e]">Our Mission</h2>
            <ul className="mt-2 space-y-2 text-sm text-slate-600">
              <li>Deliver quality technical education grounded in laboratory and workshop practice.</li>
              <li>Foster analytical problem-solving, teamwork, and professional discipline.</li>
              <li>Strengthen industry-institution interaction, career readiness, and lifelong learning.</li>
            </ul>
          </div>
        </RevealSection>

        <div className="flex flex-wrap gap-3">
          <Link
            to="/departments-info"
            className="inline-flex items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-3 text-sm font-semibold text-white hover:bg-[#0f3d2e]"
          >
            Explore Departments <ArrowRight className="h-4 w-4" aria-hidden="true" />
          </Link>
          <Link
            to="/contact-us"
            className="inline-flex items-center gap-2 rounded-xl border border-emerald-950/15 bg-white px-5 py-3 text-sm font-semibold text-[#0f3d2e] hover:bg-[#e7f2ec]"
          >
            Contact College Office
          </Link>
        </div>
      </div>
    </PageTransition>
  );
}
