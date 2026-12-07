===============================================================================
  MODEL POLYTECHNIC COLLEGE, VADAKARA (IHRD, GOVT. OF KERALA)
  COMPLETE BEGINNER'S MANUAL (EASY STEP-BY-STEP GUIDE)
===============================================================================

Hello! Welcome to the Model Polytechnic College, Vadakara Website and College
Management System.

This guide is written in super simple, small steps so ANYONE (even a child or
a first-time computer user!) can turn on the website, understand every button,
and use every page without getting confused.


-------------------------------------------------------------------------------
1. WHAT DOES THIS SYSTEM DO? (THE BIG PICTURE)
-------------------------------------------------------------------------------
Think of this project like a school building with TWO main parts:

  A) THE FRONT DOOR (Public Website: index.html)
     Anyone in the world can open this! It shows:
       - Welcome banner with a 3D moving campus photo ribbon
       - Principal's message and photo
       - Our 5 Engineering Departments
       - College Notices, Upcoming Events, and Campus Map
       - "Q-Banks & Notes" (Public Question Banks and Study Notes)
       - "Portals" button (to open Student, Faculty, Parent, or Admin login)

  B) THE 4 PRIVATE ROOMS (Login Portals)
     Only people with a username/ID and password can enter:
       1. Admin Control Panel   -> For the College Admin (boss of setup)
       2. Faculty Portal        -> For HOD, Sub HOD, Class Tutor, Teachers,
                                   and Lab Assistants
       3. Student Portal        -> For Diploma Students
       4. Parent Portal         -> For Parents to check their child's progress


-------------------------------------------------------------------------------
2. HOW TO START THE WEBSITE ON YOUR COMPUTER (4 TINY STEPS)
-------------------------------------------------------------------------------
Follow these 4 tiny steps on Windows using XAMPP:

  STEP 1: Open XAMPP Control Panel.
          Click the "Start" button next to Apache.
          Click the "Start" button next to MySQL.
          (Wait until both names turn green!)

  STEP 2: Put the folder anywhere! The website is 100% portable:
            C:\xampp\htdocs\mptc-project   (or ANY folder name you choose!)
          Links, routes, images, and API calls adjust automatically.
          (If you edit files inside Documents\mptc-project, remember to copy
           them to C:\xampp\htdocs\mptc-project so the browser sees them!)

  STEP 3: Database setup (MySQL - automatic + easy):
          - Default database name: mptc_vadakara
          - Default host/port:     127.0.0.1 : 3306
          - Default MySQL login:   user = root, password = "" (blank)
          - Auto-Install Built In: As soon as MySQL is running, opening any
            page automatically creates the database & tables from
            database\schema.sql and syncs starter data on first run!
          - Custom server option: Set env vars (MPTC_DB_HOST, MPTC_DB_NAME,
            MPTC_DB_USER, MPTC_DB_PASS) or copy
            admin\includes\config.example.php to admin\includes\config.php.
          - Dual safety: Everything saves live to BOTH MySQL tables AND
            safe backup files inside "data\" (.json.php).

  STEP 4: Open your web browser (Chrome / Edge / Brave / Firefox) and type:
            http://localhost/mptc-project/index.html
          Press Enter — and you are in!


-------------------------------------------------------------------------------
3. EXPLORING THE MAIN HOME PAGE (index.html)
-------------------------------------------------------------------------------
When you open http://localhost/mptc-project/index.html, here is what each part does:

  TOP BAR (Sticky Navigation):
    - College Logo & Name    -> Click anytime to jump back home.
    - Home                   -> Top of the main website.
    - Administration         -> College details, IHRD info, Principal, PTA,
                                Staff Club, Organization Chart.
    - Departments            -> Pick any branch to see labs, faculty, & subjects.
    - About / Contact        -> College history, phone (0496-2524920), email
                                (mptvadakara.ihrd@gmail.com), and location map.
    - Q-Banks & Notes        -> Browse & filter free Question Banks and Study
                                Notes (only shown cleanly in the main website!).
    - Portals (Dropdown)     -> Pick Student, Faculty, Parent, or Admin login.

  3D CURVED PHOTO SHOWCASE (HERO):
    - Shows real campus building, courtyard, grounds, and workshop photos
      moving gently in a 3D curved arc.
    - Hover over a card to see its label. Click any photo to focus on it.
    - Use the small "<" and ">" arrows or Pause/Play button near the bottom
      number ruler (3 · · 2 · · 1 · · 01 · · 1 · · 2 · · 3) to control it.
    - Click "Explore Campus" at the bottom to scroll smoothly down.

  ON THE MAIN PAGE BELOW:
    - College Overview + 4 quick stat boxes
    - Principal's Desk (Large photo of Principal Deepa M Kuruvilla + quote)
    - Engineering Departments Grid (Click any card to open that branch)
    - Latest Notices & Upcoming Campus Events
    - Footer with campus map and helpful links


