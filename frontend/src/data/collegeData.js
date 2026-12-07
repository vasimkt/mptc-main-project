export const COLLEGE_INFO = {
  name: 'Model Polytechnic College, Vadakara',
  shortName: 'MPTC Vadakara',
  managedBy: 'Institute of Human Resources Development (Govt. of Kerala)',
  affiliation: 'Affiliated to Board of Technical Education, Kerala · Approved by AICTE',
  established: 1988,
  addressLine1: 'Cherusseri Road, Nut Street PO',
  addressLine2: 'Vadakara – 673104, Kozhikode, Kerala',
  phone: '0496-2524920',
  mobile: '8547005079',
  email: 'mptvadakara.ihrd@gmail.com',
  principal: {
    name: 'Deepa M Kuruvilla',
    designation: 'Principal',
    photoUrl: 'https://mptcvadakara.ac.in/staff/principal.jpg',
    fallbackPhoto: 'assets/college-building.webp',
    quote:
      'When we dream together with discipline, curiosity, and practical skill, it is the beginning of real engineering success.',
    paragraphs: [
      'It gives me immense pleasure to extend my warm greetings to all from our institution. We believe every student carries the promise of a bright future. Our college is committed to providing quality technical education that equips students with practical skills, strong values, and the confidence to face the challenges of a rapidly evolving world.',
      'At our institution, education goes beyond textbooks. We focus on nurturing innovation, critical thinking, and hands-on learning through modern laboratories, experienced faculty, and industry-oriented training.',
      'We encourage our students to make the most of every opportunity across academics, co-curricular activities, and skill development programs. Discipline, dedication, and continuous learning remain the pillars of lasting success.',
    ],
  },
};

