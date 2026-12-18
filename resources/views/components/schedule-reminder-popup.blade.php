<div
    x-data="nttuScheduleReminderWidget()"
    x-init="init()"
    x-show="unhiddenReminders.length > 0"
    x-cloak
    class="pointer-events-none fixed bottom-4 right-4 z-[85] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2.5"
    aria-live="polite"
>
    <template x-for="rem in visibleReminders" :key="rem.id + '_' + rem.remind_at">
        <div class="pointer-events-auto overflow-hidden rounded-xl border border-amber-200 border-l-4 border-l-amber-500 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-2 bg-amber-50/70 px-3.5 py-2.5 border-b border-amber-100">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-bold text-amber-900">Đến giờ kiểm tra lớp</span>
                            <span class="rounded bg-amber-200/80 px-1.5 py-0.5 text-[10px] font-bold text-amber-900" x-text="rem.remind_at_hm"></span>
                        </div>
                        <p class="truncate text-[11px] text-amber-700" x-text="rem.module_title"></p>
                    </div>
                </div>
                <button type="button" @click="hideTemporarily(rem)" :disabled="busyId === rem.id"
                    class="rounded p-1 text-gray-400 hover:bg-amber-100 hover:text-gray-700"
                    :title="rem.repeat_enabled ? ('Tạm ẩn — sẽ báo lại sau ' + (rem.repeat_interval_minutes || 5) + ' phút') : 'Ẩn thông báo'">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="px-3.5 py-2.5 text-xs text-gray-700 space-y-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span class="font-bold text-gray-900" x-text="rem.room || 'Chưa rõ phòng'"></span>
                    <span x-show="rem.period" class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-700" x-text="'Tiết ' + rem.period"></span>
                    <span x-show="rem.class_name" class="text-gray-600" x-text="rem.class_name"></span>
                </div>
                <p x-show="rem.content" class="line-clamp-2 text-[11px] text-gray-600" x-text="rem.content"></p>
                <p x-show="rem.lecturer" class="truncate text-[11px] text-gray-500">
                    GV: <span class="font-medium text-gray-700" x-text="rem.lecturer"></span>
                </p>
            </div>
            <div class="flex items-center justify-end gap-1.5 border-t border-gray-100 bg-slate-50/70 px-3 py-2">
                <button type="button" @click="dismiss(rem)" :disabled="busyId === rem.id"
                    class="rounded-md border border-gray-200 bg-white px-2.5 py-1.5 text-[11px] font-medium text-gray-600 hover:bg-gray-100 disabled:opacity-50">
                    Tắt nhắc
                </button>
                <button type="button" @click="snooze(rem, 10)" :disabled="busyId === rem.id"
                    class="rounded-md border border-amber-300 bg-amber-50 px-2.5 py-1.5 text-[11px] font-medium text-amber-800 hover:bg-amber-100 disabled:opacity-50">
                    Nhắc lại 10p
                </button>
                <a :href="rem.target_url"
                    class="inline-flex items-center gap-1 rounded-md bg-[var(--nttu-primary)] px-2.5 py-1.5 text-[11px] font-semibold text-white hover:opacity-95">
                    Kiểm tra ngay
                </a>
            </div>
        </div>
    </template>
    <div x-show="unhiddenReminders.length > 3" x-cloak class="pointer-events-auto text-right">
        <button type="button" @click="showAll = !showAll"
            class="rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-800 shadow hover:bg-amber-100"
            x-text="showAll ? 'Thu gọn' : ('Xem thêm ' + (unhiddenReminders.length - 3) + ' lớp đang chờ kiểm tra')">
        </button>
    </div>
</div>