-------------------------------------------------------------------------------
4. OUR 5 ENGINEERING DEPARTMENTS (SHORT CODES)
-------------------------------------------------------------------------------
All sorting, filters, students, and subjects use these 5 short 2-letter codes:

  CODE | FULL DEPARTMENT NAME
  -----+----------------------------------------
  BM   | Biomedical Engineering
  CT   | Computer Engineering
  CG   | Computer Science and Technology
  EL   | Electronics Engineering
  EE   | Electrical & Electronics Engineering

  (Note: General Science & Mechanical Workshop staff support 1st-year common
   subjects and practical labs, so "WORKSHOP" is not listed as a separate
   department filter inside Admin sorting and curriculum dropdowns.)


-------------------------------------------------------------------------------
5. DAILY COLLEGE TIMETABLE & BELL SCHEDULE (9:30 AM TO 4:30 PM)
-------------------------------------------------------------------------------
Every working day (Monday to Friday) follows this exact bell schedule:

  SESSION      | TIME                  | DURATION
  -------------+-----------------------+---------
  Period 1 (P1)|  9:30 AM - 10:25 AM   | 55 min
  Period 2 (P2)| 10:25 AM - 11:20 AM   | 55 min
  Short Break  | 11:20 AM - 11:30 AM   | 10 min
  Period 3 (P3)| 11:30 AM - 12:25 PM   | 55 min
  Lunch Break  | 12:25 PM -  1:30 PM   | 65 min
  Period 4 (P4)|  1:30 PM -  2:25 PM   | 55 min
  Period 5 (P5)|  2:25 PM -  3:20 PM   | 55 min
  Short Break  |  3:20 PM -  3:30 PM   | 10 min
  Period 6 (P6)|  3:30 PM -  4:30 PM   | 60 min
  -------------+-----------------------+---------
  College Closing Time: 4:30 PM

  Smart Rule: You CANNOT assign a teaching class inside a Break or Lunch window.
  The timetable builder stops clashes automatically if a teacher or room is
  already booked at that same day and period!


-------------------------------------------------------------------------------
6. ONGOING EVEN SEMESTERS (1ST, 2ND & 3RD YEAR RULE)
-------------------------------------------------------------------------------
Right now, the college runs on ONGOING EVEN SEMESTERS:

  - 1st Year Students  ->  2nd Semester  (S2 - Ongoing)
  - 2nd Year Students  ->  4th Semester  (S4 - Ongoing)
  - 3rd Year Students  ->  6th Semester  (S6 - Ongoing)

  Semester dropdowns put S2, S4, S6 right at the top labeled "(Ongoing)"!
  Odd semesters (S1, S3, S5) stay further down in lists so old records and
  cohort promotions still work cleanly.


-------------------------------------------------------------------------------
7. HOW TO LOG IN TO EACH PORTAL (LINKS & STARTER PASSWORDS)
-------------------------------------------------------------------------------

  1) ADMIN CONTROL PANEL
     Link:      http://localhost/mptc-project/admin/login.php
     Starter:   Username: admin
                Password: Admin@Mptc2026
     IMPORTANT: After logging in the first time, go to the "Security & Audit"
                tab and change this default password right away!

  2) FACULTY PORTAL (HOD / Sub HOD / Class Tutor / Teacher / Lab Assistant)
     Link:      http://localhost/mptc-project/login/teacher-login.php
     Login ID:  Your Staff ID (for example: 0001)
     Password:  The password given to you by your HOD or Admin.

  3) STUDENT PORTAL
     Link:      http://localhost/mptc-project/login/student-login.php
     Login ID:  Your 10-digit Register Number / PRN (for example: 2401130167)
     Starter:   Initial password for newly imported batches is Student@2026
                (Please change it in your Profile tab after your first login!)

  4) PARENT PORTAL
     Link:      http://localhost/mptc-project/login/parent-login.php
     Login ID:  Parent ID (issued by the Class Tutor or College Office)
     Password:  Parent password assigned for your ward.