export const FALLBACK_DEPARTMENTS = [
  {
    code: 'BM',
    slug: 'bme',
    name: 'Biomedical Engineering',
    tagline:
      'Connecting engineering principles with medical instrumentation, clinical equipment maintenance, and healthcare technology.',
    image: 'departments/bme-image.webp',
    php_href: 'departments/bme.php',
    highlights: [
      'Medical Instrumentation & Imaging',
      'Clinical Equipment Maintenance',
      'Biosignal Processing',
      'Hospital Standards & Safety',
    ],
    vision:
      'To cater quality biomedical engineers who bridge the gap between medical science and engineering and impart research excellence for healthcare solutions.',
    mission: [
      'Develop knowledge, technical skills, innovation and analytical thinking in Biomedical Engineering.',
      'Encourage hands-on skill implementation in hospital instrumentation and clinical maintenance.',
      'Build industry partnerships and socially responsible engineering professionals.',
    ],
    subject_count: 37,
    lab_count: 1,
  },
  {
    code: 'CT',
    slug: 'ce',
    name: 'Computer Engineering',
    tagline:
      'Core software development, database systems, operating systems, computer networks, mobile computing, and web technologies.',
    image: 'departments/ce-image.webp',
    php_href: 'departments/ce.php',
    highlights: [
      'Software Engineering & Testing',
      'DBMS & Web Programming',
      'Operating Systems & Linux',
      'Computer Networks & IoT',
    ],
    vision:
      'To cultivate proficient technical individuals in Computer Engineering with scientific knowledge and skills to tackle global challenges responsibly.',
    mission: [
      'Deliver high-quality technical education combining programming theory and lab practice.',
      'Collaborate with software and IT industry partners to keep skills current.',
      'Foster ethics, teamwork, and social responsibility among diploma graduates.',
    ],
    subject_count: 43,
    lab_count: 2,
  },
  {
    code: 'CG',
    slug: 'che',
    name: 'Computer Science & Hardware',
    tagline:
      'Computer architecture, microprocessor systems, hardware maintenance, cloud infrastructure, and cybersecurity fundamentals.',
    image: 'departments/che-image.webp',
    php_href: 'departments/che.php',
    highlights: [
      'Microprocessor Architecture',
      'Hardware & Peripherals',
      'Cloud & Linux Administration',
      'Cybersecurity Fundamentals',
    ],
    vision:
      'To shape skilled computer hardware and systems professionals capable of designing, maintaining, and securing modern computing infrastructure.',
    mission: [
      'Provide strong foundations in computer architecture, networking, and embedded systems.',
      'Train students through diagnostic hardware labs and system administration workshops.',
      'Encourage lifelong learning and entrepreneurial readiness.',
    ],
    subject_count: 47,
    lab_count: 1,
  },
  {
    code: 'EL',
    slug: 'ele',
    name: 'Electronics Engineering',
    tagline:
      'Analog & digital electronics, communication systems, embedded microcontrollers, PCB prototyping, and industrial automation.',
    image: 'departments/ele-image.webp',
    php_href: 'departments/ele.php',
    highlights: [
      'Analog & Digital Circuits',
      'Microcontrollers & Embedded C',
      'PCB & Prototyping Workshop',
      'Industrial Automation & IoT',
    ],
    vision:
      'To develop innovative diploma electronics engineers proficient in modern circuit design, embedded systems, and automation technologies.',
    mission: [
      'Impart strong conceptual and practical foundations in electronic devices and communication.',
      'Provide hands-on prototyping experience in PCB fabrication, simulation, and PLC automation.',
      'Prepare graduates for core electronics industries and higher technical studies.',
    ],
    subject_count: 46,
    lab_count: 1,
  },
  {
    code: 'EE',
    slug: 'eee',
    name: 'Electrical & Electronics Engg',
    tagline:
      'Power systems, electrical machines, power electronics, switchgear protection, control systems, and electric vehicle technology.',
    image: 'departments/eee-image.webp',
    php_href: 'departments/eee.php',
    highlights: [
      'AC & DC Electrical Machines',
      'Power Electronics & Drives',
      'Switchgear & Relay Testing',
      'Electric & Hybrid Vehicles',
    ],
    vision:
      'To nurture competent electrical engineers equipped to support sustainable energy, industrial power systems, and emerging EV infrastructure.',
    mission: [
      'Build mastery in electrical machines, power generation, transmission, and protection.',
      'Integrate practical testing, Electrical CAD, and microcontroller automation labs.',
      'Instill industrial safety standards and environmental responsibility.',
    ],
    subject_count: 41,
    lab_count: 1,
  },
  {
    code: 'WORKSHOP',
    slug: 'workshop',
    name: 'Workshop & Central Labs',
    tagline:
      'Practical learning spaces for hands-on training, technical tools, measurement, fitting, wiring, fabrication, and safety.',
    image: 'departments/workshop-lab-image.webp',
    php_href: 'departments/workshop-lab.php',
    highlights: [
      'Machine & Tool Practice',
      'Fitting & Sheet Metal',
      'Electrical Wiring Practice',
      'Measurement & Workshop Safety',
    ],
    vision:
      'To bridge classroom theory with disciplined workshop craftsmanship, precision measurement, and safe engineering practice.',
    mission: [
      'Introduce every first-year diploma student to core hand tools, machines, and measurement instruments.',
      'Promote workplace safety, PPE discipline, and methodical fabrication.',
      'Support departmental prototyping and inter-disciplinary student projects.',
    ],
    subject_count: 0,
    lab_count: 6,
  },
];

export const CAMPUS_FACILITIES = [
  {
    title: 'Department Laboratories',
    desc: 'Dedicated software, networking, biomedical instrumentation, embedded electronics, and electrical machines laboratories.',
    tag: 'Hands-on Labs',
    icon: 'Cpu',
  },
  {
    title: 'Central Engineering Workshop',
    desc: 'Structured fitting, machining, electrical wiring, and measurement bays supporting first-year and core practical training.',
    tag: 'Practical Training',
    icon: 'Wrench',
  },
  {
    title: 'Library & Digital Archives',
    desc: 'Technical textbooks, BTE Kerala reference volumes, periodicals, and online Google Drive / OneDrive question bank access.',
    tag: 'Knowledge Hub',
    icon: 'BookOpen',
  },
  {
    title: 'Role-Based Academic Portal',
    desc: 'Integrated attendance, internal/schematic marks, batch management, lesson plans, and student reports built for MPTC.',
    tag: 'Digital Campus',
    icon: 'ShieldCheck',
  },
  {
    title: 'Training & Placement Cell',
    desc: 'Career readiness sessions, resume workshops, industrial visits, and campus recruitment coordination across Kerala.',
    tag: 'Career Support',
    icon: 'Briefcase',
  },
  {
    title: 'PTA & Campus Community',
    desc: 'Active Parents & Teachers Association, NSS community units, Staff Club, and student mentoring through Class Tutors.',
    tag: 'Campus Life',
    icon: 'Users',
  },
];

