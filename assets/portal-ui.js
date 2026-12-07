/**
 * Shared client-side behaviors for MPTC Institutional Portals.
 * Handles responsive sidebar drawer controls and live exam hall capacity feedback.
 */
(() => {
    function initSidebarDrawer() {
        const toggleBtn = document.getElementById('btn-sidebar-toggle');
        const sidebar = document.getElementById('portal-sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        if (!toggleBtn || !sidebar || !backdrop) {
            return;
        }

        const setOpen = (isOpen) => {
            sidebar.classList.toggle('open', isOpen);
            backdrop.classList.toggle('open', isOpen);
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            backdrop.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        };

        toggleBtn.addEventListener('click', () => {
            const next = !sidebar.classList.contains('open');
            setOpen(next);
        });

        backdrop.addEventListener('click', () => setOpen(false));

        sidebar.querySelectorAll('.tab-link').forEach((link) => {
            link.addEventListener('click', () => {
                if (window.matchMedia('(max-width: 960px)').matches) {
                    setOpen(false);
                }
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                setOpen(false);
                toggleBtn.focus();
            }
        });
    }

    function initExamCapacityMeter() {
        const meter = document.getElementById('live-cap-meter');
        const statusEl = document.getElementById('live-cap-status');
        const badgeEl = document.getElementById('live-cap-badge');
        if (!meter || !statusEl) {
            return;
        }

        const checkboxes = Array.from(
            document.querySelectorAll('input[type="checkbox"][name="room_ids[]"][data-seats]')
        );
        if (checkboxes.length === 0) {
            return;
        }

        const studentCount = Number.parseInt(meter.dataset.studentCount || '0', 10) || 0;

        const updateMeter = () => {
            let selectedSeats = 0;
            let selectedRooms = 0;
            checkboxes.forEach((cb) => {
                if (cb.checked) {
                    selectedRooms += 1;
                    selectedSeats += Number.parseInt(cb.dataset.seats || '0', 10) || 0;
                }
            });

            const delta = selectedSeats - studentCount;
            const sufficient = selectedSeats >= studentCount && selectedRooms > 0;
            meter.classList.toggle('ok', sufficient);
            meter.classList.toggle('short', !sufficient);

            statusEl.textContent = `${selectedSeats} seats in ${selectedRooms} room(s) vs ${studentCount} candidate(s)`;
            if (badgeEl) {
                if (selectedRooms === 0) {
                    badgeEl.textContent = 'Select at least 1 hall';
                } else if (sufficient) {
                    badgeEl.textContent = delta > 0 ? `+${delta} spare seats` : 'Exact capacity match';
                } else {
                    badgeEl.textContent = `Short by ${Math.abs(delta)} seat(s)`;
                }
            }
        };

        checkboxes.forEach((cb) => cb.addEventListener('change', updateMeter));
        updateMeter();
    }

    function initTrainNavigation() {
        const shell = document.getElementById('train-nav-shell');
        const nav = document.getElementById('admin-train-nav');
        if (!shell || !nav) {
            return;
        }

        const active = nav.querySelector('.train-car[aria-current="page"]');
        if (active && typeof active.scrollIntoView === 'function') {
            active.scrollIntoView({ block: 'nearest', inline: 'center' });
        }

        const updateEdgeState = () => {
            const maxScroll = nav.scrollWidth - nav.clientWidth;
            shell.classList.toggle('can-scroll-left', nav.scrollLeft > 8);
            shell.classList.toggle('can-scroll-right', maxScroll > 8 && nav.scrollLeft < maxScroll - 8);
        };

        const prevBtn = document.getElementById('train-rail-prev');
        const nextBtn = document.getElementById('train-rail-next');
        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                nav.scrollBy({ left: -240, behavior: 'smooth' });
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                nav.scrollBy({ left: 240, behavior: 'smooth' });
            });
        }

        nav.addEventListener('scroll', updateEdgeState, { passive: true });
        window.addEventListener('resize', updateEdgeState, { passive: true });
        updateEdgeState();
    }

    function initTeacherAssignHelpers() {
        const form = document.getElementById('ind-teacher-assign-form');
        if (!form) {
            return;
        }

        const yearSel = form.querySelector('#ind-study-yr');
        const semSel = form.querySelector('#ind-sem');
        const perSel = form.querySelector('#ind-per');
        const startInput = form.querySelector('#ind-start');
        const endInput = form.querySelector('#ind-end');

        let timingMap = {};
        try {
            timingMap = JSON.parse(form.dataset.periodTimings || '{}');
        } catch {
            timingMap = {};
        }

        const syncPeriodTimes = () => {
            if (!perSel || !startInput || !endInput) return;
            const slot = timingMap[String(perSel.value)];
            if (slot) {
                if (slot.start) startInput.value = slot.start;
                if (slot.end) endInput.value = slot.end;
            }
        };

        if (perSel) {
            perSel.addEventListener('change', syncPeriodTimes);
            if (!startInput?.value || !endInput?.value) {
                syncPeriodTimes();
            }
        }

        if (yearSel && semSel) {
            yearSel.addEventListener('change', () => {
                const yr = yearSel.value;
                const defaultSem = yr === '1' ? '2' : (yr === '2' ? '4' : '6');
                const curSem = Number.parseInt(semSel.value || '2', 10);
                const curYr = curSem <= 2 ? '1' : (curSem <= 4 ? '2' : '3');
                if (yr !== 'all' && yr !== curYr) {
                    semSel.value = defaultSem;
                }
            });
            semSel.addEventListener('change', () => {
                const curSem = Number.parseInt(semSel.value || '2', 10);
                yearSel.value = curSem <= 2 ? '1' : (curSem <= 4 ? '2' : '3');
            });
        }
    }

    function initLiveCountdowns() {
        const els = Array.from(document.querySelectorAll('[data-countdown-hhmm]'));
        if (els.length === 0) return;

        const update = () => {
            const now = new Date();
            const nowMins = now.getHours() * 60 + now.getMinutes();
            els.forEach((el) => {
                const hhmm = el.dataset.countdownHhmm || '';
                const m = /^(\d{1,2}):(\d{2})/.exec(hhmm.trim());
                if (!m) return;
                const targetMins = Number.parseInt(m[1], 10) * 60 + Number.parseInt(m[2], 10);
                const diff = targetMins - nowMins;
                const prefix = el.dataset.countdownPrefix || '';
                if (diff > 60) {
                    const hrs = Math.floor(diff / 60);
                    const rem = diff % 60;
                    el.textContent = `${prefix}${hrs}h ${rem}m`;
                } else if (diff > 0) {
                    el.textContent = `${prefix}${diff} min`;
                } else {
                    el.textContent = el.dataset.countdownDone || 'Now';
                }
            });
        };
        update();
        window.setInterval(update, 30000);
    }

    initSidebarDrawer();
    initTrainNavigation();
    initExamCapacityMeter();
    initTeacherAssignHelpers();
    initLiveCountdowns();
})();