<script>
    window.nttuScheduleReminderWidget = function () {
        const ALERT_TS_KEY = 'nttu_schedule_reminders_alert_ts';
        return {
            reminders: [],
            hiddenTokens: {},
            showAll: false,
            busyId: null,
            _timer: null,

            get unhiddenReminders() {
                return this.reminders.filter((r) => !this.hiddenTokens[`${r.id}:${r.remind_at}`]);
            },

            get visibleReminders() {
                const shown = this.unhiddenReminders;
                return this.showAll ? shown : shown.slice(0, 3);
            },

            init() {
                setTimeout(() => this.fetchDue(), 3000);
                this._timer = window.setInterval(() => this.fetchDue(), 20000);
                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible') {
                        this.fetchDue();
                    }
                });
                window.addEventListener('nttu-reminders-changed', () => this.fetchDue());
            },

            readAlertMap() {
                try {
                    const obj = JSON.parse(sessionStorage.getItem(ALERT_TS_KEY) || '{}');
                    return obj && typeof obj === 'object' ? obj : {};
                } catch (_) {
                    return {};
                }
            },

            writeAlertMap(map) {
                try {
                    const entries = Object.entries(map).slice(-100);
                    sessionStorage.setItem(ALERT_TS_KEY, JSON.stringify(Object.fromEntries(entries)));
                } catch (_) {}
            },

            hideTemporarily(rem) {
                if (!rem?.id) return;
                const token = `${rem.id}:${rem.remind_at}`;
                this.hiddenTokens = { ...this.hiddenTokens, [token]: true };
            },

            playChime() {
                try {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (!AudioCtx) return;
                    const ctx = new AudioCtx();
                    const now = ctx.currentTime;
                    [880, 1174.66].forEach((freq, i) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(freq, now + i * 0.16);
                        gain.gain.setValueAtTime(0.001, now + i * 0.16);
                        gain.gain.exponentialRampToValueAtTime(0.08, now + i * 0.16 + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.001, now + i * 0.16 + 0.28);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now + i * 0.16);
                        osc.stop(now + i * 0.16 + 0.3);
                    });
                } catch (_) {}
            },

            notifyDesktop(rem) {
                if (typeof window.Notification === 'undefined' || window.Notification.permission !== 'granted') {
                    return;
                }
                try {
                    const title = `Đến giờ kiểm tra lớp (${rem.room || rem.class_name || ''})`;
                    const body = [
                        rem.period ? `Tiết ${rem.period}` : '',
                        rem.class_name || '',
                        rem.lecturer || '',
                    ].filter(Boolean).join(' · ');
                    const n = new Notification(title, { body });
                    n.onclick = () => {
                        window.focus();
                        if (rem.target_url) {
                            window.location.href = rem.target_url;
                        }
                    };
                } catch (_) {}
            },

            async fetchDue() {
                try {
                    const res = await fetch('/schedule-reminders/due', {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    const rawList = Array.isArray(data?.reminders) ? data.reminders : [];
                    const list = rawList.filter((r) => (r.notify_type || 'both') !== 'header');
                    const alertMap = this.readAlertMap();
                    const now = Date.now();
                    let shouldRing = false;
                    const nextHidden = { ...this.hiddenTokens };

                    for (const rem of list) {
                        const token = `${rem.id}:${rem.remind_at}`;
                        const lastTs = Number(alertMap[token] || 0);
                        const repeatEnabled = rem.repeat_enabled !== false;
                        const intervalMs = Math.max(1, Number(rem.repeat_interval_minutes) || 5) * 60 * 1000;

                        if (!lastTs || (repeatEnabled && (now - lastTs) >= intervalMs)) {
                            alertMap[token] = now;
                            delete nextHidden[token];
                            shouldRing = true;
                            this.notifyDesktop(rem);
                        }
                    }

                    this.hiddenTokens = nextHidden;
                    if (shouldRing) {
                        this.writeAlertMap(alertMap);
                        this.playChime();
                    }
                    this.reminders = list;
                } catch (_) {}
            },

            async snooze(rem, minutes = 10) {
                if (!rem?.id || this.busyId) return;
                this.busyId = rem.id;
                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const res = await fetch(`/schedule-reminders/${rem.id}/snooze`, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ minutes }),
                    });
                    if (res.ok) {
                        this.reminders = this.reminders.filter((r) => r.id !== rem.id);
                        window.dispatchEvent(new CustomEvent('nttu-reminders-changed'));
                    }
                } finally {
                    this.busyId = null;
                }
            },

            async dismiss(rem) {
                if (!rem?.id || this.busyId) return;
                this.busyId = rem.id;
                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const res = await fetch(`/schedule-reminders/${rem.id}`, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    if (res.ok) {
                        this.reminders = this.reminders.filter((r) => r.id !== rem.id);
                        window.dispatchEvent(new CustomEvent('nttu-reminders-changed'));
                    }
                } finally {
                    this.busyId = null;
                }
            },
        };
    };
</script>
