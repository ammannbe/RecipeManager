// Pure helpers of the cooking mode (no DOM, no Alpine): timers and the stored state.
// Durations and steps come from the server (App\Services\CookingSteps, covered by PHPUnit).

// «4:05», «1:05:09».
export function formatClock(totalSeconds) {
    const seconds = Math.max(0, Math.round(totalSeconds));
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = seconds % 60;
    const two = (value) => String(value).padStart(2, '0');

    return hours > 0 ? `${hours}:${two(minutes)}:${two(rest)}` : `${minutes}:${two(rest)}`;
}

// Seconds left: running timers count down from `endsAt` (survives reloads), paused ones keep `remaining`.
export function remainingSeconds(timer, now) {
    if (timer.endsAt) {
        return Math.max(0, Math.ceil((timer.endsAt - now) / 1000));
    }

    return Math.max(0, timer.remaining ?? timer.seconds);
}

export function isFinished(timer, now) {
    return timer.endsAt !== null && remainingSeconds(timer, now) === 0;
}

// A new running timer; the same duration of the same step is not started twice while it runs.
export function addTimer(timers, { label, seconds, step }, now) {
    const running = timers.find((timer) => timer.step === step && timer.seconds === seconds && timer.label === label && ! timer.dismissed);

    if (running) {
        return timers;
    }

    return [...timers, {
        id: `${now}-${Math.random().toString(36).slice(2, 8)}`,
        label,
        seconds,
        step,
        endsAt: now + seconds * 1000,
        remaining: seconds,
        dismissed: false,
    }];
}

export function pauseTimer(timer, now) {
    return { ...timer, remaining: remainingSeconds(timer, now), endsAt: null };
}

export function resumeTimer(timer, now) {
    return { ...timer, endsAt: now + remainingSeconds(timer, now) * 1000 };
}

// The stored state of a recipe, checked and clamped (old or foreign data must not break the page).
export function restoreState(raw, stepCount) {
    let data = {};

    try {
        data = JSON.parse(raw ?? '{}') ?? {};
    } catch {
        data = {};
    }

    const step = Number.isInteger(data.step) ? Math.min(Math.max(0, data.step), Math.max(0, stepCount - 1)) : 0;
    const checked = Array.isArray(data.checked) ? data.checked.filter((id) => Number.isInteger(id)) : [];
    const timers = Array.isArray(data.timers)
        ? data.timers.filter((timer) => timer && typeof timer.id === 'string' && Number.isFinite(timer.seconds) && timer.seconds > 0 && ! timer.dismissed)
            .map((timer) => ({
                id: timer.id,
                label: String(timer.label ?? ''),
                seconds: timer.seconds,
                step: Number.isInteger(timer.step) ? timer.step : 0,
                endsAt: Number.isFinite(timer.endsAt) ? timer.endsAt : null,
                remaining: Number.isFinite(timer.remaining) ? timer.remaining : timer.seconds,
                dismissed: false,
            }))
        : [];

    return { step, checked, timers };
}
