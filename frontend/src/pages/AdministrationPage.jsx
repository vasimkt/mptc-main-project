import { Link, useParams } from 'react-router-dom';
import { Building, ChevronRight, ExternalLink, Landmark, Network, Users } from 'lucide-react';
import { COLLEGE_INFO } from '../data/collegeData';
import { appUrl } from '../lib/api';
import { PageTransition } from '../components/MotionPrimitives';

const ADMIN_TABS = [
  { key: 'overview', label: 'Overview', to: '/administration-info' },
  { key: 'principal', label: "Principal's Desk", to: '/administration-info/principal' },
  { key: 'organization-chart', label: 'Organization Chart', to: '/administration-info/organization-chart' },
  { key: 'pta', label: 'PTA', to: '/administration-info/pta' },
  { key: 'staff-club', label: 'Staff Club', to: '/administration-info/staff-club' },
  { key: 'about-ihrd', label: 'About IHRD', to: '/administration-info/about-ihrd' },
];

export default function AdministrationPage() {
  const { section = 'overview' } = useParams();

  return (
    <PageTransition>
      <div className="bg-[#0f3d2e] py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-3 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Administration</span>
          </nav>
          <h1 className="font-serif text-4xl sm:text-5xl">College Administration &amp; Governance</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/85">
            Institutional leadership under IHRD (Government of Kerala), Principal, Heads of
            Departments, PTA, and Staff Club.
          </p>
        </div>
      </div>

      {/* Subnav */}
      <div className="border-b border-emerald-950/10 bg-white">
        <div className="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 py-3 sm:px-6 lg:px-8">
          {ADMIN_TABS.map((t) => (
            <Link
              key={t.key}
              to={t.to}
              aria-current={section === t.key ? 'page' : undefined}
              className={`whitespace-nowrap rounded-full px-4 py-2 text-xs font-semibold transition ${
                section === t.key
                  ? 'bg-[#1a5c45] text-white'
                  : 'bg-[#f5f7f6] text-slate-700 hover:bg-[#e7f2ec]'
              }`}
            >
              {t.label}
            </Link>
          ))}
        </div>
      </div>

      <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        {section === 'principal' && (
          <div className="grid gap-8 rounded-3xl border border-emerald-950/10 bg-white p-6 shadow-xs sm:p-10 lg:grid-cols-12">
            <div className="lg:col-span-4">
              <img
                src={appUrl(COLLEGE_INFO.principal.photoUrl)}
                alt={COLLEGE_INFO.principal.name}
                onError={(e) => {
                  e.currentTarget.src = appUrl(COLLEGE_INFO.principal.fallbackPhoto);
                }}
                className="aspect-[4/5] w-full rounded-2xl object-cover object-top"
              />
              <h2 className="mt-4 font-serif text-2xl text-[#0f3d2e]">{COLLEGE_INFO.principal.name}</h2>
              <p className="text-sm font-semibold text-emerald-700">Principal · MPTC Vadakara</p>
            </div>
            <div className="space-y-4 text-slate-600 lg:col-span-8">
              <h2 className="font-serif text-3xl text-[#0f3d2e]">Message from the Principal</h2>
              {COLLEGE_INFO.principal.paragraphs.map((p, idx) => (
                <p key={idx} className="leading-relaxed">{p}</p>
              ))}
            </div>
          </div>
        )}

        {section === 'organization-chart' && (
          <div className="space-y-6">
            <div className="mx-auto max-w-xl rounded-2xl border-2 border-[#1a5c45] bg-[#0f3d2e] p-6 text-center text-white">
              <Landmark className="mx-auto mb-2 h-6 w-6 text-emerald-300" aria-hidden="true" />
              <h2 className="font-serif text-2xl">Government of Kerala &amp; IHRD</h2>
              <p className="mt-1 text-sm text-emerald-100/85">
                Director, IHRD (Thiruvananthapuram) · BTE Kerala / AICTE Norms
              </p>
            </div>
            <div className="mx-auto max-w-md rounded-2xl border border-emerald-950/15 bg-white p-5 text-center shadow-xs">
              <h3 className="text-lg font-bold text-[#0f3d2e]">Principal</h3>
              <p className="text-sm text-slate-600">Head of Institution — Academic &amp; Administrative Authority</p>
            </div>
            <div className="grid gap-5 md:grid-cols-3">
              <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs">
                <Network className="mb-2 h-5 w-5 text-[#1a5c45]" aria-hidden="true" />
                <h3 className="font-bold text-[#0f3d2e]">Academic Wing (HOD &amp; Sub HOD)</h3>
                <ul className="mt-3 space-y-1.5 text-sm text-slate-600">
                  <li>Biomedical Engineering (BM)</li>
                  <li>Computer Engineering (CT)</li>
                  <li>Computer Science &amp; Hardware (CG)</li>
                  <li>Electronics Engineering (EL)</li>
                  <li>Electrical &amp; Electronics (EE)</li>
                  <li>Central Workshop &amp; Labs</li>
                </ul>
              </div>
              <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs">
                <Building className="mb-2 h-5 w-5 text-[#1a5c45]" aria-hidden="true" />
                <h3 className="font-bold text-[#0f3d2e]">Administrative Office</h3>
                <ul className="mt-3 space-y-1.5 text-sm text-slate-600">
                  <li>College Office &amp; Accounts</li>
                  <li>Student Records &amp; Scholarships</li>
                  <li>Central Library &amp; Reading Room</li>
                  <li>Campus Infrastructure</li>
                </ul>
              </div>
              <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs">
                <Users className="mb-2 h-5 w-5 text-[#1a5c45]" aria-hidden="true" />
                <h3 className="font-bold text-[#0f3d2e]">Committees &amp; Support</h3>
                <ul className="mt-3 space-y-1.5 text-sm text-slate-600">
                  <li>Parents &amp; Teachers Association (PTA)</li>
                  <li>Training &amp; Placement Cell</li>
                  <li>Staff Club</li>
                  <li>Class Tutors &amp; Mentoring Cells</li>
                </ul>
              </div>
            </div>
          </div>
        )}

        {section === 'pta' && (
          <div className="rounded-3xl border border-emerald-950/10 bg-white p-6 shadow-xs sm:p-10">
            <h2 className="font-serif text-3xl text-[#0f3d2e]">Parents &amp; Teachers Association (PTA)</h2>
            <p className="mt-3 max-w-3xl leading-relaxed text-slate-600">
              The PTA provides an active partnership between parents and faculty to support attendance
              monitoring, student welfare, mentoring, and campus infrastructure growth.
            </p>
            <div className="mt-6 flex flex-wrap gap-3">
              <a
                href={appUrl('login/parent-login.php')}
                className="inline-flex items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#0f3d2e]"
              >
                Parent Portal Login <ExternalLink className="h-4 w-4" aria-hidden="true" />
              </a>
              <a
                href={appUrl('administration/pta.php')}
                className="inline-flex items-center gap-2 rounded-xl border border-emerald-950/15 bg-[#f5f7f6] px-5 py-2.5 text-sm font-semibold text-[#0f3d2e]"
              >
                Classic PTA Page
              </a>
            </div>
          </div>
        )}

        {section === 'staff-club' && (
          <div className="rounded-3xl border border-emerald-950/10 bg-white p-6 shadow-xs sm:p-10">
            <h2 className="font-serif text-3xl text-[#0f3d2e]">Staff Club</h2>
            <p className="mt-3 max-w-3xl leading-relaxed text-slate-600">
              Uniting teaching faculty, workshop instructors, and office staff through cultural gatherings,
              felicitations, staff welfare initiatives, and campus camaraderie.
            </p>
          </div>
        )}

        {section === 'about-ihrd' && (
          <div className="rounded-3xl border border-emerald-950/10 bg-white p-6 shadow-xs sm:p-10">
            <h2 className="font-serif text-3xl text-[#0f3d2e]">
              Institute of Human Resources Development (IHRD)
            </h2>
            <p className="mt-3 max-w-3xl leading-relaxed text-slate-600">
              Established by the Government of Kerala in 1987 with headquarters in Thiruvananthapuram,
              IHRD manages engineering colleges, Model Polytechnic Colleges, and applied science
              institutions across Kerala.
            </p>
            <a
              href="https://ihrd.ac.in"
              target="_blank"
              rel="noopener noreferrer"
              className="mt-6 inline-flex items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#0f3d2e]"
            >
              Visit Official IHRD Website <ExternalLink className="h-4 w-4" aria-hidden="true" />
            </a>
          </div>
        )}

        {section === 'overview' && (
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {ADMIN_TABS.filter((t) => t.key !== 'overview').map((t) => (
              <Link
                key={t.key}
                to={t.to}
                className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs transition hover:-translate-y-1 hover:border-[#1a5c45] hover:shadow-md"
              >
                <h2 className="font-serif text-2xl text-[#0f3d2e]">{t.label}</h2>
                <p className="mt-2 text-sm text-slate-600">
                  Explore {t.label} details and governance structure at Model Polytechnic College, Vadakara.
                </p>
              </Link>
            ))}
          </div>
        )}
      </div>
    </PageTransition>
  );
}
