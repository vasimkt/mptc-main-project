import { useEffect, useMemo, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { BookOpen, CheckCircle2, ChevronRight, Cpu, ExternalLink, FlaskConical, UserCheck } from 'lucide-react';
import { FALLBACK_DEPARTMENTS } from '../data/collegeData';
import { appUrl, fetchApi } from '../lib/api';
import { PageTransition, RevealSection } from '../components/MotionPrimitives';

export default function DepartmentDetailPage() {
  const { code = 'ce' } = useParams();
  const [data, setData] = useState(null);
  const [selectedSem, setSelectedSem] = useState('ALL');
  const [loading, setLoading] = useState(true);

  const fallbackMeta = useMemo(() => {
    const clean = code.toLowerCase();
    return (
      FALLBACK_DEPARTMENTS.find(
        (d) => d.slug === clean || d.code.toLowerCase() === clean
      ) || FALLBACK_DEPARTMENTS[1]
    );
  }, [code]);

  useEffect(() => {
    let active = true;
    setLoading(true);
    fetchApi('department', { code })
      .then((res) => {
        if (active && res?.ok) {
          setData(res);
        }
      })
      .catch(() => {})
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [code]);

  const dept = data?.department || fallbackMeta;
  const subjects = data?.subjects || [];
  const labs = data?.labs || [];
  const materials = data?.materials || [];

  const filteredSubjects = useMemo(() => {
    if (selectedSem === 'ALL') return subjects;
    return subjects.filter((s) => String(s.semester) === String(selectedSem));
  }, [subjects, selectedSem]);

  return (
    <PageTransition>
      {/* Hero */}
      <div className="relative overflow-hidden bg-[#072219] py-16 text-white">
        <img
          src={appUrl(dept.image || fallbackMeta.image)}
          alt=""
          className="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-25"
          aria-hidden="true"
        />
        <div className="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#072219]/95 via-[#0f3d2e]/85 to-[#072219]/80" />
        <div className="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-4 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <Link to="/departments-info" className="hover:text-white">Departments</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>{dept.code}</span>
          </nav>
          <span className="inline-block rounded-full bg-white/15 px-3 py-1 text-xs font-bold tracking-wider uppercase">
            Department · {dept.code}
          </span>
          <h1 className="mt-3 font-serif text-4xl sm:text-5xl">{dept.name}</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/90">{dept.tagline}</p>

          <div className="mt-6 flex flex-wrap gap-3">
            <Link
              to={`/question-banks?dept=${encodeURIComponent(dept.code)}`}
              className="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-[#0f3d2e] hover:bg-emerald-50"
            >
              <BookOpen className="h-4 w-4" aria-hidden="true" />
              {dept.code} Question Banks &amp; Notes
            </Link>
            {dept.php_href && (
              <a
                href={appUrl(dept.php_href)}
                className="inline-flex items-center gap-2 rounded-xl border border-white/30 bg-white/10 px-4 py-2.5 text-sm font-semibold text-white hover:bg-white/20"
              >
                Classic Department Page <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
              </a>
            )}
          </div>
        </div>
      </div>

      <div className="mx-auto max-w-7xl space-y-12 px-4 py-14 sm:px-6 lg:px-8">
        {/* Highlights + Vision/Mission */}
        <RevealSection className="grid gap-6 lg:grid-cols-12">
          <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs lg:col-span-6">
            <h2 className="font-serif text-2xl text-[#0f3d2e]">Key Focus Areas</h2>
            <ul className="mt-4 grid gap-3 sm:grid-cols-2">
              {(dept.highlights || fallbackMeta.highlights || []).map((hl) => (
                <li
                  key={hl}
                  className="flex items-center gap-2.5 rounded-xl bg-[#f5f7f6] px-3.5 py-2.5 text-sm font-medium text-[#0f3d2e]"
                >
                  <CheckCircle2 className="h-4 w-4 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                  <span>{hl}</span>
                </li>
              ))}
            </ul>
          </div>

          <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs lg:col-span-6">
            <h2 className="font-serif text-2xl text-[#0f3d2e]">Department Vision &amp; Mission</h2>
            <p className="mt-3 text-sm leading-relaxed text-slate-600">{fallbackMeta.vision}</p>
            <ul className="mt-4 space-y-2 text-sm text-slate-600">
              {fallbackMeta.mission.map((m, idx) => (
                <li key={idx} className="flex items-start gap-2">
                  <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-[#1a5c45]" />
                  <span>{m}</span>
                </li>
              ))}
            </ul>
          </div>
        </RevealSection>

        {/* Live Laboratories */}
        {labs.length > 0 && (
          <RevealSection>
            <h2 className="font-serif text-3xl text-[#0f3d2e]">Department Laboratories</h2>
            <div className="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {labs.map((lab) => (
                <div
                  key={lab.id || lab.code}
                  className="rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs"
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-[#e7f2ec] px-2.5 py-0.5 text-xs font-bold text-[#0f3d2e]">
                      <FlaskConical className="h-3.5 w-3.5" aria-hidden="true" />
                      {lab.code}
                    </span>
                    <span className="text-xs font-medium text-slate-500">
                      Sem {lab.semester} · Cap {lab.capacity}
                    </span>
                  </div>
                  <h3 className="mt-3 font-sans text-base font-bold text-[#0f3d2e]">{lab.name}</h3>
                  <p className="mt-1 text-xs text-slate-500">Room: {lab.room_no || 'Main Lab Block'}</p>
                </div>
              ))}
            </div>
          </RevealSection>
        )}

        {/* Live Curriculum Subjects from PHP Backend */}
        {subjects.length > 0 && (
          <RevealSection>
            <div className="flex flex-wrap items-center justify-between gap-4">
              <div>
                <h2 className="font-serif text-3xl text-[#0f3d2e]">
                  Curriculum Subjects &amp; Labs ({filteredSubjects.length})
                </h2>
                <p className="text-sm text-slate-600">
                  Live semester-wise curriculum loaded from the college academic database.
                </p>
              </div>
              <div className="flex flex-wrap gap-1.5">
                {['ALL', '1', '2', '3', '4', '5', '6'].map((s) => (
                  <button
                    key={s}
                    type="button"
                    onClick={() => setSelectedSem(s)}
                    className={`rounded-full px-3 py-1.5 text-xs font-semibold transition ${
                      selectedSem === s
                        ? 'bg-[#1a5c45] text-white'
                        : 'border border-emerald-950/10 bg-white text-slate-700 hover:bg-[#e7f2ec]'
                    }`}
                  >
                    {s === 'ALL' ? 'All Sem' : `Sem ${s}`}
                  </button>
                ))}
              </div>
            </div>

            <div className="mt-5 overflow-x-auto rounded-2xl border border-emerald-950/10 bg-white shadow-xs">
              <table className="w-full text-left text-sm">
                <thead className="bg-[#e7f2ec] text-xs font-bold tracking-wide text-[#0f3d2e] uppercase">
                  <tr>
                    <th className="px-4 py-3">Code</th>
                    <th className="px-4 py-3">Subject / Lab Name</th>
                    <th className="px-4 py-3">Semester</th>
                    <th className="px-4 py-3">Type</th>
                    <th className="px-4 py-3">Credits</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-emerald-950/8">
                  {filteredSubjects.map((sub, i) => (
                    <tr key={`${sub.code}-${sub.semester}-${i}`} className="hover:bg-[#f8fbf9]">
                      <td className="px-4 py-3 font-mono text-xs font-bold text-[#0f3d2e]">
                        {sub.code}
                      </td>
                      <td className="px-4 py-3 font-medium text-slate-800">{sub.name}</td>
                      <td className="px-4 py-3 text-slate-600">Semester {sub.semester}</td>
                      <td className="px-4 py-3">
                        <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                          <Cpu className="h-3 w-3" aria-hidden="true" /> {sub.type || 'Theory'}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-slate-600">{sub.credits ?? '3.0'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </RevealSection>
        )}

        {/* Department Materials */}
        {!loading && materials.length > 0 && (
          <RevealSection>
            <h2 className="font-serif text-3xl text-[#0f3d2e]">
              {dept.code} Question Banks &amp; Study Notes
            </h2>
            <div className="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {materials.map((mat) => (
                <a
                  key={mat.id}
                  href={mat.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="flex flex-col justify-between rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs transition hover:-translate-y-1 hover:border-[#1a5c45] hover:shadow-md"
                >
                  <div>
                    <span className="rounded-full bg-[#e7f2ec] px-2.5 py-0.5 text-xs font-bold text-[#0f3d2e]">
                      {mat.type} · {mat.provider}
                    </span>
                    <h3 className="mt-3 font-sans text-base font-bold text-[#0f3d2e]">{mat.title}</h3>
                    <p className="mt-1 text-xs text-slate-600">{mat.description}</p>
                    <p className="mt-2.5 flex items-center gap-1.5 rounded-lg bg-[#f2f7f4] px-2.5 py-1.5 text-xs font-medium text-[#0f3d2e]">
                      <UserCheck className="h-3.5 w-3.5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                      <span>
                        {mat.uploader_remark ||
                          `Uploaded by ${mat.uploaded_by_name || 'Faculty'}${mat.uploaded_by_role ? ` (${mat.uploaded_by_role})` : ''}`}
                      </span>
                    </p>
                  </div>
                  <span className="mt-4 inline-flex items-center gap-1.5 text-xs font-bold text-[#1a5c45]">
                    Open / Download <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                  </span>
                </a>
              ))}
            </div>
          </RevealSection>
        )}
      </div>
    </PageTransition>
  );
}