-------------------------------------------------------------------------------
8. INSIDE EACH PORTAL: EVERY BUTTON EXPLAINED SIMPLY
-------------------------------------------------------------------------------

  ===========================================================================
  A) ADMIN CONTROL PANEL (admin/dashboard.php)
  ===========================================================================
  Top Navigation Bar has 8 clean buttons (left to right):

    1. Dashboard
       - Shows 4 summary boxes:
         * Registered Students
         * Diploma Departments (5)
         * Faculty / Teachers count
         * Survey Responses count
       - Below that is the Registered Students & Branch Overview table.
       - You can search by name/reg number, filter by the 5 departments
         (BM, CT, CG, EL, EE), click column headers to sort, or click
         "Edit Student" to jump right to editing that student.
       - (Note: Daily attendance & internal marks are handled by Teachers
         and HODs inside the Faculty Portal, not here in Admin!)

    2. Subjects & Labs
       - Left box: Add or edit Theory, Lab, Practical, Project, or Seminar
         subjects for Semesters 1 to 6.
       - Right box: Pick a department in the dropdown and expand any semester
         to view, edit, or delete subjects.
       - Bottom panels: Assign Class Tutors, assign subjects/batches to any
         teacher, and add/edit Labs + assign Lab In-Charge & Lab Assistants.

    3. Master Timetable
       - Switch between Class Timetable Mode and Individual Teacher Mode.
       - Configure Period & Break timings (by default 9:30 AM - 4:30 PM).
       - Add Classrooms & Labs (with seat capacity and block/floor).
       - Assign teachers & rooms to Day 1-5 and Period 1-6 (checks for
         teacher double-booking, batch clashes B1 vs B2, break collisions,
         and room clashes automatically!).
       - Click "Publish" so Teachers and Students see the timetable live.
       - Export to CSV or click Print PDF.

    4. Exams & Seating
       - Step 1: Create an Examination (Exam Name, Type, Dept, Semester like
                 "5" or "3,5", Date, FN/AN session, Start/End time).
       - Step 2: Add Exam Halls (Room No, Rows x Columns, Total Seats).
       - Step 3: Add Students (import directly from College DB, upload CSV or
                 Excel .xlsx file, paste rows, or add one student manually).
       - Step 4: Generate Seating! Pick "Mixed Department (Checkerboard)" so
                 students from the same branch do not sit next to each other
                 horizontally, vertically, or with consecutive reg numbers!
       - Live Capacity Meter turns green when selected halls have enough seats.
       - Move or swap individual seats manually if needed, then Print Hall
         Slips / Seating Charts (includes College Logo) or export CSV.

    5. Students
       - Add a new student (with optional photo upload, JPG/PNG/WEBP <= 2 MB).
       - Bulk Import students via CSV or Excel.
       - Promote Cohort: Move a whole class together (example: S2 -> S4, or
         S4 -> S6) in one click!
       - Reset any student's password, Enable/Disable account, Edit, Delete,
         or search & filter the Student Directory.

    6. Teachers
       - Register new faculty with photo and choose their Role:
         * HOD (Full Department Control)
         * Sub HOD (Department Operations Under HOD)
         * Class Tutor (Assigned Class Reports & Teaching)
         * Lab Assistant (Assigned Labs, Practicals & Batch Attendance)
         * Teacher (Assigned Classes, Attendance & Marks)
       - Edit any teacher's Role, Name, Department, Subjects, Mobile, or Status.
       - Reset teacher password.
       - Search, filter by the 5 departments, or sort the Teachers table.

    7. Surveys
       - Publish new student feedback surveys, view total responses and
         average star rating, Close/Reopen, or Delete surveys.

    8. Security & Audit
       - Change the Admin password (minimum 10 characters).
       - View hardening rules and active lockout count.
       - Check live MySQL Database Connection & Row Counts, or click
         "Sync All Website Data -> MySQL Now" to sync every module instantly.
       - Click "Clear All Lockout Buckets" if a student or teacher got locked
         out after 5 wrong password tries.
       - View the live Security & Audit Event Log (who logged in or changed
         data and when).


  ===========================================================================
  B) FACULTY PORTAL (teacher/dashboard.php)
  ===========================================================================
  Different roles see different extra tools automatically:

    WHO DOES WHAT? (Priority Hierarchy)
    - Subject Teacher / Lab Assistant: Marks attendance & internal marks for
      their OWN assigned subject/lab and batch (for example, Batch B1 only).
    - Class Tutor: Can manage attendance & marks across ALL subjects/batches
      of their assigned tutor class + view Class Reports!
    - HOD / Sub HOD: Full control over THEIR OWN department (all semesters
      S1-S6, all faculty, labs, tutors, subjects, timetables, cohort
      promotion, and department reports).
      SECURITY RULE: Even an HOD CANNOT edit another department!

    TABS IN THE LEFT MENU:
    - Overview           -> Live "Now Going" class banner with timer, next
                            class, KPI cards, and quick links.
    - My Timetable       -> See all classes you teach across 1st/2nd/3rd year.
    - Dept Timetables    -> (HOD) Build period-by-period schedules & publish
                            them for every class in your department.
    - Structure & Assign -> (HOD / Sub HOD) Edit faculty roles (even change a
                            teacher to Lab Assistant!), manage labs & subjects,
                            assign Class Tutors, and promote classes.
    - Period Attendance  -> Tick checkboxes for Present / Late / Absent for
                            P1 to P6 cleanly (green = Present, red = Absent).
    - Marks & Assessment -> Enter Series 1 (/20), Series 2 (/20), and
                            Assignment (/10) marks for students. Attendance
                            mark (/5) is calculated cleanly from attendance %.
    - Lesson Plans       -> Plan units, topics, and track completed topics.
    - Notes & Q-Banks    -> Upload/share links (Google Drive, OneDrive, PDF)
                            tagged by department, semester, and type
                            (Question Bank, Study Notes, Lab Manual, Solved
                            Paper).
    - Reports            -> View & print class/department attendance reports.
    - Profile            -> Check your details and update your password.


  ===========================================================================
  C) STUDENT PORTAL (student/dashboard.php)
  ===========================================================================
  Students get a read-only personal school companion:
    - Overview           -> See "Now Going" live class + countdown timer,
                            overall attendance %, attendance mark (/5), and
                            whether you are above the 75% exam eligibility
                            mark!
    - My Attendance      -> Check period-by-period P1-P6 attendance on any
                            date and view the monthly calendar.
    - Marks              -> See Series 1, Series 2, Assignment, Attendance Mark,
                            and total internals per subject.
    - Reports            -> Open & print a neat Academic Progress Report.
    - Timetable          -> See your full Monday-Friday class grid with breaks.
    - Exams & Seating    -> See upcoming exam date/time AND your exact Exam
                            Hall, Row, Column, and Seat number!
    - Notes & Q-Banks    -> Filter and open Question Banks, Study Notes, Lab
                            Manuals, and Solved Papers for your branch.
    - Resume Builder     -> Fill in your skills, projects, and education to
                            generate a clean ATS-friendly resume you can print.
    - Profile            -> Change your password and inspect your batch/tutor.


  ===========================================================================
  D) PARENT PORTAL (parent/dashboard.php)
  ===========================================================================
  Parents stay updated without needing to visit the campus:
    - Ward Overview      -> Shows attendance %, attendance mark (/5), absent
                            period count, shortage warning banner if < 75%,
                            and live "Now Going" class card.
    - Graphical Att.     -> Colorful visual charts & period-by-period breakdown.
    - Monthly & Calendar -> Pick any month to see present/absent days clearly.
    - Internal Results   -> View ward's Series/Assignment marks & exam schedule.
    - Leave & Notes      -> Read messages from faculty or send leave notes.


