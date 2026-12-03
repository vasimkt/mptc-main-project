# Technology Stack

## Overview
This document outlines the technology stack for the Model Polytechnic College, Vadakara web application. The stack is designed for strong SEO, type safety, developer productivity, and scalable architecture.

---

## Frontend: Next.js (React + TypeScript)

**Framework:** Next.js 14+ (App Router)
**Language:** TypeScript (strict mode)
**UI Library:** React 18+

### Why Next.js?
- **Server-Side Rendering (SSR) & Static Site Generation (SSG):** Critical for public-facing pages (admissions, department info, faculty profiles, course catalogs) to achieve strong SEO and fast initial page loads.
- **React Server Components (RSC):** Reduce client-side JavaScript bundle size; fetch data directly in components without API layers.
- **Route Handlers / Server Actions:** Unified full-stack development—API endpoints and form mutations co-located with UI.
- **Image Optimization:** Built-in `next/image` for responsive, lazy-loaded images (campus photos, department imagery).
- **Internationalization (i18n):** Built-in routing support for future multi-language needs.
- **Middleware:** Auth guards, redirects, logging at the edge.

### Key Libraries
| Category | Library |
|----------|---------|
| Styling | Tailwind CSS + CSS Variables (design tokens) |
| UI Components | Radix UI / shadcn/ui (accessible, unstyled primitives) |
| Forms | React Hook Form + Zod (schema validation) |
| Data Fetching | TanStack Query (client) / Native `fetch` with `next: { revalidate }` (server) |
| State | Zustand (lightweight global) / React Context (scoped) |
| Animation | Framer Motion |
| Icons | Lucide React |
| Date/Time | date-fns / Day.js |
| Charts | Recharts / Tremor |

### Project Structure (Frontend)
```
src/
├── app/                    # Next.js App Router pages & layouts
│   ├── (public)/           # Public route group (marketing, admissions, departments)
│   ├── (auth)/             # Auth route group (login, register, password reset)
│   ├── (dashboard)/        # Protected route group (student, teacher, parent, admin portals)
│   ├── api/                # Route handlers (REST endpoints, webhooks)
│   └── actions/            # Server Actions (form mutations, data revalidation)
├── components/
│   ├── ui/                 # shadcn/ui primitive components
│   ├── shared/             # Cross-feature components (Navbar, Footer, Breadcrumbs)
│   ├── public/             # Marketing/components (Hero, DeptCard, Testimonials)
│   ├── dashboard/          # Portal components (Tables, Charts, Forms, Calendars)
│   └── forms/              # Reusable form components
├── lib/
│   ├── db/                 # Database client (Drizzle/Prisma) & schema
│   ├── auth/               # Auth configuration (NextAuth.js / custom)
│   ├── utils/              # Helpers (cn, formatting, validation)
│   └── constants/          # Enums, config, routes
├── hooks/                  # Custom React hooks
├── types/                  # Shared TypeScript types (mirrors DB schema)
├── styles/                 # Global CSS, Tailwind config
└── middleware.ts           # Auth, i18n, security headers
```

---

## Backend: Node.js (Next.js Native + Optional Dedicated API)

### Option A: Next.js Native (Recommended for MVP)
- **Route Handlers (`app/api/...`):** RESTful endpoints for webhooks, third-party integrations, file uploads.
- **Server Actions:** Form submissions, mutations (enrollments, grade entry, timetable updates) with automatic revalidation.
- **Middleware:** JWT verification, role-based access control (RBAC), rate limiting.
- **Edge Runtime:** Lightweight auth checks, geo-based redirects.

### Option B: Dedicated API (Fastify / Express / NestJS)
Use when:
- Complex business logic warrants separate deployment/scaling.
- Team prefers explicit API layer (OpenAPI/Swagger generation).
- Microservices or polyglot future.

**Recommended:** **Fastify** — high performance, TypeScript-first, plugin ecosystem.
- **NestJS** if enterprise structure (DI, modules, guards) is preferred.

### Shared Patterns (Both Options)
| Concern | Solution |
|---------|----------|
| Validation | Zod schemas (shared with frontend) |
| Error Handling | Standardized `AppError` classes + global handler |
| Logging | Pino (structured JSON logs) |
| Observability | OpenTelemetry + Sentry / Datadog |
| Rate Limiting | `@fastify/rate-limit` / Next.js middleware |
| CORS | Configurable per environment |

---

## Database: PostgreSQL + ORM (Drizzle ORM / Prisma)

