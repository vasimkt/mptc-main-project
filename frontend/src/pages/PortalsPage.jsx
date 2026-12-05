import { Link } from 'react-router-dom';
import { ArrowRight, ChevronRight, GraduationCap, Shield, UserCheck, Users } from 'lucide-react';
import { appUrl } from '../lib/api';
import { PageTransition } from '../components/MotionPrimitives';

const ROLES = [
  {
    title: 'HOD & Sub HOD Portal',
    badge: 'Department Governance',
    icon: Shield,
    href: 'login/teacher-login.php',
    features: [
      'Create Departments (HOD), Subjects, Batches (B1, B2, B3), and Labs',
      'Assign Subjects to Teachers & Assign Class Tutors',
      'View All College / Department Attendance, Marks & Faculty Logs',
    ],
  },
  {
    title: 'Teacher & Class Tutor Portal',
    badge: 'Academic Operations',
    icon: UserCheck,
    href: 'login/teacher-login.php',
    features: [
      'Period-wise Student Attendance (checkboxes, strictly class/batch-scoped)',
      'Internal, Assignment, Test & Schematic Marks + Auto/Manual Attendance %',
      'Lesson Planning, Google Drive / OneDrive Notes & Own Attendance',
    ],
  },
  {
    title: 'Student Portal',
    badge: 'View Only',
    icon: GraduationCap,
    href: 'login/student-login.php',
    features: [
      'View Attendance %, Subject-wise & Daily Period Log',
      'View Internal, Assignment, Test & Schematic Marks',
      'Download Academic Reports & Question Banks / Notes',
    ],
  },
  {
    title: 'Admin & Parent Portals',
    badge: 'Oversight & Ward Tracking',
    icon: Users,
    href: 'admin/login.php',
    secondaryHref: 'login/parent-login.php',
    features: [
      'Admin: User registration, photos, password rotation & security audit log',
      'Parent: Ward-scoped attendance calendar, internal marks & remarks',
    ],
  },
];

export default function PortalsPage({ session }) {
  return (
    <PageTransition>
      <div className="bg-[#0f3d2e] py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-3 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Portals</span>
          </nav>
          <h1 className="font-serif text-4xl sm:text-5xl">Role-Based Academic Portals</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/85">
            Authenticated PHP portals secured with CSRF protection, session locking, and strict
            role-based access control.
          </p>
          {session?.authenticated && (
            <div className="mt-5">
              <a
                href={appUrl(session.dashboard_url)}
                className="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-2.5 text-sm font-bold text-[#0f3d2e]"
              >
                Continue to {session.role} Dashboard ({session.name}) <ArrowRight className="h-4 w-4" />
              </a>
            </div>
          )}
        </div>
      </div>

      <div className="mx-auto grid max-w-7xl gap-6 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:px-8">
        {ROLES.map((r) => {
          const IconComp = r.icon;
          return (
            <div
              key={r.title}
              className="flex flex-col justify-between rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs"
            >
              <div>
                <div className="flex items-center justify-between gap-2">
                  <span className="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-[#e7f2ec] text-[#1a5c45]">
                    <IconComp className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <span className="rounded-full bg-[#f5f7f6] px-3 py-1 text-xs font-bold text-[#0f3d2e]">
                    {r.badge}
                  </span>
                </div>
                <h2 className="mt-4 font-serif text-2xl text-[#0f3d2e]">{r.title}</h2>
                <ul className="mt-3 space-y-2 text-sm text-slate-600">
                  {r.features.map((f) => (
                    <li key={f} className="flex items-start gap-2">
                      <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-[#1a5c45]" />
                      <span>{f}</span>
                    </li>
                  ))}
                </ul>
              </div>
              <div className="mt-6 flex flex-wrap gap-3">
                <a
                  href={appUrl(r.href)}
                  className="inline-flex items-center gap-2 rounded-xl bg-[#1a5c45] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#0f3d2e]"
                >
                  Open Portal <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </a>
                {r.secondaryHref && (
                  <a
                    href={appUrl(r.secondaryHref)}
                    className="inline-flex items-center gap-2 rounded-xl border border-emerald-950/15 bg-[#f5f7f6] px-4 py-2.5 text-sm font-semibold text-[#0f3d2e] hover:bg-[#e7f2ec]"
                  >
                    Parent Portal
                  </a>
                )}
              </div>
            </div>
          );
        })}
      </div>
    </PageTransition>
  );
}
