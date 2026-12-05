import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { CheckCircle2, ChevronRight, Mail, MapPin, Phone, Send, Smartphone } from 'lucide-react';
import { COLLEGE_INFO } from '../data/collegeData';
import { fetchApi } from '../lib/api';
import { PageTransition } from '../components/MotionPrimitives';

export default function ContactPage() {
  const [csrfToken, setCsrfToken] = useState('');
  const [form, setForm] = useState({
    full_name: '',
    email: '',
    phone: '',
    topic: 'general',
    message: '',
    website: '',
  });
  const [submitting, setSubmitting] = useState(false);
  const [status, setStatus] = useState({ type: '', text: '' });
  const [fieldErrors, setFieldErrors] = useState({});

  useEffect(() => {
    fetchApi('session')
      .then((res) => {
        if (res?.csrf_token) setCsrfToken(res.csrf_token);
      })
      .catch(() => {});
  }, []);

  async function handleSubmit(e) {
    e.preventDefault();
    setSubmitting(true);
    setStatus({ type: '', text: '' });
    setFieldErrors({});
    try {
      const res = await fetchApi(
        'contact',
        {},
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ ...form, csrf_token: csrfToken }),
        }
      );
      if (res.ok) {
        setStatus({ type: 'success', text: res.message });
        setForm({ full_name: '', email: '', phone: '', topic: 'general', message: '', website: '' });
      } else {
        setFieldErrors(res.errors || {});
        setStatus({ type: 'error', text: res.message || 'Please check your input.' });
      }
    } catch {
      setStatus({ type: 'error', text: 'Unable to submit right now. Please contact 0496-2524920.' });
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <PageTransition>
      <div className="bg-[#0f3d2e] py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <nav className="mb-3 flex items-center gap-2 text-xs text-emerald-200" aria-label="Breadcrumb">
            <Link to="/" className="hover:text-white">Home</Link>
            <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Contact Us</span>
          </nav>
          <h1 className="font-serif text-4xl sm:text-5xl">Contact College Office</h1>
          <p className="mt-3 max-w-2xl text-emerald-100/85">
            Reach Model Polytechnic College, Vadakara for admissions, academic enquiries, and campus visits.
          </p>
        </div>
      </div>

      <div className="mx-auto grid max-w-7xl gap-8 px-4 py-14 sm:px-6 lg:grid-cols-12 lg:px-8">
        <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs sm:p-8 lg:col-span-7">
          <h2 className="font-serif text-3xl text-[#0f3d2e]">Send an Enquiry</h2>
          <p className="mt-1 text-sm text-slate-500">Submitted directly to the college portal backend.</p>

          {status.text && (
            <div
              role="status"
              aria-live="polite"
              className={`mt-4 flex items-start gap-2.5 rounded-xl border p-4 text-sm ${
                status.type === 'success'
                  ? 'border-emerald-300 bg-emerald-50 text-emerald-900'
                  : 'border-red-300 bg-red-50 text-red-900'
              }`}
            >
              {status.type === 'success' && <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />}
              <span>{status.text}</span>
            </div>
          )}

          <form onSubmit={handleSubmit} className="mt-6 space-y-4">
            <input
              type="text"
              name="website"
              value={form.website}
              onChange={(e) => setForm({ ...form, website: e.target.value })}
              tabIndex={-1}
              aria-hidden="true"
              className="hidden"
            />
            <div>
              <label htmlFor="c-name" className="mb-1 block text-sm font-semibold text-slate-800">
                Full Name *
              </label>
              <input
                id="c-name"
                type="text"
                required
                minLength={2}
                value={form.full_name}
                onChange={(e) => setForm({ ...form, full_name: e.target.value })}
                aria-invalid={fieldErrors.full_name ? 'true' : undefined}
                className="min-h-[46px] w-full rounded-xl border border-slate-300 px-3.5 text-sm"
              />
              {fieldErrors.full_name && <p className="mt-1 text-xs text-red-700">{fieldErrors.full_name}</p>}
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="c-email" className="mb-1 block text-sm font-semibold text-slate-800">
                  Email Address *
                </label>
                <input
                  id="c-email"
                  type="email"
                  required
                  value={form.email}
                  onChange={(e) => setForm({ ...form, email: e.target.value })}
                  aria-invalid={fieldErrors.email ? 'true' : undefined}
                  className="min-h-[46px] w-full rounded-xl border border-slate-300 px-3.5 text-sm"
                />
                {fieldErrors.email && <p className="mt-1 text-xs text-red-700">{fieldErrors.email}</p>}
              </div>
              <div>
                <label htmlFor="c-phone" className="mb-1 block text-sm font-semibold text-slate-800">
                  Phone (Optional)
                </label>
                <input
                  id="c-phone"
                  type="tel"
                  value={form.phone}
                  onChange={(e) => setForm({ ...form, phone: e.target.value })}
                  className="min-h-[46px] w-full rounded-xl border border-slate-300 px-3.5 text-sm"
                />
              </div>
            </div>

            <div>
              <label htmlFor="c-topic" className="mb-1 block text-sm font-semibold text-slate-800">
                Enquiry Topic *
              </label>
              <select
                id="c-topic"
                value={form.topic}
                onChange={(e) => setForm({ ...form, topic: e.target.value })}
                className="min-h-[46px] w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm"
              >
                <option value="general">General Enquiry</option>
                <option value="admissions">Admissions &amp; Diploma Programmes</option>
                <option value="departments">Department / Academic Information</option>
                <option value="principal">Principal’s Office &amp; Administration</option>
                <option value="placement">Training &amp; Placement Cell</option>
              </select>
            </div>

            <div>
              <label htmlFor="c-msg" className="mb-1 block text-sm font-semibold text-slate-800">
                Message *
              </label>
              <textarea
                id="c-msg"
                rows={4}
                required
                minLength={10}
                value={form.message}
                onChange={(e) => setForm({ ...form, message: e.target.value })}
                aria-invalid={fieldErrors.message ? 'true' : undefined}
                className="w-full rounded-xl border border-slate-300 p-3.5 text-sm"
              />
              {fieldErrors.message && <p className="mt-1 text-xs text-red-700">{fieldErrors.message}</p>}
            </div>

            <button
              type="submit"
              disabled={submitting}
              className="inline-flex min-h-[46px] items-center gap-2 rounded-xl bg-[#1a5c45] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#0f3d2e] disabled:opacity-60"
            >
              <Send className="h-4 w-4" aria-hidden="true" />
              {submitting ? 'Sending…' : 'Send Enquiry'}
            </button>
          </form>
        </div>

        <aside className="space-y-5 lg:col-span-5">
          <div className="rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs space-y-4">
            <h2 className="font-serif text-2xl text-[#0f3d2e]">Official Contact Details</h2>
            <p className="flex items-start gap-3 text-sm text-slate-600">
              <MapPin className="mt-0.5 h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
              <span>{COLLEGE_INFO.addressLine1}, {COLLEGE_INFO.addressLine2}</span>
            </p>
            <p className="flex items-center gap-3 text-sm text-slate-600">
              <Phone className="h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
              <a href="tel:04962524920" className="font-semibold text-[#0f3d2e]">{COLLEGE_INFO.phone}</a>
            </p>
            <p className="flex items-center gap-3 text-sm text-slate-600">
              <Smartphone className="h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
              <a href="tel:8547005079" className="font-semibold text-[#0f3d2e]">{COLLEGE_INFO.mobile}</a>
            </p>
            <p className="flex items-center gap-3 text-sm text-slate-600">
              <Mail className="h-5 w-5 shrink-0 text-[#1a5c45]" aria-hidden="true" />
              <a href={`mailto:${COLLEGE_INFO.email}`} className="font-semibold text-[#0f3d2e]">{COLLEGE_INFO.email}</a>
            </p>
          </div>
          <div className="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-xs">
            <iframe
              title="MPTC Vadakara Google Map"
              src="https://maps.google.com/maps?q=Model+Polytechnic+College+Vadakara&t=&z=15&ie=UTF8&iwloc=&output=embed"
              className="h-72 w-full border-0"
              loading="lazy"
            />
          </div>
        </aside>
      </div>
    </PageTransition>
  );
}
