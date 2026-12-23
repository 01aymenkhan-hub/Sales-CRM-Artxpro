/**
 * Sales CRM Real-Time Notification System
 * - Slack-like bottom-right stacked toasts (slide-in, 5s auto-dismiss, hover-pause, progress bar, click-to-navigate)
 * - Subtle Slack-like Web Audio API chime with volume control, autoplay unlock, cross-tab deduplication & self-action silence
 * - Real Browser / Desktop Web Push (Service Worker + VAPID) with explicit user permission button & multi-device management
 * - Synchronized header notification bell badge & history updates
 */

const TOAST_DURATION_MS = 5000;
const MAX_VISIBLE_TOASTS = 5;
const STORAGE_CAP = 200;

let config = null;
let lastSeenId = 0;
let pollTimer = null;
let isFetching = false;
let audioCtx = null;
let audioUnlocked = false;
let broadcastChannel = null;
let swRegistration = null;
const memorySeenIds = new Set();

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getStorageKey(prefix) {
    return `${prefix}_u${config?.userId || 0}`;
}

function readIdSet(storageKey) {
    try {
        const raw = localStorage.getItem(storageKey);
        const arr = raw ? JSON.parse(raw) : [];
        return Array.isArray(arr) ? arr : [];
    } catch (e) {
        return [];
    }
}

function hasRecordedId(storageKey, id) {
    return readIdSet(storageKey).includes(Number(id));
}

function recordId(storageKey, id) {
    try {
        const numId = Number(id);
        const list = readIdSet(storageKey);
        if (list.includes(numId)) return false;
        list.push(numId);
        const trimmed = list.slice(-STORAGE_CAP);
        localStorage.setItem(storageKey, JSON.stringify(trimmed));
        return true;
    } catch (e) {
        return true;
    }
}

/* ============================================================================
 * 1. SLACK-LIKE SUBTLE WEB AUDIO CHIME (AUTOPLAY SAFE + VOLUME CONTROLLED)
 * ========================================================================== */
function unlockAudio() {
    if (audioUnlocked) return;
    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;
        if (!audioCtx) {
            audioCtx = new AudioContextClass();
        }
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
        }
        audioUnlocked = true;
    } catch (e) {
        // Ignore if Web Audio is unavailable
    }
}

function bindFirstInteractionAudioUnlock() {
    const events = ['pointerdown', 'keydown', 'click', 'touchstart'];
    const handler = () => {
        unlockAudio();
        events.forEach((evt) => document.removeEventListener(evt, handler, true));
    };
    events.forEach((evt) => document.addEventListener(evt, handler, { capture: true, passive: true }));
}

function playSlackChime(volumePercent = 70, severity = 'info') {
    const vol = Math.max(0, Math.min(100, Number(volumePercent)));
    if (vol <= 0) return;

    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;

        if (!audioCtx) {
            audioCtx = new AudioContextClass();
        }
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
            // If browser still blocks autoplay prior to first user interaction, skip silently
            if (audioCtx.state === 'suspended') return;
        }

        const now = audioCtx.currentTime;
        const gainScale = (vol / 100) * 0.22; // Subtle, clean studio loudness

        // Warm Slack-like two-note chime (or subtle three-note pulse for urgent)
        const notes =
            severity === 'urgent'
                ? [
                      { freq: 659.25, offset: 0.0, dur: 0.14 }, // E5
                      { freq: 880.0, offset: 0.11, dur: 0.14 }, // A5
                      { freq: 1046.5, offset: 0.22, dur: 0.24 }, // C6
                  ]
                : severity === 'warning'
                ? [
                      { freq: 587.33, offset: 0.0, dur: 0.16 }, // D5
                      { freq: 783.99, offset: 0.13, dur: 0.24 }, // G5
                  ]
                : [
                      { freq: 659.25, offset: 0.0, dur: 0.15 }, // E5
                      { freq: 987.77, offset: 0.12, dur: 0.28 }, // B5
                  ];

        notes.forEach((n) => {
            const osc = audioCtx.createOscillator();
            const overtone = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            const overtoneGain = audioCtx.createGain();

            osc.type = 'sine';
            osc.frequency.setValueAtTime(n.freq, now + n.offset);

            overtone.type = 'triangle';
            overtone.frequency.setValueAtTime(n.freq * 2, now + n.offset);

            gain.gain.setValueAtTime(0.0001, now + n.offset);
            gain.gain.exponentialRampToValueAtTime(gainScale, now + n.offset + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + n.offset + n.dur);

            overtoneGain.gain.setValueAtTime(0.0001, now + n.offset);
            overtoneGain.gain.exponentialRampToValueAtTime(gainScale * 0.14, now + n.offset + 0.012);
            overtoneGain.gain.exponentialRampToValueAtTime(0.0001, now + n.offset + n.dur * 0.7);

            osc.connect(gain);
            overtone.connect(overtoneGain);
            gain.connect(audioCtx.destination);
            overtoneGain.connect(audioCtx.destination);

            osc.start(now + n.offset);
            osc.stop(now + n.offset + n.dur + 0.02);
            overtone.start(now + n.offset);
            overtone.stop(now + n.offset + n.dur + 0.02);
        });
    } catch (e) {
        // Safe non-blocking fallback
    }
}

