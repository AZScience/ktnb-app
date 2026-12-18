import { applyI18n, getLanguage, setLanguage, t } from './language.js';

function formatTimeAgo(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';

    const now = new Date();
    const diffSec = Math.floor((now - date) / 1000);
    const diffMin = Math.floor(diffSec / 60);
    const diffHour = Math.floor(diffMin / 60);
    const diffDay = Math.floor(diffHour / 24);

    if (diffSec < 60) return t('Vừa xong');
    if (diffMin < 60) return `${diffMin} ${getLanguage() === 'en' ? 'min ago' : 'phút trước'}`;
    if (diffHour < 24) return `${diffHour} ${getLanguage() === 'en' ? 'hr ago' : 'giờ trước'}`;
    if (diffDay < 7) return `${diffDay} ${getLanguage() === 'en' ? 'days ago' : 'ngày trước'}`;

    const d = String(date.getDate()).padStart(2, '0');
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const y = date.getFullYear();
    const h = String(date.getHours()).padStart(2, '0');
    const min = String(date.getMinutes()).padStart(2, '0');

    return `${d}/${m}/${y} ${h}:${min}`;
}

function initials(name) {
    return (name || '?').trim().charAt(0).toUpperCase();
}

export function registerHeader(Alpine) {
    Alpine.data('nttuHeader', (config = {}) => ({
        notifOpen: false,
        notifTab: 'messages',
        userMenuOpen: false,
        langMenuOpen: false,
        unreadCount: config.unreadCount || 0,
        notifications: config.notifications || [],
        headerReminders: [],
        reminderBusyId: null,
        language: 'vi',
        routes: config.routes || {},
        pollTimer: null,

        get dueHeaderReminderCount() {
            return (this.headerReminders || []).length;
        },

        get totalBellCount() {
            return (Number(this.unreadCount) || 0) + this.dueHeaderReminderCount;
        },

        init() {
            this.language = getLanguage();
            applyI18n(this.language);

            this.$nextTick(() => {
                document.addEventListener('click', (event) => {
                    if (!this.$el.contains(event.target)) {
                        this.closeMenus();
                    }
                });
            });

            if (this.routes.notifications || this.routes.reminders) {
                const loadAll = () => {
                    this.refreshNotifications();
                    this.refreshHeaderReminders();
                };
                if ('requestIdleCallback' in window) {
                    window.requestIdleCallback(loadAll, { timeout: 1200 });
                } else {
                    window.setTimeout(loadAll, 500);
                }

                // Poll ngầm định kỳ mỗi 15s khi tab đang hiển thị + đồng bộ ngay khi quay lại tab
                this.pollTimer = window.setInterval(() => {
                    if (!document.hidden) {
                        loadAll();
                    }
                }, 15000);

                this._onVisibilityChange = () => {
                    if (!document.hidden) {
                        loadAll();
                    }
                };
                document.addEventListener('visibilitychange', this._onVisibilityChange);

                this._onRemindersChanged = () => {
                    this.refreshHeaderReminders();
                };
                window.addEventListener('nttu-reminders-changed', this._onRemindersChanged);
            }
        },

        destroy() {
            if (this.pollTimer) {
                window.clearInterval(this.pollTimer);
                this.pollTimer = null;
            }
            if (this._onVisibilityChange) {
                document.removeEventListener('visibilitychange', this._onVisibilityChange);
                this._onVisibilityChange = null;
            }
            if (this._onRemindersChanged) {
                window.removeEventListener('nttu-reminders-changed', this._onRemindersChanged);
                this._onRemindersChanged = null;
            }
        },

        formatTimeAgo,
        initials,
        t,

        closeMenus() {
            this.notifOpen = false;
            this.userMenuOpen = false;
            this.langMenuOpen = false;
        },

        toggleNotif() {
            const opening = !this.notifOpen;
            this.closeMenus();
            this.notifOpen = opening;
            if (opening) {
                if ((Number(this.unreadCount) || 0) === 0 && this.headerReminders.length > 0) {
                    this.notifTab = 'reminders';
                }
                this.refreshNotifications();
                this.refreshHeaderReminders();
            }
        },

        toggleUserMenu() {
            const opening = !this.userMenuOpen;
            this.closeMenus();
            this.userMenuOpen = opening;
        },

        toggleLangMenu() {
            const opening = !this.langMenuOpen;
            this.closeMenus();
            this.langMenuOpen = opening;
        },

        openMessage(readUrl) {
            if (readUrl) {
                window.location.href = readUrl;
            }
        },

        async refreshNotifications() {
            const url = this.routes.notifications;
            if (!url) return;

            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;

                const data = await res.json();
                this.unreadCount = data.unread_count || 0;
                this.notifications = data.items || [];
            } catch {
                // ignore
            }
        },

        async refreshHeaderReminders() {
            const url = this.routes.reminders || '/schedule-reminders/due';
            try {
                const res = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                const data = await res.json();
                const all = Array.isArray(data?.reminders) ? data.reminders : [];
                const visible = all.filter((r) => (r.notify_type || 'both') !== 'popup');
                this.headerReminders = visible;
                this.maybeAlertHeaderOnlyReminders(visible);
            } catch {
                // ignore
            }
        },

        maybeAlertHeaderOnlyReminders(list) {
            const headerOnly = (list || []).filter((r) => (r.notify_type || 'both') === 'header');
            if (headerOnly.length === 0) return;
            const STORE_KEY = 'nttu_header_reminders_alert_ts';
            let map = {};
            try {
                map = JSON.parse(sessionStorage.getItem(STORE_KEY) || '{}') || {};
            } catch {
                map = {};
            }
            const now = Date.now();
            let shouldRing = false;
            for (const rem of headerOnly) {
                const token = `${rem.id}:${rem.remind_at}`;
                const lastTs = Number(map[token] || 0);
                const repeatEnabled = rem.repeat_enabled !== false;
                const intervalMs = Math.max(1, Number(rem.repeat_interval_minutes) || 5) * 60 * 1000;
                if (!lastTs || (repeatEnabled && (now - lastTs) >= intervalMs)) {
                    map[token] = now;
                    shouldRing = true;
                }
            }
            if (shouldRing) {
                try {
                    sessionStorage.setItem(STORE_KEY, JSON.stringify(map));
                } catch {}
                try {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (!AudioCtx) return;
                    const ctx = new AudioCtx();
                    const t0 = ctx.currentTime;
                    [880, 1174.66].forEach((freq, i) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(freq, t0 + i * 0.16);
                        gain.gain.setValueAtTime(0.001, t0 + i * 0.16);
                        gain.gain.exponentialRampToValueAtTime(0.07, t0 + i * 0.16 + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.001, t0 + i * 0.16 + 0.25);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(t0 + i * 0.16);
                        osc.stop(t0 + i * 0.16 + 0.28);
                    });
                } catch {}
            }
        },

        async snoozeReminder(rem, minutes = 10) {
            if (!rem?.id || this.reminderBusyId) return;
            this.reminderBusyId = rem.id;
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch(`/schedule-reminders/${rem.id}/snooze`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ minutes }),
                });
                if (res.ok) {
                    await this.refreshHeaderReminders();
                    window.dispatchEvent(new CustomEvent('nttu-reminders-changed'));
                }
            } finally {
                this.reminderBusyId = null;
            }
        },

        async dismissReminder(rem) {
            if (!rem?.id || this.reminderBusyId) return;
            this.reminderBusyId = rem.id;
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch(`/schedule-reminders/${rem.id}`, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (res.ok) {
                    this.headerReminders = this.headerReminders.filter((r) => r.id !== rem.id);
                    window.dispatchEvent(new CustomEvent('nttu-reminders-changed'));
                }
            } finally {
                this.reminderBusyId = null;
            }
        },

        async markAllRead() {
            const url = this.routes.markAllRead;
            if (!url) return;

            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token || '',
                    },
                });
                if (!res.ok) return;

                this.unreadCount = 0;
                this.notifications = [];
            } catch {
                // ignore
            }
        },

        chooseLanguage(lang) {
            this.language = lang;
            setLanguage(lang);
            this.langMenuOpen = false;
        },
    }));
}
