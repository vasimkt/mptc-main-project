import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
  ChevronRight,
  Cloud,
  ExternalLink,
  FileText,
  FolderOpen,
  Search,
  UploadCloud,
  UserCheck,
} from 'lucide-react';
import { appUrl, fetchApi } from '../lib/api';
import { PageTransition } from '../components/MotionPrimitives';

export default function ResourcesPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [dept, setDept] = useState(searchParams.get('dept') || '');
  const [sem, setSem] = useState(searchParams.get('sem') || '0');
  const [type, setType] = useState(searchParams.get('type') || '');
  const [query, setQuery] = useState(searchParams.get('q') || '');

  const [items, setItems] = useState([]);
  const [departments, setDepartments] = useState({
    BM: 'Biomedical Engineering',
    CT: 'Computer Engineering',
    CG: 'Computer Science & Technology',
    EL: 'Electronics Engineering',
    EE: 'Electrical & Electronics Engineering',
  });
  const [driveLinks, setDriveLinks] = useState({
    google_drive: 'https://drive.google.com/drive/folders/',
    onedrive: 'https://onedrive.live.com/',
  });
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;
    setLoading(true);
    fetchApi('materials', { dept, sem, type, q: query })
      .then((res) => {
        if (!active || !res?.ok) return;
        setItems(res.items || []);
        if (res.departments) setDepartments(res.departments);
        if (res.drive_links) setDriveLinks(res.drive_links);
      })
      .catch(() => {})
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [dept, sem, type, query]);

  function handleReset() {
    setDept('');
    setSem('0');
    setType('');
    setQuery('');
    setSearchParams({});
  }

  return (
    <PageTransition>
      <div className="bg-[#0f3d2e] py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-3 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Question Banks &amp; Notes</span>
          </nav>
          <h1 className="font-serif text-4xl sm:text-5xl">Question Banks &amp; Study Notes</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/85">
            Browse lecture notes, BTE previous question papers, and lab manuals shared by MPTC
            Vadakara faculty via Google Drive and OneDrive.
          </p>

          <div className="mt-6 flex flex-wrap gap-3">
            <a
              href={driveLinks.google_drive}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-[#0f3d2e] shadow-[0_6px_18px_-6px_rgba(4,18,13,0.4)] transition hover:-translate-y-0.5 hover:bg-[#edf5f0]"
            >
              <Cloud className="h-4 w-4 text-[#1a5c45]" aria-hidden="true" />
              Google Drive Repository
              <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
            </a>
            <a
              href={driveLinks.onedrive}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-white/25 bg-[#124534]/85 px-4 py-2.5 text-sm font-semibold text-white shadow-2xs transition hover:-translate-y-0.5 hover:border-white/45 hover:bg-[#1a5c45]"
            >
              <FileText className="h-4 w-4 text-[#b8e2cc]" aria-hidden="true" />
              OneDrive Study Archive
              <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
            </a>
            <a
              href={appUrl('login/teacher-login.php')}
              className="inline-flex items-center gap-2 rounded-xl bg-[#e67e22] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#cf6d17]"
            >
              <UploadCloud className="h-4 w-4" aria-hidden="true" />
              Faculty: Upload Materials
            </a>
          </div>
        </div>
      </div>

      <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        {/* Filters */}
        <search className="block rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div>
              <label htmlFor="rf-dept" className="mb-1 block text-xs font-bold text-slate-600 uppercase">
                Department
              </label>
              <select
                id="rf-dept"
                value={dept}
                onChange={(e) => setDept(e.target.value)}
                className="min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm"
              >
                <option value="">All Departments</option>
                {Object.entries(departments).map(([dCode, dName]) => (
                  <option key={dCode} value={dCode}>
                    {dCode} — {dName}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label htmlFor="rf-sem" className="mb-1 block text-xs font-bold text-slate-600 uppercase">
                Semester
              </label>
              <select
                id="rf-sem"
                value={sem}
                onChange={(e) => setSem(e.target.value)}
                className="min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm"
              >
                <option value="0">All Semesters</option>
                {[1, 2, 3, 4, 5, 6].map((s) => (
                  <option key={s} value={String(s)}>
                    Semester {s}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label htmlFor="rf-type" className="mb-1 block text-xs font-bold text-slate-600 uppercase">
                Material Type
              </label>
              <select
                id="rf-type"
                value={type}
                onChange={(e) => setType(e.target.value)}
                className="min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm"
              >
                <option value="">All Types</option>
                <option value="Question Bank">Question Bank</option>
                <option value="Study Notes">Study Notes</option>
                <option value="Lab Manual">Lab Manual</option>
                <option value="Solved Paper">Solved Paper</option>
              </select>
            </div>

            <div>
              <label htmlFor="rf-q" className="mb-1 block text-xs font-bold text-slate-600 uppercase">
                Search Keyword
              </label>
              <div className="relative">
                <Search className="pointer-events-none absolute top-3.5 left-3 h-4 w-4 text-slate-400" aria-hidden="true" />
                <input
                  id="rf-q"
                  type="search"
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder="Code or title..."
                  className="min-h-[44px] w-full rounded-xl border border-slate-300 bg-white pr-3 pl-9 text-sm"
                />
              </div>
            </div>

            <div className="flex items-end">
              <button
                type="button"
                onClick={handleReset}
                className="min-h-[44px] w-full rounded-xl border border-emerald-950/15 bg-[#f5f7f6] px-4 text-sm font-semibold text-[#0f3d2e] transition hover:bg-[#e7f2ec]"
              >
                Reset Filters
              </button>
            </div>
          </div>
        </search>

        {/* Results */}
        <div className="mt-8">
          <h2 className="font-serif text-2xl text-[#0f3d2e]">
            {loading ? 'Loading resources…' : `Available Materials (${items.length})`}
          </h2>

          {!loading && items.length === 0 ? (
            <div className="mt-4 rounded-2xl border border-emerald-950/10 bg-white p-8 text-center text-slate-600">
              <FolderOpen className="mx-auto mb-2 h-8 w-8 text-emerald-700" aria-hidden="true" />
              <p>No materials match your filter criteria. Try resetting filters or open Google Drive / OneDrive above.</p>
            </div>
          ) : (
            <div className="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
              {items.map((mat) => (
                <article
                  key={mat.id}
                  className="flex flex-col justify-between rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs transition hover:-translate-y-1 hover:border-[#1a5c45] hover:shadow-md"
                >
                  <div>
                    <div className="flex items-center justify-between gap-2 text-xs font-bold">
                      <span className="rounded-full bg-[#e7f2ec] px-2.5 py-0.5 text-[#0f3d2e]">
                        {mat.type}
                      </span>
                      <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-blue-700">
                        {mat.provider}
                      </span>
                    </div>
                    <h3 className="mt-3 font-sans text-base font-bold text-[#0f3d2e]">{mat.title}</h3>
                    <p className="mt-1 text-xs font-semibold text-emerald-700">
                      {mat.department} · Semester {mat.semester}
                      {mat.subject_code ? ` · ${mat.subject_code}` : ''}
                    </p>
                    {mat.description && (
                      <p className="mt-2 text-sm text-slate-600">{mat.description}</p>
                    )}
                    <div className="mt-3 flex items-center gap-2 rounded-lg border border-emerald-950/10 bg-[#f2f7f4] px-3 py-1.5 text-xs font-medium text-[#0f3d2e]">
                      <UserCheck className="h-3.5 w-3.5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
                      <span>
                        {mat.uploader_remark ||
                          `Uploaded by ${mat.uploaded_by_name || 'Faculty'}${mat.uploaded_by_role ? ` (${mat.uploaded_by_role})` : ''}`}
                      </span>
                    </div>
                  </div>
                  <div className="mt-4 flex items-center justify-between border-t border-emerald-950/8 pt-3">
                    <span className="text-[11px] font-medium text-slate-500">
                      {mat.created_at ? mat.created_at.slice(0, 10) : 'Verified Resource'}
                    </span>
                    <a
                      href={mat.url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1.5 rounded-lg bg-[#1a5c45] px-3.5 py-2 text-xs font-bold text-white transition hover:bg-[#0f3d2e]"
                    >
                      View / Download <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                    </a>
                  </div>
                </article>
              ))}
            </div>
          )}
        </div>
      </div>
    </PageTransition>
  );
}