function playSoundOnceForNotification(notif) {
    if (!notif || !notif.should_play_sound) return;
    // Double-guard: NEVER play sound for the user's own action
    if (notif.is_self_action && !notif.force_test) return;

    const soundKey = getStorageKey('crm_notif_sound');
    if (hasRecordedId(soundKey, notif.id)) return;
    recordId(soundKey, notif.id);

    const vol = config?.preferences?.sound_volume ?? 70;
    playSlackChime(vol, notif.severity || 'info');
}

/* ============================================================================
 * 2. MODERN BOTTOM-RIGHT STACKED TOAST ENGINE (5s + PROGRESS BAR + CLICK NAV)
 * ========================================================================== */
function getSeverityMeta(severity) {
    switch (severity) {
        case 'success':
            return {
                accent: 'bg-emerald-500',
                iconWrap: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
                badge: 'badge-emerald',
                label: 'Success',
                progress: '#10B981',
            };
        case 'warning':
            return {
                accent: 'bg-amber-500',
                iconWrap: 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
                badge: 'badge-amber',
                label: 'Warning',
                progress: '#F59E0B',
            };
        case 'urgent':
            return {
                accent: 'bg-rose-500',
                iconWrap: 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
                badge: 'badge-rose',
                label: 'Urgent',
                progress: '#F43F5E',
            };
        default:
            return {
                accent: 'bg-[#365CF5]',
                iconWrap: 'bg-[#365CF5]/15 text-[#365CF5] dark:text-blue-400',
                badge: 'badge-blue',
                label: 'Info',
                progress: '#365CF5',
            };
    }
}

function ensureToastStack() {
    let stack = document.getElementById('crm-toast-stack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'crm-toast-stack';
        stack.setAttribute('aria-live', 'polite');
        stack.setAttribute('aria-atomic', 'false');
        stack.className =
            'fixed bottom-4 right-4 z-[90] flex flex-col-reverse gap-3 w-[calc(100vw-2rem)] sm:w-[390px] max-w-[390px] pointer-events-none';
        document.body.appendChild(stack);
    }
    return stack;
}

