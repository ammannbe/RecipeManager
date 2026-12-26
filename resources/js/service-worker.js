// Service worker of RecipeManager, served as /sw.js by App\Http\Controllers\OfflineController (scope "/"), which
// fills in the placeholders below. Not bundled by Vite. See AGENTS.md "Offline reading".
//
// - Push notifications: public/push-sw.js (imported, unchanged handlers).
// - Offline reading: pages marked by the server (X-Offline-Cache: recipe pages, recipe list, season calendar, recipe
//   photos) are kept per user (X-Offline-User) and shown when the network fails; everything else (panel, API, OAuth,
//   MCP, Livewire) is never cached. When the user of a response changes (sign-out, another account, access blocked),
//   the pages and photos of every other user are deleted at once.
// - Navigations are network first, so online the server always answers (no stale app shell, no update prompt);
//   build files are precached per version and kept for the last versions, so stored pages keep their scripts.

const VERSION = '__VERSION__';
const SETTINGS = '__SETTINGS__';
const PRECACHE = '__PRECACHE__';

const PREFIX = 'rm-';
const STATIC_CACHE = `${PREFIX}static-${VERSION}`;
const META_CACHE = `${PREFIX}meta`;
const KEEP_STATIC_VERSIONS = 3;
const SYNC_INTERVAL = 6 * 60 * 60 * 1000;
// Stop filling the device above this share of the quota the browser grants.
const QUOTA_SHARE = 0.5;
const EXCLUDED = /^\/(admin|api|oauth|mcp|livewire|filament|auth|sw\.js|offline\/recipes|push-subscriptions|import-photos|announcements|\.well-known)(\/|$)/;
const PHOTO = /^\/recipes\/\d+\/photos\/[^/]+$/;
const RECIPE = /^\/recipes\/(\d+)$/;

const pagesCache = (user) => `${PREFIX}pages-${user}`;
const photosCache = (user) => `${PREFIX}photos-${user}`;
const userCache = (name) => name.startsWith(`${PREFIX}pages-`) || name.startsWith(`${PREFIX}photos-`);

importScripts('/push-sw.js');

// ---------------------------------------------------------------------------------------------------------------
// Small key/value store in the Cache API (survives the worker being stopped).

const meta = {
    async get(key) {
        const response = await (await caches.open(META_CACHE)).match(`/__meta/${key}`);

        return response ? response.json() : null;
    },
    async set(key, value) {
        await (await caches.open(META_CACHE)).put(`/__meta/${key}`, new Response(JSON.stringify(value)));
    },
};

// ---------------------------------------------------------------------------------------------------------------
// Users: the caches of the current user only.

let currentUser = null;

async function userOf() {
    currentUser ??= await meta.get('user');

    return currentUser;
}

// Deletes the pages and photos of everybody but `user` (null = everybody).
async function purgeExcept(user) {
    const names = await caches.keys();

    await Promise.all(names
        .filter((name) => userCache(name) && name !== pagesCache(user) && name !== photosCache(user))
        .map((name) => caches.delete(name)));
}

// Called with the X-Offline-User of every response and the user a page reports: a change wipes the others' data.
async function noteUser(user) {
    if (! user || ! /^[a-z0-9]{1,40}$/.test(user)) {
        return;
    }

    if (user !== await userOf()) {
        currentUser = user;
        await meta.set('user', user);
        await purgeExcept(user);
        await meta.set('synced', null);
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Lifecycle

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        if (SETTINGS.enabled) {
            const cache = await caches.open(STATIC_CACHE);
            await cache.addAll(PRECACHE.map((url) => new Request(url, { cache: 'reload', credentials: 'same-origin' })));
        }

        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const names = await caches.keys();

        if (! SETTINGS.enabled) {
            // Kill switch (OFFLINE_ENABLED=false): nothing stays on the device, push keeps working.
            await Promise.all(names.filter((name) => name.startsWith(PREFIX)).map((name) => caches.delete(name)));
        } else {
            const versions = [VERSION, ...((await meta.get('versions')) ?? []).filter((version) => version !== VERSION)]
                .slice(0, KEEP_STATIC_VERSIONS);
            await meta.set('versions', versions);
            const keep = versions.map((version) => `${PREFIX}static-${version}`);

            await Promise.all(names
                .filter((name) => name.startsWith(`${PREFIX}static-`) && ! keep.includes(name))
                .map((name) => caches.delete(name)));
        }

        await self.clients.claim();
    })());
});

// ---------------------------------------------------------------------------------------------------------------
// Fetch

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (! SETTINGS.enabled || request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(navigate(event, url));
    } else if (url.pathname.startsWith('/build/') || isPrecached(url)) {
        event.respondWith(fromStatic(request));
    } else if (PHOTO.test(url.pathname)) {
        event.respondWith(photo(event, request));
    }
});