-------------------------------------------------------------------------------
9. SAFETY & SECURITY FEATURES (BUILT IN AUTOMATICALLY)
-------------------------------------------------------------------------------
You do not need to install extra security plugins — these protections are active:

  1. 5-Try Login Lockout: Typing the wrong password 5 times locks that login
     for 15 minutes (Admin can clear it anytime in Security & Audit).
  2. 30-Minute Auto Timeout: Leaving a portal idle for 30 minutes logs you
     out automatically so nobody else uses your screen.
  3. Safe Sign Out: Clicking "Sign Out" sends a protected CSRF token request.
  4. Locked Data Folder: Direct browser visits to files inside "data\" return
     403 Forbidden (blocked by .htaccess and PHP exit guards).
  5. Safe Photo Uploads: Only JPG, PNG, and WEBP photos under 2 MB are allowed
     in "uploads\", and PHP script execution inside "uploads\" is turned off.
  6. CSV Formula Protection: Exported spreadsheets escape leading =, +, -, @
     characters safely.


-------------------------------------------------------------------------------
10. SIMPLE MAP OF PROJECT FOLDERS (WHERE EACH FILE LIVES)
-------------------------------------------------------------------------------
  mptc-project\
   |-- index.html                 Main college website (built from frontend/)
   |-- resources.php              PHP backup hub for Question Banks & Notes
   |-- README.txt                 This beginner's guide you are reading!
   |-- admin\                     Admin login & dashboard (dashboard.php)
   |-- teacher\                   Faculty / HOD dashboard (dashboard.php)
   |-- student\                   Student dashboard (dashboard.php)
   |-- parent\                    Parent dashboard (dashboard.php)
   |-- login\                     Student, Teacher, & Parent login pages
   |-- departments\               PHP pages for each department & workshop labs
   |-- administration\            PHP pages for Principal, PTA, IHRD, Org Chart
   |-- about\ & contact\          College About & Contact pages
   |-- api\public.php             JSON feed powering the main SPA homepage
   |-- includes\                  Shared brain files (auth, academics, timetable,
   |                              seating, faculty services, DB sync, store)
   |-- database\                  MySQL schema & SQL seed files (schema.sql)
   |-- data\                      Auto-managed JSON-over-PHP data backups
   |-- assets\                    Portal CSS (portal.css), JS, campus photos,
   |                              and built SPA files (assets\spa\)
   |-- uploads\                   Student and teacher uploaded profile photos
   |-- frontend\                  React + Vite + Tailwind source code for the
                                  main website (index.html)