function markNotificationReadInBackground(notificationId) {
    if (!config?.readUrlTemplate || !notificationId) return;
    const url = config.readUrlTemplate.replace('__ID__', String(notificationId));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    try {
        fetch(url, {
            method: 'POST',
            keepalive: true,
            headers: {
                'X-CSRF-TOKEN': csrf || '',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (data && typeof data.unread_count === 'number') {
                    updateBellBadge(data.unread_count, false);
                }
            })
            .catch(() => {});
    } catch (e) {
        // Non-blocking
    }
}

function showToast(notif) {
    const stack = ensureToastStack();
    const meta = getSeverityMeta(notif.severity);

    // Cap simultaneous visible toasts so viewport stays tidy
    while (stack.children.length >= MAX_VISIBLE_TOASTS) {
        const oldest = stack.firstElementChild;
        if (oldest) oldest.remove();
        else break;
    }

    const toast = document.createElement('div');
    toast.className =
        'crm-toast-card crm-toast-enter pointer-events-auto relative overflow-hidden rounded-2xl border crm-border shadow-2xl cursor-pointer select-none transition-transform hover:-translate-y-0.5';
    toast.style.backgroundColor = 'var(--bg-card)';
    toast.setAttribute('role', notif.severity === 'urgent' ? 'alert' : 'status');
    toast.dataset.notificationId = String(notif.id || '');

    const actorChip = notif.actor_name
        ? `<span class="inline-flex items-center gap-1 font-semibold truncate max-w-[160px]" style="color: var(--text-secondary);">
                <i data-lucide="user" class="w-3 h-3 flex-shrink-0"></i>
                ${escapeHtml(notif.actor_name)}
           </span>
           <span class="opacity-40">&middot;</span>`
        : '';

    const severityPill =
        notif.severity === 'urgent' || notif.severity === 'warning'
            ? `<span class="crm-badge ${meta.badge} !py-0 !px-1.5 !text-[10px]">${meta.label}</span>`
            : '';

    toast.innerHTML = `
        <div class="absolute inset-y-0 left-0 w-1 ${meta.accent}"></div>
        <div class="p-3.5 pl-4 pr-3 flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0 mt-0.5 ${meta.iconWrap}">
                <i data-lucide="${escapeHtml(notif.icon || 'bell')}" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                        <h4 class="font-display font-bold text-[13px] leading-snug truncate" style="color: var(--text-primary);">
                            ${escapeHtml(notif.title)}
                        </h4>
                        ${severityPill}
                    </div>
                    <button type="button"
                            data-toast-dismiss
                            aria-label="Dismiss notification"
                            class="p-1 -mr-1 -mt-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors flex-shrink-0">
                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    </button>
                </div>
                <p class="text-xs mt-1 leading-relaxed line-clamp-2" style="color: var(--text-secondary);">
                    ${escapeHtml(notif.message)}
                </p>
                <div class="mt-2 flex items-center gap-1.5 text-[11px]" style="color: var(--text-muted);">
                    ${actorChip}
                    <span>${escapeHtml(notif.time_label || 'Just now')}</span>
                </div>
            </div>
        </div>
        <div class="h-[3px] w-full bg-slate-200/60 dark:bg-slate-800/80 overflow-hidden">
            <div data-toast-progress class="h-full origin-left" style="background-color: ${meta.progress}; width: 100%;"></div>
        </div>
    `;

    // Timer + animated progress bar with hover pause/resume
    let remaining = TOAST_DURATION_MS;
    let startedAt = performance.now();
    let timerId = null;
    let dismissed = false;
    const progressEl = toast.querySelector('[data-toast-progress]');

    const dismiss = () => {
        if (dismissed) return;
        dismissed = true;
        if (timerId) clearTimeout(timerId);
        toast.classList.remove('crm-toast-enter');
        toast.classList.add('crm-toast-exit');
        setTimeout(() => toast.remove(), 260);
    };

    const startTimer = () => {
        startedAt = performance.now();
        if (progressEl) {
            progressEl.style.transition = `width ${remaining}ms linear`;
            requestAnimationFrame(() => {
                progressEl.style.width = '0%';
            });
        }
        timerId = setTimeout(dismiss, remaining);
    };

    const pauseTimer = () => {
        if (timerId) clearTimeout(timerId);
        const elapsed = performance.now() - startedAt;
        remaining = Math.max(250, remaining - elapsed);
        if (progressEl) {
            const pct = (remaining / TOAST_DURATION_MS) * 100;
            progressEl.style.transition = 'none';
            progressEl.style.width = `${pct}%`;
        }
    };

    toast.addEventListener('mouseenter', pauseTimer);
    toast.addEventListener('mouseleave', startTimer);

    const dismissBtn = toast.querySelector('[data-toast-dismiss]');
    dismissBtn?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        dismiss();
    });

    toast.addEventListener('click', () => {
        if (notif.id) {
            markNotificationReadInBackground(notif.id);
        }
        dismiss();
        if (notif.action_url) {
            window.location.href = notif.action_url;
        }
    });

    stack.appendChild(toast);
    if (window.refreshIcons) window.refreshIcons();
    startTimer();
}

/* ============================================================================
 * 3. HEADER NOTIFICATION BELL SYNCHRONIZATION
 * ========================================================================== */