function isPrecached(url) {
    return PRECACHE.includes(url.pathname);
}

async function fromStatic(request) {
    // Favicons carry a cache busting ?v=, build files are hashed.
    const cached = await caches.match(request, { ignoreSearch: ! new URL(request.url).pathname.startsWith('/build/') });

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok && response.type === 'basic' && new URL(request.url).pathname.startsWith('/build/')) {
        const copy = response.clone();
        caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
    }

    return response;
}

async function navigate(event, url) {
    let response;

    try {
        response = await fetch(event.request);
    } catch {
        return offlineAnswer(url);
    }

    await noteUser(response.headers.get('X-Offline-User'));

    if (! EXCLUDED.test(url.pathname)) {
        if (isCacheable(response, 'page')) {
            event.waitUntil(storePage(url.href, response.clone(), 'visit'));
        } else if ([403, 404, 410].includes(response.status)) {
            // The page is gone or no longer ours to read: drop its copy (and the recipe's photos).
            event.waitUntil(forget(url));
        }
    }

    return response;
}

function isCacheable(response, kind) {
    return response.status === 200
        && response.type === 'basic'
        && response.headers.get('X-Offline-Cache') === kind
        && Boolean(currentUser)
        && response.headers.get('X-Offline-User') === currentUser;
}

async function offlineAnswer(url) {
    const user = await userOf();

    if (user && ! EXCLUDED.test(url.pathname)) {
        const cached = await (await caches.open(pagesCache(user))).match(url.href);

        if (cached) {
            return markCopy(cached, cached.headers.get('X-Offline-Cached-At'));
        }
    }

    const fallback = await caches.match(PRECACHE[0]);

    if (fallback) {
        return markCopy(fallback, null);
    }

    return new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
}

// The page shows the offline notice with the time of the copy (html[data-offline-copy], resources/js/offline.js).
async function markCopy(response, cachedAt) {
    const html = await response.text();
    const marked = html.replace(/<html\b/i, `<html data-offline-copy="${cachedAt ? Number(cachedAt) : 0}"`);
    const headers = new Headers(response.headers);
    headers.delete('Content-Length');

    return new Response(marked, { status: 200, headers });
}

async function storePage(href, response, source) {
    const user = currentUser;
    const html = await response.text();
    const title = (html.match(/<title>([^<]*)<\/title>/i)?.[1] ?? '').trim();
    const headers = new Headers({
        'Content-Type': response.headers.get('Content-Type') ?? 'text/html; charset=utf-8',
        'X-Offline-Cached-At': String(Date.now()),
        'X-Offline-Title': encodeURIComponent(decodeEntities(title)),
        'X-Offline-Source': source,
        'X-Offline-Version': response.headers.get('X-Offline-Version') ?? '',
    });

    // Signed out or switched while the page loaded.
    if (! user || user !== currentUser) {
        return;
    }

    const cache = await caches.open(pagesCache(user));
    // Deleting first moves the entry to the end, so trimming drops the least recently stored pages.
    await cache.delete(href);
    await cache.put(href, new Response(html, { headers }));
    await trim(cache, SETTINGS.pages);
}