### Why PostgreSQL?
- **Relational Integrity:** Students, faculty, courses, enrollments, grades, timetables are naturally relational with foreign keys, cascading, constraints.
- **Advanced Types:** `jsonb` for flexible metadata (timetable slots, dynamic form fields), arrays, `tsvector` for full-text search.
- **Reliability:** ACID compliance, mature ecosystem, point-in-time recovery.
- **Extensions:** PostGIS (campus mapping), `pg_trgm` (fuzzy search), `uuid-ossp`.

### ORM Comparison

| Feature | Drizzle ORM | Prisma |
|---------|-------------|--------|
| Type Safety | ✅ Excellent (inferred from schema) | ✅ Excellent (generated client) |
| Bundle Size | ~100KB | ~2-3MB (client) |
| Performance | Near-raw SQL, no overhead | Query engine overhead |
| Migration | SQL-based, version-controlled | Prisma Migrate (DSL) |
| Learning Curve | Low (SQL-like) | Medium (DSL) |
| Relations | Explicit joins | Implicit (nested reads) |
| Raw SQL | First-class | `$queryRaw` |

**Recommendation:** **Drizzle ORM** — lighter, faster, SQL-native, better for teams comfortable with SQL. Use **Prisma** if team prefers higher abstraction and visual schema management.

### Schema Overview (Core Entities)
```sql
-- Users & Auth
users (id, email, password_hash, role, status, created_at)
roles (id, name, permissions) -- ADMIN, TEACHER, STUDENT, PARENT

-- Academic Structure
departments (id, code, name, description, head_id)
programs (id, department_id, code, name, duration_semesters)
semesters (id, program_id, number, start_date, end_date)
courses (id, program_id, semester_id, code, name, credits, type)
sections (id, course_id, semester_id, section_code, teacher_id, capacity)

-- People
students (id, user_id, roll_number, program_id, current_semester, admission_date, status)
teachers (id, user_id, employee_id, department_id, designation, joining_date)
parents (id, user_id, student_id, relationship, phone, address)

-- Enrollment & Academics
enrollments (id, student_id, section_id, enrolled_at, status)
grades (id, enrollment_id, assessment_type, marks_obtained, max_marks, graded_at, graded_by)
attendance (id, enrollment_id, date, status, marked_by, marked_at)

-- Timetable
timetable_slots (id, section_id, day_of_week, start_time, end_time, room_id, course_id, teacher_id)
rooms (id, building, room_number, capacity, type, equipment)

-- Examinations
exam_schedules (id, program_id, semester_id, course_id, date, start_time, end_time, room_id)
results (id, enrollment_id, exam_schedule_id, marks, grade, published_at)

-- Notices & Communication
notices (id, title, content, audience_roles, published_by, published_at, expires_at)
```

### Database Access Pattern
```typescript
// lib/db/index.ts
import { drizzle } from 'drizzle-orm/node-postgres';
import { Pool } from 'pg';
import * as schema from './schema';

const pool = new Pool({ connectionString: process.env.DATABASE_URL });
export const db = drizzle(pool, { schema });

// Repository pattern for complex queries
// lib/repositories/student.repository.ts
export const studentRepository = {
  findByRollNumber: (roll: string) => db.query.students.findFirst({ where: eq(students.rollNumber, roll) }),
  findWithEnrollments: (studentId: string) => db.query.students.findFirst({
    where: eq(students.id, studentId),
    with: { enrollments: { with: { section: { with: { course: true } } } } }
  }),
  // ...
};
```

---

## Authentication & Authorization

### Authentication: NextAuth.js (Auth.js v5)
- **Providers:** Credentials (email/password), Google/Microsoft OAuth (staff), Magic Link (students).
- **Session:** JWT (stateless) with short expiry + refresh token rotation.
- **Middleware:** Protects `(dashboard)/` routes, redirects unauthenticated users.

### Authorization: Role-Based Access Control (RBAC)
```typescript
// lib/auth/permissions.ts
export const permissions = {
  admin: ['*'],
  teacher: ['grades:write', 'attendance:write', 'timetable:read', 'notices:write'],
  student: ['grades:read:self', 'attendance:read:self', 'timetable:read:self', 'enrollment:write:self'],
  parent: ['grades:read:child', 'attendance:read:child', 'notices:read'],
} as const;

export function hasPermission(role: Role, action: string): boolean {
  const perms = permissions[role];
  return perms.includes('*') || perms.includes(action);
}
```

---

## DevOps & Deployment