function updateBellBadge(count, pulse = false) {
    const num = Math.max(0, Number(count) || 0);
    const badge = document.getElementById('crm-bell-badge');
    const bellLink = document.getElementById('crm-bell-link');
    if (!badge) return;

    const prev = Number(badge.dataset.count || 0);
    badge.dataset.count = String(num);
    badge.textContent = num > 99 ? '99+' : String(num);
    badge.classList.toggle('hidden', num === 0);
    badge.classList.toggle('inline-flex', num > 0);

    if (pulse && num > prev && bellLink) {
        bellLink.classList.add('crm-bell-ring');
        setTimeout(() => bellLink.classList.remove('crm-bell-ring'), 700);
    }

    const pageUnreadEl = document.getElementById('crm-page-unread-count');
    if (pageUnreadEl) {
        pageUnreadEl.textContent = String(num);
    }
}

/* ============================================================================
 * 4. REAL-TIME CURSOR FEED & CROSS-TAB DEDUPLICATION
 * ========================================================================== */
function handleIncomingNotifications(notifications, unreadCount, newLatestId, updatedPrefs) {
    if (updatedPrefs) {
        config.preferences = updatedPrefs;
    }

    if (typeof newLatestId === 'number' && newLatestId > lastSeenId) {
        lastSeenId = newLatestId;
    }

    const seenKey = getStorageKey('crm_notif_seen');
    let showedAny = false;

    (notifications || []).forEach((notif) => {
        const nid = Number(notif.id);
        if (!nid || memorySeenIds.has(nid)) return;
        memorySeenIds.add(nid);

        const alreadyShownGlobally = hasRecordedId(seenKey, nid);
        if (!alreadyShownGlobally) {
            recordId(seenKey, nid);
            if (notif.should_toast) {
                showToast(notif);
                showedAny = true;
            }
            playSoundOnceForNotification(notif);
        }
    });

    if (typeof unreadCount === 'number') {
        updateBellBadge(unreadCount, showedAny);
    }

    if (broadcastChannel && showedAny) {
        try {
            broadcastChannel.postMessage({
                type: 'SYNC_STATE',
                latest_id: lastSeenId,
                unread_count: unreadCount,
            });
        } catch (e) {}
    }
}

async function pollNotificationFeed() {
    if (!config?.feedUrl || isFetching) return;
    isFetching = true;

    try {
        const url = new URL(config.feedUrl, window.location.origin);
        url.searchParams.set('after_id', String(lastSeenId));

        const res = await fetch(url.toString(), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (res.status === 401 || res.status === 419) {
            stopPolling();
            return;
        }
        if (!res.ok) return;

        const data = await res.json();
        handleIncomingNotifications(
            data.notifications || [],
            data.unread_count,
            data.latest_id,
            data.preferences
        );
    } catch (e) {
        // Silent retry on temporary network drop
    } finally {
        isFetching = false;
        scheduleNextPoll();
    }
}

function scheduleNextPoll() {
    if (pollTimer) clearTimeout(pollTimer);
    const delay = document.visibilityState === 'visible' ? 3500 : 20000;
    pollTimer = setTimeout(pollNotificationFeed, delay);
}

function stopPolling() {
    if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }
}

/* ============================================================================
 * 5. BROWSER WEB PUSH + SERVICE WORKER MANAGER (EXPLICIT PERMISSION FLOW)
 * ========================================================================== */
function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

function arrayBufferToBase64Url(buffer) {
    if (!buffer) return '';
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.byteLength; i++) {
        binary += String.fromCharCode(bytes[i]);
    }
    return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

async function initServiceWorker() {
    if (!('serviceWorker' in navigator)) return null;
    try {
        swRegistration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data && event.data.type === 'CRM_PUSH_RECEIVED') {
                if (typeof event.data.unread_count === 'number') {
                    updateBellBadge(event.data.unread_count, true);
                }
                pollNotificationFeed();
            }
        });
        return swRegistration;
    } catch (e) {
        return null;
    }
}