function decodeEntities(text) {
    return text.replace(/&(amp|lt|gt|quot|#039|#39);/g, (match, entity) => ({ amp: '&', lt: '<', gt: '>', quot: '"', '#039': "'", '#39': "'" })[entity]);
}

async function trim(cache, limit) {
    const keys = await cache.keys();

    await Promise.all(keys.slice(0, Math.max(0, keys.length - limit)).map((key) => cache.delete(key)));
}

async function forget(url) {
    const user = currentUser;

    if (! user) {
        return;
    }

    await (await caches.open(pagesCache(user))).delete(url.href);

    const recipe = url.pathname.match(RECIPE)?.[1];

    if (recipe) {
        const photos = await caches.open(photosCache(user));
        const keys = await photos.keys();
        await Promise.all(keys
            .filter((key) => new URL(key.url).pathname.startsWith(`/recipes/${recipe}/photos/`))
            .map((key) => photos.delete(key)));
    }
}

async function photo(event, request) {
    const user = await userOf();
    const cache = user ? await caches.open(photosCache(user)) : null;
    const cached = await cache?.match(request, { ignoreSearch: true });

    if (cached) {
        return cached;
    }

    const response = await fetch(request);
    await noteUser(response.headers.get('X-Offline-User'));

    if (cache && isCacheable(response, 'photo')) {
        const copy = response.clone();
        event.waitUntil(storePhoto(request.url, copy));
    }

    return response;
}

async function storePhoto(href, response) {
    const user = currentUser;

    if (! user) {
        return;
    }

    const cache = await caches.open(photosCache(user));
    await cache.put(href.split('?')[0], response);
    await trim(cache, SETTINGS.photos);
}

// ---------------------------------------------------------------------------------------------------------------
// Background sync of the signed-in user's recipes (GET /offline/recipes), started by the pages.

let syncing = null;

async function roomLeft() {
    const estimate = await self.navigator.storage?.estimate?.();

    return ! estimate?.quota || (estimate.usage ?? 0) < estimate.quota * QUOTA_SHARE;
}

async function sync(force) {
    const user = await userOf();

    if (! user || user === 'guest') {
        return { status: 'skipped' };
    }

    const synced = await meta.get('synced');

    if (! force && synced?.user === user && Date.now() - synced.at < SYNC_INTERVAL) {
        return { status: 'fresh' };
    }

    const response = await fetch('/offline/recipes', { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
    await noteUser(response.headers.get('X-Offline-User'));

    if (! response.ok || response.headers.get('X-Offline-User') !== user) {
        return { status: 'failed' };
    }

    const data = await response.json();
    const pages = await caches.open(pagesCache(user));
    const photos = await caches.open(photosCache(user));
    const stored = new Map();

    for (const key of await pages.keys()) {
        const entry = await pages.match(key);
        stored.set(new URL(key.url).pathname, { href: key.url, source: entry?.headers.get('X-Offline-Source'), version: entry?.headers.get('X-Offline-Version') });
    }

    const wanted = new Set([...data.pages, ...data.recipes.map((recipe) => recipe.url)]);

    // Recipes no longer listed (access ended, deleted, beyond the limit) leave the device; opened ones stay.
    for (const [path, entry] of stored) {
        if (entry.source === 'sync' && ! wanted.has(path)) {
            await forget(new URL(entry.href));
        }
    }

    let fetched = 0;

    for (const item of [...data.pages.map((url) => ({ url, version: null, photos: [] })), ...data.recipes]) {
        if (currentUser !== user || ! await roomLeft()) {
            break;
        }

        const href = new URL(item.url, self.location.origin).href;
        const known = stored.get(item.url);

        if (! item.version || known?.version !== item.version || known?.source !== 'sync') {
            try {
                const page = await fetch(href, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
                await noteUser(page.headers.get('X-Offline-User'));

                if (isCacheable(page, 'page')) {
                    await storePage(href, page, 'sync');
                    fetched++;
                } else if ([403, 404, 410].includes(page.status)) {
                    await forget(new URL(href));
                }
            } catch {
                return { status: 'offline', fetched };
            }
        }

        for (const path of item.photos ?? []) {
            const photoHref = new URL(path, self.location.origin).href;

            if (await photos.match(photoHref, { ignoreSearch: true })) {
                continue;
            }

            try {
                const image = await fetch(photoHref, { credentials: 'same-origin' });

                if (isCacheable(image, 'photo')) {
                    await storePhoto(photoHref, image);
                }
            } catch {
                return { status: 'offline', fetched };
            }
        }
    }

    if (currentUser === user) {
        await meta.set('synced', { user, at: Date.now() });
    }

    return { status: 'done', fetched };
}

// The pages kept for the current user, for the offline page.
async function list() {
    const user = await userOf();

    if (! user) {
        return [];
    }

    const cache = await caches.open(pagesCache(user));
    const entries = [];

    for (const key of await cache.keys()) {
        const response = await cache.match(key);
        const path = new URL(key.url).pathname;

        if (RECIPE.test(path)) {
            entries.push({
                url: key.url,
                title: decodeURIComponent(response?.headers.get('X-Offline-Title') ?? ''),
                cachedAt: Number(response?.headers.get('X-Offline-Cached-At') ?? 0),
            });
        }
    }

    return entries.sort((a, b) => a.title.localeCompare(b.title));
}

self.addEventListener('message', (event) => {
    const message = event.data ?? {};
    const reply = (value) => event.ports[0]?.postMessage(value);

    const work = (async () => {
        if (message.type === 'user') {
            await noteUser(message.user);
            reply({ ok: true });
        } else if (message.type === 'sync' && SETTINGS.enabled) {
            syncing ??= sync(Boolean(message.force)).finally(() => (syncing = null));
            reply(await syncing.catch(() => ({ status: 'failed' })));
        } else if (message.type === 'list') {
            reply(await list());
        } else if (message.type === 'clear') {
            await purgeExcept(null);
            await meta.set('synced', null);
            reply({ ok: true });
        }
    })();

    event.waitUntil(work);
});
