// Offline reading on the public pages (AGENTS.md "Offline reading"): registers the service worker (/sw.js, which also
// shows push notifications), tells it the signed-in user of the page (meta offline-user; another user than before
// deletes the stored pages of the previous one), starts the background sync of the user's recipes and shows the
// offline notice. The offline page has no offline-user meta on purpose: it is shared by every user of the device.

const workerUrl = () => document.querySelector('meta[name="offline-worker"]')?.content;
const pageUser = () => document.querySelector('meta[name="offline-user"]')?.content;

// Asks the active service worker and waits for its answer (MessageChannel).
export const askWorker = async (message, timeout = 60000) => {
    if (! ('serviceWorker' in navigator)) {
        return null;
    }

    const registration = await navigator.serviceWorker.getRegistration('/');
    const worker = registration?.active;

    if (! worker) {
        return null;
    }

    return new Promise((resolve) => {
        const channel = new MessageChannel();
        const timer = setTimeout(() => resolve(null), timeout);
        channel.port1.onmessage = (event) => {
            clearTimeout(timer);
            resolve(event.data);
        };
        worker.postMessage(message, [channel.port2]);
    });
};

const saveData = () => Boolean(navigator.connection?.saveData);

export const startOffline = async () => {
    const url = workerUrl();

    if (! url || ! ('serviceWorker' in navigator) || ! window.isSecureContext) {
        return;
    }

    try {
        await navigator.serviceWorker.register(url, { scope: '/', updateViaCache: 'none' });
        await navigator.serviceWorker.ready;
    } catch {
        return;
    }

    const user = pageUser();

    // The stored copy of a page reports the user it was stored for, who is the current one already.
    if (! user || document.documentElement.dataset.offlineCopy !== undefined) {
        return;
    }

    await askWorker({ type: 'user', user });

    if (user !== 'guest' && navigator.onLine && ! saveData()) {
        askWorker({ type: 'sync' }, 10 * 60 * 1000);
    }
};

// Time of the stored copy in the page language (de-CH 23.12.2026, 21:40).
const formatTime = (ms) => new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
}).format(new Date(ms));

export const offlineNotice = () => ({
    online: navigator.onLine,
    copy: document.documentElement.dataset.offlineCopy !== undefined,
    copyAt: '',
    flash: false,

    get visible() {
        return ! this.online || this.copy;
    },

    init() {
        const copyAt = Number(document.documentElement.dataset.offlineCopy ?? 0);
        this.copyAt = copyAt > 0 ? formatTime(copyAt) : '';
        this.apply();

        window.addEventListener('online', () => {
            this.online = true;
            this.apply();
        });
        window.addEventListener('offline', () => {
            this.online = false;
            this.apply();
        });

        // Links needing the server (sign-in, backend, editing, language) only flash the notice offline.
        document.addEventListener('click', (event) => {
            const link = event.target.closest?.('[data-online]');

            if (link && this.visible && ! navigator.onLine) {
                event.preventDefault();
                this.flash = true;
                setTimeout(() => (this.flash = false), 1200);
            }
        });
    },

    apply() {
        document.documentElement.classList.toggle('is-offline', this.visible && ! this.online);
    },
});

export const offlineList = ({ appName }) => ({
    entries: [],
    loaded: false,

    async init() {
        const suffix = ` - ${appName}`;
        const entries = (await askWorker({ type: 'list' }, 5000)) ?? [];
        this.entries = entries.map((entry) => ({
            ...entry,
            title: entry.title.endsWith(suffix) ? entry.title.slice(0, -suffix.length) : entry.title,
        }));
        this.loaded = true;
    },

    async clear(question) {
        if (! window.confirm(question)) {
            return;
        }

        await askWorker({ type: 'clear' }, 5000);
        this.entries = [];
    },
});