-------------------------------------------------------------------------------
11. DEVELOPER NOTE: HOW TO UPDATE THE MAIN HOME PAGE (frontend/)
-------------------------------------------------------------------------------
If you change anything inside "frontend\src\" (for example HeroSection.jsx,
HomePage.jsx, or index.css), normal PHP pages update immediately on refresh,
but the React main page needs a 2-second rebuild:

  1. Open PowerShell or Terminal inside:
       mptc-project\frontend
  2. Run:
       npm.cmd run build
     (Wait ~2-3 seconds for "built in ...s" message. It updates ..\index.html
      and ..\assets\spa\ automatically.)
  3. Copy the updated folder over to XAMPP (excluding node_modules and data):
       robocopy "c:\Users\VASIM SHIFAD K.T\Documents\mptc-project" "C:\xampp\htdocs\mptc-project" /MIR /XD ".git" "node_modules" "data" "frontend\node_modules"


-------------------------------------------------------------------------------
12. QUICK TROUBLESHOOTING (WHEN SOMETHING LOOKS STUCK)
-------------------------------------------------------------------------------
  * Old colors or old buttons still showing?
    -> Press Ctrl + Shift + R in your browser (Hard Refresh) to clear cache.

  * Forgot Admin password or got locked out after 5 wrong tries?
    -> Wait 15 minutes for the automatic timer to finish, OR ask Admin to open
       "Security & Audit -> Clear All Lockout Buckets".

  * Photos or pages show "Not Found (404)" on localhost?
    -> Check that Apache is green/running in XAMPP and that your latest files
       were copied into C:\xampp\htdocs\mptc-project.

  * Database changes not showing up in MySQL?
    -> Check that MySQL is green/running in XAMPP and database "mptc_vadakara"
       exists (import database\schema.sql in phpMyAdmin if starting fresh).

  * Going live on the real internet?
    -> ALWAYS change the starter Admin password ("Admin@Mptc2026") and starter
       student batch passwords ("Student@2026") first!

===============================================================================
  End of Manual — Happy Learning & Teaching at Model Polytechnic College!
===============================================================================