async function refreshPushUiStatus() {
    const statusBadge = document.getElementById('crm-push-status-badge');
    const statusText = document.getElementById('crm-push-status-text');
    const enableBtn = document.getElementById('crm-push-enable-btn');
    const disableBtn = document.getElementById('crm-push-disable-btn');
    if (!statusBadge) return;

    const setVisible = (el, visible) => {
        if (!el) return;
        el.classList.toggle('hidden', !visible);
        el.style.display = visible ? '' : 'none';
    };

    const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    if (!supported) {
        statusBadge.className = 'crm-badge badge-slate';
        statusBadge.textContent = 'Unsupported Browser';
        if (statusText) statusText.textContent = 'This browser does not support Web Push API notifications.';
        setVisible(enableBtn, false);
        setVisible(disableBtn, false);
        return;
    }

    if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
        statusBadge.className = 'crm-badge badge-amber';
        statusBadge.textContent = 'HTTPS Required';
        if (statusText) statusText.textContent = 'Open the CRM via your HTTPS ngrok or production domain to enable browser push notifications.';
        setVisible(enableBtn, false);
        setVisible(disableBtn, false);
        return;
    }

    if (!config?.vapidPublicKey) {
        statusBadge.className = 'crm-badge badge-amber';
        statusBadge.textContent = 'VAPID Not Configured';
        if (statusText) statusText.textContent = 'Server VAPID keys are not configured yet.';
        setVisible(enableBtn, false);
        setVisible(disableBtn, false);
        return;
    }

    const perm = Notification.permission;
    const reg = swRegistration || (await initServiceWorker());
    const existingSub = reg ? await reg.pushManager.getSubscription() : null;

    if (perm === 'denied') {
        statusBadge.className = 'crm-badge badge-rose';
        statusBadge.textContent = 'Permission Blocked';
        if (statusText) {
            statusText.textContent =
                'Browser notifications are blocked for this site. Click the lock/site icon in your browser address bar, set Notifications to Allow, and reload.';
        }
        setVisible(enableBtn, false);
        setVisible(disableBtn, false);
    } else if (perm === 'granted' && existingSub) {
        statusBadge.className = 'crm-badge badge-emerald';
        statusBadge.textContent = 'Enabled on This Browser';
        if (statusText) {
            statusText.textContent = 'This browser is actively subscribed to real desktop push alerts even when the CRM tab is in the background.';
        }
        setVisible(enableBtn, false);
        setVisible(disableBtn, true);
    } else if (perm === 'granted' && !existingSub) {
        statusBadge.className = 'crm-badge badge-amber';
        statusBadge.textContent = 'Permission Granted (Not Subscribed)';
        if (statusText) {
            statusText.textContent = 'Permission is granted — click Enable Push Notifications to subscribe this device.';
        }
        setVisible(enableBtn, true);
        setVisible(disableBtn, false);
    } else {
        statusBadge.className = 'crm-badge badge-slate';
        statusBadge.textContent = 'Not Enabled';
        if (statusText) {
            statusText.textContent = 'Click Enable Push Notifications to receive instant desktop alerts when the CRM tab is inactive.';
        }
        setVisible(enableBtn, true);
        setVisible(disableBtn, false);
    }
}

async function enableBrowserPush() {
    const statusText = document.getElementById('crm-push-status-text');
    const enableBtn = document.getElementById('crm-push-enable-btn');
    if (!config?.vapidPublicKey || !config?.subscribeUrl) return;

    if (enableBtn) enableBtn.disabled = true;
    try {
        // Ask browser permission ONLY in direct response to user clicking Enable Push Notifications
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            await refreshPushUiStatus();
            return;
        }

        const reg = swRegistration || (await initServiceWorker());
        if (!reg) {
            if (statusText) statusText.textContent = 'Could not register Service Worker (/sw.js).';
            return;
        }
        await navigator.serviceWorker.ready;

        let sub = await reg.pushManager.getSubscription();
        if (!sub) {
            sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(config.vapidPublicKey),
            });
        }

        const rawJson = sub.toJSON ? sub.toJSON() : {};
        const p256dh = rawJson.keys?.p256dh || arrayBufferToBase64Url(sub.getKey?.('p256dh'));
        const auth = rawJson.keys?.auth || arrayBufferToBase64Url(sub.getKey?.('auth'));
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        const res = await fetch(config.subscribeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf || '',
            },
            body: JSON.stringify({
                endpoint: sub.endpoint,
                public_key: p256dh,
                auth_token: auth,
                content_encoding: (PushManager.supportedContentEncodings || ['aes128gcm'])[0] || 'aes128gcm',
            }),
        });

        const data = await res.json();
        if (res.ok && data.success) {
            const pushCheckbox = document.getElementById('pref_browser_push_enabled');
            if (pushCheckbox) pushCheckbox.checked = true;
            await refreshPushUiStatus();
            window.location.reload();
        } else if (statusText) {
            statusText.textContent = data.message || 'Failed to save push subscription.';
        }
    } catch (err) {
        if (statusText) statusText.textContent = 'Push registration error: ' + err.message;
    } finally {
        if (enableBtn) enableBtn.disabled = false;
    }
}

