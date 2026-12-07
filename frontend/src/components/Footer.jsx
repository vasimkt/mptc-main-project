import { Link } from 'react-router-dom';
import { motion, useReducedMotion } from 'framer-motion';
import { ExternalLink, Mail, MapPin, Phone, Smartphone } from 'lucide-react';
import { COLLEGE_INFO } from '../data/collegeData';
import { appUrl } from '../lib/api';

export default function Footer() {
  const prefersReduced = useReducedMotion();
  return (
    <motion.footer
      data-surface="dark"
      initial={prefersReduced ? false : { opacity: 0, y: 12 }}
      whileInView={{ opacity: 1, y: 0 }}
      viewport={{ once: true, amount: 0.06 }}
      transition={{ duration: prefersReduced ? 0 : 0.38, ease: [0.22, 1, 0.36, 1] }}
      className="bg-[#08271d] text-emerald-100/80"
    >
      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:grid-cols-4 lg:px-8">
        <div>
          <div className="flex items-start gap-3.5">
            <img
              src={appUrl('assets/college-logo.png')}
              alt="Model Polytechnic College Logo"
              className="h-14 w-14 shrink-0 rounded-xl bg-white p-1.5 object-contain shadow-sm"
              loading="lazy"
            />
            <div>
              <h3 className="font-sans text-base font-bold text-white">
                {COLLEGE_INFO.name}
              </h3>
              <p className="mt-1 text-xs leading-relaxed text-emerald-200/80">
                Managed by IHRD, Government of Kerala. Approved by AICTE &amp; affiliated to BTE Kerala.
              </p>
            </div>
          </div>
          <div className="mt-5 overflow-hidden rounded-xl border border-white/15 bg-black/20">
            <iframe
              title="Model Polytechnic College Vadakara Campus Map"
              src="https://maps.google.com/maps?q=Model+Polytechnic+College+Vadakara&t=&z=15&ie=UTF8&iwloc=&output=embed"
              className="h-36 w-full border-0"
              loading="lazy"
            />
          </div>
        </div>

        <div>
          <h4 className="mb-4 inline-block border-b-2 border-[#c99a45] pb-1.5 text-xs font-bold tracking-wider text-white uppercase">
            Explore
          </h4>
          <ul className="space-y-2.5 text-sm">
            <li><Link to="/" className="transition hover:text-white">Home</Link></li>
            <li><Link to="/question-banks" className="transition hover:text-white">Question Banks &amp; Notes</Link></li>
            <li><Link to="/about-us" className="transition hover:text-white">About Us</Link></li>
            <li><Link to="/administration-info" className="transition hover:text-white">Administration</Link></li>
            <li><Link to="/departments-info" className="transition hover:text-white">Departments &amp; Labs</Link></li>
            <li><Link to="/contact-us" className="transition hover:text-white">Contact Us</Link></li>
          </ul>
        </div>

        <div>
          <h4 className="mb-4 inline-block border-b-2 border-[#c99a45] pb-1.5 text-xs font-bold tracking-wider text-white uppercase">
            Departments &amp; Portals
          </h4>
          <ul className="space-y-2.5 text-sm">
            <li><Link to="/department/ce" className="transition hover:text-white">Computer Engineering</Link></li>
            <li><Link to="/department/bme" className="transition hover:text-white">Biomedical Engineering</Link></li>
            <li><Link to="/department/che" className="transition hover:text-white">Computer Hardware</Link></li>
            <li><Link to="/department/ele" className="transition hover:text-white">Electronics Engineering</Link></li>
            <li><Link to="/department/eee" className="transition hover:text-white">Electrical &amp; Electronics</Link></li>
            <li className="pt-1">
              <a
                href={appUrl('login/teacher-login.php')}
                className="inline-flex items-center gap-1.5 font-semibold text-emerald-200 transition hover:text-white"
              >
                Faculty &amp; Student Login <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
              </a>
            </li>
          </ul>
        </div>

        <div>
          <h4 className="mb-4 inline-block border-b-2 border-[#c99a45] pb-1.5 text-xs font-bold tracking-wider text-white uppercase">
            Location &amp; Contact
          </h4>
          <ul className="space-y-3 text-sm">
            <li className="flex items-start gap-2.5">
              <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-emerald-300" aria-hidden="true" />
              <span>{COLLEGE_INFO.addressLine1},<br />{COLLEGE_INFO.addressLine2}</span>
            </li>
            <li className="flex items-center gap-2.5">
              <Phone className="h-4 w-4 shrink-0 text-emerald-300" aria-hidden="true" />
              <a href="tel:04962524920" className="transition hover:text-white">{COLLEGE_INFO.phone}</a>
            </li>
            <li className="flex items-center gap-2.5">
              <Smartphone className="h-4 w-4 shrink-0 text-emerald-300" aria-hidden="true" />
              <a href="tel:8547005079" className="transition hover:text-white">{COLLEGE_INFO.mobile}</a>
            </li>
            <li className="flex items-center gap-2.5">
              <Mail className="h-4 w-4 shrink-0 text-emerald-300" aria-hidden="true" />
              <a href={`mailto:${COLLEGE_INFO.email}`} className="transition hover:text-white">{COLLEGE_INFO.email}</a>
            </li>
          </ul>
        </div>
      </div>

      <div className="border-t border-white/10 py-5 text-center text-xs text-emerald-200/60">
        © {new Date().getFullYear()} Model Polytechnic College, Vadakara · Managed by IHRD, Government of Kerala
      </div>
    </motion.footer>
  );
}
