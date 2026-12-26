import { addTimer, formatClock, isFinished, pauseTimer, remainingSeconds, restoreState, resumeTimer } from './cooking/timers';

// Cooking mode (recipes/cook.blade.php): one step at a time, swipe/arrow keys, step overview,
// screen wake lock, parallel timers (sound + vibration at the end) and the ingredient checklist.
// Step, checks and timers are kept per recipe in localStorage (`cookingMode:<id>`).

// Wide enough for the ingredients beside the step: the layout is CSS only (variant `cook-wide` in
// resources/css/app.css, same query); this flag only switches the panel's dialog semantics.
export const WIDE_QUERY = '(min-width: 56.25rem) and (min-height: 35rem)';

export default ({ recipeId, stepCount }) => ({
    step: 0,
    stepCount,
    checked: [],
    timers: [],
    // Timers whose end was already announced (no second alarm after a reload).
    alarmed: new Set(),
    now: Date.now(),
    showIngredients: false,
    showOverview: false,
    // The ingredient panel is a persistent column (true) or a sheet opened by showIngredients.
    wide: false,
    // unsupported | active | released | error
    wakeLock: 'unsupported',
    wakeSentinel: null,
    audio: null,
    audioReady: false,
    canFullscreen: Boolean(document.fullscreenEnabled),
    fullscreen: false,
    touchX: null,
    touchY: null,

    get storageKey() {
        return `cookingMode:${recipeId}`;
    },

    get progress() {
        return this.stepCount > 0 ? ((this.step + 1) / this.stepCount) * 100 : 0;
    },

    get ringing() {
        return this.timers.filter((timer) => isFinished(timer, this.now));
    },

    get needsSoundUnlock() {
        return ! this.audioReady && this.timers.some((timer) => timer.endsAt !== null);
    },

    init() {
        let stored = null;

        try {
            stored = localStorage.getItem(this.storageKey);
        } catch {
            stored = null;
        }

        const state = restoreState(stored, this.stepCount);
        this.step = state.step;
        this.checked = state.checked;
        this.timers = state.timers;
        this.alarmed = new Set(this.timers.filter((timer) => isFinished(timer, Date.now())).map((timer) => timer.id));

        this.$watch('step', () => this.save());

        const wide = window.matchMedia(WIDE_QUERY);
        const updateWide = () => {
            this.wide = wide.matches;

            // The column shows the same panel: an open sheet must not stay modal after a resize.
            if (this.wide) {
                this.showIngredients = false;
            }
        };
        updateWide();
        wide.addEventListener('change', updateWide);

        setInterval(() => this.tick(), 1000);
        this.requestWakeLock();

        document.addEventListener('visibilitychange', () => {
            // The browser drops the wake lock when the page is hidden; take it again on return.
            if (document.visibilityState === 'visible') {
                this.now = Date.now();
                this.requestWakeLock();
            }
        });

        document.addEventListener('fullscreenchange', () => {
            this.fullscreen = Boolean(document.fullscreenElement);
        });

        // Browsers only allow sound after a tap: any tap on the page unlocks it.
        document.addEventListener('pointerdown', () => this.unlockAudio(), { once: false, passive: true });
    },

    save() {
        try {
            localStorage.setItem(this.storageKey, JSON.stringify({ step: this.step, checked: this.checked, timers: this.timers }));
        } catch {
            // Not remembered (storage blocked or full).
        }
    },

    tick() {
        this.now = Date.now();

        for (const timer of this.timers) {
            if (isFinished(timer, this.now) && ! this.alarmed.has(timer.id)) {
                this.alarmed.add(timer.id);
                this.alarm();
            }
        }

        // Repeat the sound every 5 s while a timer rings (a minute at most).
        const oldest = this.ringing.reduce((min, timer) => Math.min(min, timer.endsAt), Infinity);

        if (oldest !== Infinity && this.now - oldest < 60000 && Math.floor((this.now - oldest) / 1000) % 5 === 0) {
            this.beep();
        }

        document.title = (this.ringing.length > 0 ? '⏰ ' : '') + document.title.replace(/^⏰ /, '');
    },

    // Steps

    next() {
        if (this.step < this.stepCount - 1) {
            this.step++;
        }
    },

    prev() {
        if (this.step > 0) {
            this.step--;
        }
    },

    goTo(index) {
        this.step = Math.min(Math.max(0, index), this.stepCount - 1);
        this.showOverview = false;
    },

    onKey(event) {
        if (event.target.closest('input, select, textarea')) {
            return;
        }

        if (event.key === 'Escape') {
            this.showIngredients = false;
            this.showOverview = false;

            return;
        }

        if ((this.showIngredients && ! this.wide) || this.showOverview) {
            return;
        }

        if (event.key === 'ArrowRight' || event.key === 'PageDown') {
            event.preventDefault();
            this.next();
        } else if (event.key === 'ArrowLeft' || event.key === 'PageUp') {
            event.preventDefault();
            this.prev();
        }
    },

    onTouchStart(event) {
        this.touchX = event.changedTouches[0].clientX;
        this.touchY = event.changedTouches[0].clientY;
    },

    onTouchEnd(event) {
        if (this.touchX === null) {
            return;
        }

        const dx = event.changedTouches[0].clientX - this.touchX;
        const dy = event.changedTouches[0].clientY - this.touchY;
        this.touchX = null;

        // Horizontal swipes only, vertical ones scroll long steps.
        if (Math.abs(dx) < 50 || Math.abs(dx) < Math.abs(dy) * 1.5) {
            return;
        }

        dx < 0 ? this.next() : this.prev();
    },

    // A tap on a duration in the step text («45 Min.») starts a timer.
    onStepClick(event) {
        const chip = event.target.closest('[data-timer-seconds]');

        if (chip) {
            this.startTimer(Number(chip.dataset.timerSeconds), chip.dataset.timerLabel ?? chip.textContent.trim());
        }
    },

    // Ingredients

    isChecked(id) {
        return this.checked.includes(id);
    },

    toggleChecked(id) {
        this.checked = this.isChecked(id) ? this.checked.filter((value) => value !== id) : [...this.checked, id];
        this.save();
    },

    resetChecks() {
        this.checked = [];
        this.save();
    },

    // Timers

    startTimer(seconds, label) {
        if (! Number.isFinite(seconds) || seconds <= 0) {
            return;
        }

        this.unlockAudio();
        this.now = Date.now();
        this.timers = addTimer(this.timers, { label, seconds, step: this.step }, this.now);
        this.save();
    },

    remaining(timer) {
        return remainingSeconds(timer, this.now);
    },

    clock(timer) {
        return formatClock(this.remaining(timer));
    },

    isRunning(timer) {
        return timer.endsAt !== null && ! isFinished(timer, this.now);
    },

    isRinging(timer) {
        return isFinished(timer, this.now);
    },

    toggleTimer(timer) {
        this.now = Date.now();
        this.timers = this.timers.map((item) => (item.id !== timer.id ? item : (item.endsAt ? pauseTimer(item, this.now) : resumeTimer(item, this.now))));
        this.save();
    },

    removeTimer(timer) {
        this.timers = this.timers.filter((item) => item.id !== timer.id);
        this.alarmed.delete(timer.id);
        this.save();
    },

    // Sound and vibration (WebAudio beep, no file to load; works offline).

    unlockAudio() {
        if (this.audioReady) {
            return;
        }

        try {
            this.audio ??= new (window.AudioContext || window.webkitAudioContext)();
            this.audio.resume().then(() => {
                this.audioReady = this.audio.state === 'running';
            }).catch(() => {});
        } catch {
            this.audio = null;
        }
    },

    beep() {
        if (! this.audio || this.audio.state !== 'running') {
            return;
        }

        const start = this.audio.currentTime;

        [0, 0.25, 0.5].forEach((offset) => {
            const oscillator = this.audio.createOscillator();
            const gain = this.audio.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.value = 880;
            gain.gain.setValueAtTime(0.0001, start + offset);
            gain.gain.exponentialRampToValueAtTime(0.4, start + offset + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + offset + 0.18);
            oscillator.connect(gain).connect(this.audio.destination);
            oscillator.start(start + offset);
            oscillator.stop(start + offset + 0.2);
        });
    },

    alarm() {
        this.beep();

        if ('vibrate' in navigator) {
            navigator.vibrate([400, 200, 400, 200, 400]);
        }
    },

    testSound() {
        this.unlockAudio();
        setTimeout(() => this.alarm(), 150);
    },

    // Screen wake lock

    async requestWakeLock() {
        if (! ('wakeLock' in navigator)) {
            this.wakeLock = 'unsupported';

            return;
        }

        if (document.visibilityState !== 'visible') {
            return;
        }

        try {
            this.wakeSentinel = await navigator.wakeLock.request('screen');
            this.wakeLock = 'active';
            this.wakeSentinel.addEventListener('release', () => {
                this.wakeLock = 'released';
            });
        } catch {
            this.wakeLock = 'error';
        }
    },

    async toggleFullscreen() {
        try {
            if (document.fullscreenElement) {
                await document.exitFullscreen();
            } else {
                await document.documentElement.requestFullscreen();
            }
        } catch {
            // Refused (iOS Safari, iframes): the page already fills the screen.
        }
    },
});