async function disableBrowserPush() {
    const disableBtn = document.getElementById('crm-push-disable-btn');
    if (disableBtn) disableBtn.disabled = true;

    try {
        const reg = swRegistration || (await initServiceWorker());
        const sub = reg ? await reg.pushManager.getSubscription() : null;
        const endpoint = sub ? sub.endpoint : null;

        if (sub) {
            await sub.unsubscribe().catch(() => {});
        }

        if (endpoint && config?.unsubscribeUrl) {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            await fetch(config.unsubscribeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf || '',
                },
                body: JSON.stringify({ endpoint }),
            });
        }

        await refreshPushUiStatus();
        window.location.reload();
    } finally {
        if (disableBtn) disableBtn.disabled = false;
    }
}

/* ============================================================================
 * 6. BOOTSTRAP
 * ========================================================================== */
export function initCrmNotifications() {
    const cfgEl = document.getElementById('crm-notification-config');
    if (!cfgEl) return;

    try {
        config = JSON.parse(cfgEl.textContent || '{}');
    } catch (e) {
        return;
    }

    lastSeenId = Number(config.latestId || 0);
    bindFirstInteractionAudioUnlock();
    initServiceWorker().then(() => refreshPushUiStatus());

    if ('BroadcastChannel' in window) {
        try {
            broadcastChannel = new BroadcastChannel(`crm_notif_channel_u${config.userId}`);
            broadcastChannel.onmessage = (event) => {
                if (event.data?.type === 'SYNC_STATE') {
                    if (event.data.latest_id > lastSeenId) {
                        lastSeenId = event.data.latest_id;
                    }
                    if (typeof event.data.unread_count === 'number') {
                        updateBellBadge(event.data.unread_count, false);
                    }
                }
            };
        } catch (e) {}
    }

    // Bind preference controls if present on /notifications
    document.getElementById('crm-push-enable-btn')?.addEventListener('click', enableBrowserPush);
    document.getElementById('crm-push-disable-btn')?.addEventListener('click', disableBrowserPush);

    const volSlider = document.getElementById('pref_sound_volume');
    const volLabel = document.getElementById('pref_sound_volume_label');
    volSlider?.addEventListener('input', () => {
        if (volLabel) volLabel.textContent = `${volSlider.value}%`;
    });

    document.getElementById('crm-test-sound-btn')?.addEventListener('click', () => {
        unlockAudio();
        const vol = volSlider ? Number(volSlider.value) : (config?.preferences?.sound_volume ?? 70);
        playSlackChime(vol, 'info');
    });

    document.getElementById('crm-send-test-notif-btn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        unlockAudio();
        btn.disabled = true;
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const severitySel = document.getElementById('crm-test-notif-severity');
            const res = await fetch(config.testUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf || '',
                },
                body: JSON.stringify({
                    severity: severitySel ? severitySel.value : 'info',
                }),
            });
            if (res.ok) {
                pollNotificationFeed();
            }
        } finally {
            setTimeout(() => {
                btn.disabled = false;
            }, 600);
        }
    });

    // Wake immediately when tab regains visibility/focus
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            pollNotificationFeed();
        }
    });
    window.addEventListener('focus', () => pollNotificationFeed());

    // Expose safe public helper for preview/debugging
    window.crmNotifications = {
        playPreviewSound: (vol = 70, severity = 'info') => {
            unlockAudio();
            playSlackChime(vol, severity);
        },
        showToast,
        pollNow: pollNotificationFeed,
        enableBrowserPush,
        disableBrowserPush,
    };

    scheduleNextPoll();
}