export const ANNOUNCEMENTS = [
  {
    id: 'ann-1',
    category: 'Academics',
    date: 'Academic Year 2026–27',
    title: 'Period-Wise Attendance & Internal Assessment Portal Active',
    summary:
      'HODs, Sub HODs, Class Tutors, Teachers, and Students can access live 6-period attendance (9:30 AM – 4:30 PM), internal/test/schematic marks, and batch schedules.',
    badge: 'Live System',
  },
  {
    id: 'ann-2',
    category: 'Resources',
    date: 'Updated Weekly',
    title: 'BTE Kerala Question Banks & Lecture Notes Hub',
    summary:
      'Department-wise notes, previous semester question papers, and lab manuals are organized via Google Drive and OneDrive in the Resources Hub.',
    badge: 'Resources',
  },
  {
    id: 'ann-3',
    category: 'Examinations',
    date: '75% Eligibility Rule',
    title: 'Minimum 75% Attendance Required for Semester Exam Eligibility',
    summary:
      'Students are advised to monitor their period-wise and subject-wise attendance percentage regularly in the Student Portal.',
    badge: 'Important',
  },
  {
    id: 'ann-4',
    category: 'Admissions',
    date: 'IHRD / DTE Kerala',
    title: '3-Year Engineering Diploma Programmes (AICTE Approved)',
    summary:
      'Polytechnic admissions are conducted through the centralized Government of Kerala DTE admission portal after SSLC/10th standard.',
    badge: 'Admissions',
  },
];

export const CAMPUS_EVENTS = [
  {
    title: 'Technical Project Expo & Innovation Showcase',
    tag: 'Annual Expo',
    date: 'Even Semester',
    description:
      'Final-year diploma teams across BM, CT, CG, EL, and EE demonstrate hardware prototypes, IoT systems, and software applications.',
    image: 'assets/college-courtyard.png',
  },
  {
    title: 'Industrial Visits & Clinical Training',
    tag: 'Industry Connect',
    date: 'Semesters 4–6',
    description:
      'Department-guided visits to biomedical facilities, power substations, IT parks, and electronics manufacturing plants across Kerala.',
    image: 'assets/image.png',
  },
  {
    title: 'NSS Outreach & Campus Cultural Fest',
    tag: 'Student Life',
    date: 'Throughout Year',
    description:
      'Community engineering camps, campus greening drives, technical quizzes, arts, and sports activities coordinated with PTA & Staff Club.',
    image: 'assets/image copy.png',
  },
];

export const GALLERY_IMAGES = [
  {
    src: 'assets/college-building.webp',
    title: 'Main Academic Block',
    category: 'Campus',
    caption: 'Model Polytechnic College main administrative and academic building at Cherusseri Road, Vadakara.',
  },
  {
    src: 'assets/college-courtyard.png',
    title: 'Central Campus Courtyard',
    category: 'Campus',
    caption: 'Green campus courtyard connecting engineering departments, library, and student common spaces.',
  },
  {
    src: 'assets/image.png',
    title: 'Academic Wing & Campus View',
    category: 'Buildings',
    caption: 'Dedicated classrooms, seminar rooms, and departmental blocks for five engineering diploma programmes.',
  },
  {
    src: 'assets/image copy.png',
    title: 'Campus Grounds & Surroundings',
    category: 'Buildings',
    caption: 'Serene academic campus atmosphere supporting practical engineering learning and student collaboration.',
  },
  {
    src: 'departments/ce-image.webp',
    title: 'Computer Engineering Wing',
    category: 'Labs',
    caption: 'Computing laboratories supporting software development, DBMS, networking, and IoT practicals.',
  },
  {
    src: 'departments/workshop-lab-image.webp',
    title: 'Central Engineering Workshop',
    category: 'Labs',
    caption: 'Hands-on workshop training facilities for measurement, fitting, electrical practice, and safety.',
  },
];