| Layer | Tool/Service |
|-------|--------------|
| Container | Docker (multi-stage: builder → runner) |
| Orchestration | Docker Compose (dev) / Kubernetes / Vercel (frontend) |
| Database | Managed PostgreSQL (Neon, Supabase, AWS RDS, Railway) |
| CI/CD | GitHub Actions (lint, typecheck, test, build, deploy) |
| Preview Deployments | Vercel Preview / GitHub Codespaces |
| Secrets | 1Password / GitHub Environments / Vault |
| Monitoring | Sentry (errors), Vercel Analytics / PostHog (product), Pino + Loki (logs) |
| Caching | Vercel Edge Cache / Redis (Upstash) for session/data caching |

### Environment Variables
```env
# Database
DATABASE_URL="postgresql://user:pass@host:5432/mptc?sslmode=require"

# Auth
AUTH_SECRET="generated-openssl-rand-base64-32"
NEXTAUTH_URL="https://mptc-vadakara.edu.in"

# OAuth (optional)
GOOGLE_CLIENT_ID=""
GOOGLE_CLIENT_SECRET=""
MICROSOFT_CLIENT_ID=""
MICROSOFT_CLIENT_SECRET=""

# Email (notices, password reset)
SMTP_HOST=""
SMTP_PORT="587"
SMTP_USER=""
SMTP_PASS=""
EMAIL_FROM="noreply@mptc-vadakara.edu.in"

# File Storage (prospectus, certificates)
AWS_S3_BUCKET=""
AWS_S3_REGION=""
AWS_ACCESS_KEY_ID=""
AWS_SECRET_ACCESS_KEY=""

# Feature Flags
NEXT_PUBLIC_ENABLE_ONLINE_ADMISSION="true"
NEXT_PUBLIC_ENABLE_PARENT_PORTAL="true"
```

---

## Development Workflow

### Prerequisites
- Node.js 20+ (LTS)
- pnpm 9+ (fast, disk-efficient)
- Docker Desktop (for local Postgres)
- VS Code + Extensions: Biome/ESLint, Tailwind CSS IntelliSense, Prisma/Drizzle

### Commands
```bash
# Install deps
pnpm install

# Start dev (Next.js + Postgres via Docker)
pnpm dev

# Database
pnpm db:generate   # Drizzle: generate types from schema
pnpm db:push       # Drizzle: push schema to DB (dev)
pnpm db:migrate    # Drizzle: run migrations (prod)
pnpm db:studio     # Drizzle Studio / Prisma Studio

# Quality
pnpm lint          # Biome/ESLint
pnpm typecheck     # tsc --noEmit
pnpm test          # Vitest (unit) + Playwright (e2e)
pnpm format        # Biome/Prettier

# Build
pnpm build         # Production build
pnpm start         # Run production server
```

---

## Migration Strategy (from Current PHP)

| Phase | Scope | Approach |
|-------|-------|----------|
| **1. Foundation** | Auth, DB, Core UI, Public Pages | Build Next.js app alongside PHP; proxy `/` to PHP, new routes to Next.js |
| **2. Public Portal** | Admissions, Departments, Notices, Contact | Migrate marketing/informational pages to Next.js (SSG/ISR) |
| **3. Student Portal** | Profile, Timetable, Grades, Attendance, Enrollment | Build `(dashboard)/student` with SSR + Server Actions |
| **4. Teacher Portal** | Grade Entry, Attendance, Timetable, Notices | Build `(dashboard)/teacher` with role guards |
| **5. Admin Portal** | User Mgmt, Academic Setup, Reports, Analytics | Build `(dashboard)/admin` with RBAC |
| **6. Parent Portal** | Child's Grades, Attendance, Notices | Build `(dashboard)/parent` |
| **7. Cutover** | Decommission PHP | Switch DNS, monitor, remove legacy |

---

## Decision Log (ADR)

| Date | Decision | Rationale |
|------|----------|-----------|
| 2026-12-03 | Next.js App Router over Pages Router | RSC, Server Actions, better SEO, future-proof |
| 2026-12-03 | Drizzle ORM over Prisma | Performance, bundle size, SQL-native, team familiarity |
| 2026-12-03 | NextAuth.js for auth | Battle-tested, Next.js integration, multiple providers |
| 2026-12-03 | Tailwind CSS + shadcn/ui | Design system consistency, accessibility, low maintenance |
| 2026-12-03 | PostgreSQL over MySQL | JSONB, full-text search, advanced indexing, reliability |

---

## References
- [Next.js Documentation](https://nextjs.org/docs)
- [Drizzle ORM Documentation](https://orm.drizzle.team/)
- [NextAuth.js Documentation](https://next-auth.js.org/)
- [Tailwind CSS](https://tailwindcss.com/)
- [shadcn/ui](https://ui.shadcn.com/)
- [PostgreSQL Documentation](https://www.postgresql.org/docs/)