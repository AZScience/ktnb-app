async function compressImageDataUrl(dataUrl, maxWidth = 1024, maxHeight = 1024, quality = 0.7) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => {
            const canvas = document.createElement('canvas');
            let width = img.width;
            let height = img.height;

            if (width > height) {
                if (width > maxWidth) {
                    height = Math.round((height * maxWidth) / width);
                    width = maxWidth;
                }
            } else if (height > maxHeight) {
                width = Math.round((width * maxHeight) / height);
                height = maxHeight;
            }

            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                reject(new Error('Không thể xử lý ảnh.'));
                return;
            }
            ctx.drawImage(img, 0, 0, width, height);
            resolve(canvas.toDataURL('image/jpeg', quality));
        };
        img.onerror = () => reject(new Error('Không thể đọc file ảnh.'));
        img.src = dataUrl;
    });
}

export function registerSystemParameters(Alpine) {
    Alpine.data('systemParametersPage', (config) => ({
        tab: 'interface',
        localParams: {},
        savedParams: {},
        saveUrl: config.saveUrl,
        verifyUrls: config.verifyUrls,
        lecturerPortalUrl: config.lecturerPortalUrl || '',
        automationCatalog: config.automationCatalog || {},
        automationStatuses: config.automationStatuses || {},
        automationCronUrl: config.automationCronUrl || '',
        automationUrls: config.automationUrls || {},
        pmtBotUrls: config.pmtBotUrls || {},
        pmtBotExeStatus: config.pmtBotExeStatus || { exists: false, size_mb: null, updated_at: null },
        pmtBotUploading: false,
        pmtBotUploadPercent: 0,
        pmtBotDownloading: false,
        runningAutomationTask: null,
        isRegeneratingToken: false,
        canEdit: config.canEdit !== false,
        aiModelOptions: [
            { value: 'gemini-3.1-flash', label: 'Gemini 3.1 Flash (Mới nhất - Nhanh & Mạnh)' },
            { value: 'gemini-3.1-pro', label: 'Gemini 3.1 Pro (Mới nhất - Tư duy sâu)' },
            { value: 'gemini-3.0-flash', label: 'Gemini 3.0 Flash' },
            { value: 'gemini-2.5-flash', label: 'Gemini 2.5 Flash' },
            { value: 'gemini-2.0-flash', label: 'Gemini 2.0 Flash' },
            { value: 'gemini-1.5-flash', label: 'Gemini 1.5 Flash' },
            { value: 'gemini-1.5-flash-8b', label: 'Gemini 1.5 Flash-8b' },
            { value: 'gemini-1.5-pro', label: 'Gemini 1.5 Pro' },
        ],
        toast: null,
        isSaving: false,
        isTestingEmail: false,
        isVerifyingAi: false,
        isVerifyingGoogle: false,
        isVerifyingSummaryGoogle: false,
        isVerifyingEvidence: false,
        isVerifyingLecturerPortal: false,
        isUploadingImage: false,
        hasChanges: false,

        init() {
            const initial = this.normalizeParams(config.params || {});
            this.localParams = Alpine.reactive(initial);
            this.savedParams = JSON.parse(JSON.stringify(initial));
            this.$watch('localParams', () => {
                this.hasChanges = JSON.stringify(this.normalizeParams(this.localParams)) !== JSON.stringify(this.savedParams);
                this.syncLiveHeader();
            }, { deep: true });

            window.addEventListener('beforeunload', (event) => {
                if (!this.hasChanges) return;
                event.preventDefault();
                event.returnValue = '';
            });

            this.$nextTick(() => {
                this.syncLiveHeader();
            });
        },

        syncLiveHeader() {
            if (typeof window !== 'undefined' && window.nttuApplyHeaderTitle) {
                window.nttuApplyHeaderTitle(this.localParams);
            }
        },

        headerTitlePreviewStyle() {
            const p = this.localParams;
            const color = p.headerTitleColor || '#111827';
            const rawSize = p.headerTitleFontSize || '20';
            const displayFontSize = String(rawSize).includes('px') ? rawSize : (rawSize + 'px');
            const weight = p.headerTitleFontWeight || '700';
            const transform = p.headerTitleTransform || 'uppercase';
            const spacing = p.headerTitleLetterSpacing || '0.05em';
            const style = p.headerTitleStyle || 'normal';
            const effect = p.headerTitleEffect || 'none';
            const gradient = p.headerTitleGradient || 'none';
            const gradientColor2 = p.headerTitleGradientColor2 || '#06b6d4';
            const animation = p.headerTitleAnimation || 'none';

            let textShadow = 'none';
            if (effect === 'shadow-soft') textShadow = '0 2px 4px rgba(0,0,0,0.18)';
            else if (effect === 'shadow-3d') textShadow = '1px 1px 0px rgba(0,0,0,0.22), 2px 2px 0px rgba(0,0,0,0.16), 3px 3px 3px rgba(0,0,0,0.15)';
            else if (effect === 'glow-neon') textShadow = '0 0 8px ' + color + ', 0 0 20px ' + color;
            else if (effect === 'shadow-strong') textShadow = '2px 3px 6px rgba(0,0,0,0.35)';
            else if (effect === 'letterpress') textShadow = '0 1px 1px rgba(255,255,255,0.8), 0 -1px 1px rgba(0,0,0,0.25)';

            let bgGradient = '';
            if (gradient === 'blue-cyan') bgGradient = 'linear-gradient(135deg, #0054a6 0%, #06b6d4 100%)';
            else if (gradient === 'purple-pink') bgGradient = 'linear-gradient(135deg, #7c3aed 0%, #ec4899 100%)';
            else if (gradient === 'sunset') bgGradient = 'linear-gradient(135deg, #dc2626 0%, #ea580c 50%, #f59e0b 100%)';
            else if (gradient === 'emerald') bgGradient = 'linear-gradient(135deg, #047857 0%, #10b981 100%)';
            else if (gradient === 'gold') bgGradient = 'linear-gradient(135deg, #b45309 0%, #f59e0b 50%, #fde047 100%)';
            else if (gradient === 'custom') bgGradient = 'linear-gradient(135deg, ' + color + ' 0%, ' + gradientColor2 + ' 100%)';

            const res = {
                fontSize: 'clamp(14px, 4vw, ' + displayFontSize + ')',
                fontWeight: weight,
                textTransform: transform,
                letterSpacing: spacing,
                fontStyle: style,
                textShadow: textShadow,
            };

            if (animation === 'shimmer') {
                if (!bgGradient) bgGradient = 'linear-gradient(90deg, ' + color + ' 0%, #ffffff 50%, ' + color + ' 100%)';
                res.backgroundImage = bgGradient;
                res.webkitBackgroundClip = 'text';
                res.webkitTextFillColor = 'transparent';
                res.backgroundClip = 'text';
                res.backgroundSize = '200% auto';
                res.animation = 'nttu-header-shimmer 3s linear infinite';
            } else if (bgGradient) {
                res.backgroundImage = bgGradient;
                res.webkitBackgroundClip = 'text';
                res.webkitTextFillColor = 'transparent';
                res.backgroundClip = 'text';
                res.backgroundSize = '100% auto';
            } else {
                res.color = color;
            }

            if (animation === 'pulse') res.animation = 'nttu-header-pulse 2.5s ease-in-out infinite';
            else if (animation === 'glow-pulse') res.animation = 'nttu-header-glow 2s ease-in-out infinite';
            else if (animation === 'float') res.animation = 'nttu-header-float 3s ease-in-out infinite';

            return res;
        },

        headerTitleBadgeClass() {
            const badge = this.localParams.headerTitleBadge || 'none';
            if (badge === 'pill-subtle') return 'inline-flex items-center justify-center px-4 py-1 rounded-full bg-slate-100/80 border border-slate-200/90 shadow-xs max-w-full';
            if (badge === 'pill-glass') return 'inline-flex items-center justify-center px-4 py-1.5 rounded-full bg-white/70 backdrop-blur-md border border-white/90 shadow-sm max-w-full';
            if (badge === 'underline-gradient') return 'inline-flex items-center justify-center border-b-2 border-indigo-500/80 pb-0.5 max-w-full';
            return 'inline-flex items-center justify-center max-w-full';
        },

        normalizeParams(params) {
            const normalized = {};
            Object.entries(params || {}).forEach(([key, value]) => {
                if (value === null || value === undefined || String(value).toLowerCase() === 'null') {
                    normalized[key] = '';
                } else {
                    normalized[key] = String(value);
                }
            });
            return normalized;
        },

        get isChanged() {
            return this.hasChanges;
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        showToast(message, type = 'success') {
            this.toast = { message, type };
            setTimeout(() => { this.toast = null; }, 30000);
        },

        patchParam(key, value) {
            this.localParams[key] = value;
        },

        undo() {
            const restored = JSON.parse(JSON.stringify(this.savedParams));
            Object.keys(this.localParams).forEach((key) => delete this.localParams[key]);
            Object.assign(this.localParams, restored);
            this.syncLiveHeader();
            this.showToast('Đã hoàn tác thay đổi');
        },

        async parseJsonResponse(response) {
            const text = await response.text();
            try {
                return JSON.parse(text);
            } catch {
                if (response.status === 419) {
                    throw new Error('Phiên làm việc hết hạn. Vui lòng tải lại trang và thử lại.');
                }
                if (response.status === 413) {
                    throw new Error('Dữ liệu quá lớn. Hãy dùng ảnh nhỏ hơn hoặc dán URL thay vì base64.');
                }
                throw new Error(text?.slice(0, 200) || `Lỗi máy chủ (HTTP ${response.status}).`);
            }
        },

        async save() {
            if (!this.canEdit) return;
            if (!this.isChanged || this.isSaving) return;
            this.isSaving = true;
            try {
                const response = await fetch(this.saveUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ params: this.normalizeParams(this.localParams) }),
                });
                const result = await this.parseJsonResponse(response);
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Không thể lưu tham số.');
                }
                const next = this.normalizeParams(result.params);
                Object.keys(this.localParams).forEach((key) => delete this.localParams[key]);
                Object.assign(this.localParams, next);
                this.savedParams = JSON.parse(JSON.stringify(next));
                this.hasChanges = false;
                this.syncLiveHeader();
                if (typeof window !== 'undefined') {
                    window.dispatchEvent(new CustomEvent('nttu-header-title-updated', { detail: next }));
                }
                this.showToast('Đã lưu tất cả thay đổi tham số hệ thống!');
            } catch (error) {
                this.showToast(error.message || 'Lỗi lưu trữ.', 'error');
            } finally {
                this.isSaving = false;
            }
        },

        async postVerify(url, payload) {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });
            return this.parseJsonResponse(response);
        },

        async verifyGoogle() {
            if (this.isVerifyingGoogle) return;
            this.isVerifyingGoogle = true;
            try {
                const result = await this.postVerify(this.verifyUrls.googleSheet, {
                    googleSheetId: this.localParams.googleSheetId,
                    googleServiceAccountEmail: this.localParams.googleServiceAccountEmail,
                    googlePrivateKey: this.localParams.googlePrivateKey,
                    faqSheetTabName: this.localParams.faqSheetTabName,
                });
                this.showToast(result.message || 'Hoàn tất.', result.success ? 'success' : 'error');
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isVerifyingGoogle = false;
            }
        },

        async verifySummaryGoogle() {
            if (this.isVerifyingSummaryGoogle) return;
            this.isVerifyingSummaryGoogle = true;
            try {
                const result = await this.postVerify(this.verifyUrls.summaryGoogleSheet, {
                    summaryReportGoogleSheetId: this.localParams.summaryReportGoogleSheetId,
                    googleServiceAccountEmail: this.localParams.googleServiceAccountEmail,
                    googlePrivateKey: this.localParams.googlePrivateKey,
                });
                this.showToast(result.message || 'Hoàn tất.', result.success ? 'success' : 'error');
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isVerifyingSummaryGoogle = false;
            }
        },

        async verifyEvidence() {
            if (this.isVerifyingEvidence) return;
            this.isVerifyingEvidence = true;
            try {
                const result = await this.postVerify(this.verifyUrls.evidence, {
                    feedbackSheetId: this.localParams.feedbackSheetId,
                    googleSheetId: this.localParams.googleSheetId,
                    feedbackTabName: this.localParams.feedbackTabName,
                    googleDriveFolderId: this.localParams.googleDriveFolderId,
                    evidenceServiceAccountEmail: this.localParams.evidenceServiceAccountEmail,
                    googleServiceAccountEmail: this.localParams.googleServiceAccountEmail,
                    evidencePrivateKey: this.localParams.evidencePrivateKey,
                    googlePrivateKey: this.localParams.googlePrivateKey,
                });
                const type = result.success ? 'success' : 'error';
                const message = result.success
                    ? (result.message || 'Tất cả kết nối tốt!')
                    : (result.message || 'Kiểm tra thất bại.');
                this.showToast(message, type);
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isVerifyingEvidence = false;
            }
        },

        async verifyAi() {
            if (this.isVerifyingAi) return;
            if (!this.localParams.aiApiKey) {
                this.showToast('Vui lòng nhập API Key trước khi kiểm tra.', 'error');
                return;
            }
            this.isVerifyingAi = true;
            try {
                const result = await this.postVerify(this.verifyUrls.ai, {
                    aiApiKey: this.localParams.aiApiKey,
                    aiModel: this.localParams.aiModel,
                });
                this.showToast(result.message || 'Hoàn tất.', result.success ? 'success' : 'error');
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isVerifyingAi = false;
            }
        },

        async testEmail() {
            if (this.isTestingEmail) return;
            if (!this.localParams.smtpHost || !this.localParams.smtpUser || !this.localParams.smtpPass) {
                this.showToast('Vui lòng nhập đầy đủ Host, User và Pass.', 'error');
                return;
            }
            this.isTestingEmail = true;
            try {
                const result = await this.postVerify(this.verifyUrls.email, {
                    smtpHost: this.localParams.smtpHost,
                    smtpPort: this.localParams.smtpPort,
                    smtpUser: this.localParams.smtpUser,
                    smtpPass: this.localParams.smtpPass,
                    smtpFromName: this.localParams.smtpFromName,
                });
                this.showToast(result.message || 'Hoàn tất.', result.success ? 'success' : 'error');
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isTestingEmail = false;
            }
        },

        async handleImageUpload(event, key, maxWidth, maxHeight, quality) {
            const file = event.target.files?.[0];
            if (!file || this.isUploadingImage) return;
            this.isUploadingImage = true;
            const reader = new FileReader();
            reader.onload = async (loadEvent) => {
                try {
                    const compressed = await compressImageDataUrl(loadEvent.target?.result, maxWidth, maxHeight, quality);
                    this.patchParam(key, compressed);
                    const label = key === 'loginImageUrl' ? 'Ảnh nền mới' : 'Ảnh logo';
                    this.showToast(`Đã tải ${label}. Nhấn "Lưu tất cả thay đổi" để áp dụng.`);
                } catch (error) {
                    this.showToast(error.message || 'Không thể tối ưu hóa ảnh này.', 'error');
                } finally {
                    this.isUploadingImage = false;
                    event.target.value = '';
                }
            };
            reader.onerror = () => {
                this.showToast('Không thể đọc file ảnh.', 'error');
                this.isUploadingImage = false;
                event.target.value = '';
            };
            reader.readAsDataURL(file);
        },

        bannerPreviewHeight() {
            const height = parseInt(this.localParams.bannerHeight, 10);
            return Number.isFinite(height) && height > 0 ? height : 40;
        },

        hasBanner() {
            return !!(this.localParams.bannerUrl && String(this.localParams.bannerUrl).trim());
        },

        hasLoginImage() {
            return !!(this.localParams.loginImageUrl && String(this.localParams.loginImageUrl).trim());
        },

        hasGoogleClientId() {
            return !!(this.localParams.googleClientId && String(this.localParams.googleClientId).trim());
        },

        async verifyLecturerPortal() {
            if (this.isVerifyingLecturerPortal) return;
            this.isVerifyingLecturerPortal = true;
            try {
                const result = await this.postVerify(this.verifyUrls.lecturerPortal, {
                    googleClientId: this.localParams.googleClientId,
                    lecturerPortalEmailDomains: this.localParams.lecturerPortalEmailDomains,
                });
                this.showToast(result.message || 'Hoàn tất.', result.success ? 'success' : 'error');
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isVerifyingLecturerPortal = false;
            }
        },

        toggleAutoParam(key) {
            const current = String(this.localParams[key] ?? '0') === '1';
            this.patchParam(key, current ? '0' : '1');
        },

        isAutoEnabled(key) {
            return String(this.localParams[key] ?? '0') === '1';
        },

        async runAutomationTask(taskKey) {
            if (this.runningAutomationTask) return;
            if (this.hasChanges && this.canEdit) {
                await this.save();
            }
            this.runningAutomationTask = taskKey;
            try {
                const response = await fetch(`${this.automationUrls.runBase}/${encodeURIComponent(taskKey)}`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({}),
                });
                const payload = await this.parseJsonResponse(response);
                if (payload.statuses) {
                    this.automationStatuses = payload.statuses;
                }
                const summary = payload.result?.summary || payload.message || 'Đã chạy tác vụ.';
                this.showToast(summary, payload.ok ? 'success' : 'error');
            } catch (error) {
                this.showToast(error.message || 'Lỗi khi chạy tác vụ tự động.', 'error');
            } finally {
                this.runningAutomationTask = null;
            }
        },

        async regenerateAutomationToken() {
            if (this.isRegeneratingToken || !this.automationUrls.regenerateToken) return;
            if (!window.confirm('Tạo mã Cron mới sẽ làm URL Cron cũ ngừng hoạt động. Bạn có chắc muốn tiếp tục?')) return;
            this.isRegeneratingToken = true;
            try {
                const response = await fetch(this.automationUrls.regenerateToken, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const payload = await this.parseJsonResponse(response);
                if (payload.ok && payload.cron_url) {
                    this.automationCronUrl = payload.cron_url;
                    this.patchParam('autoCronToken', payload.cron_token || '');
                    this.savedParams.autoCronToken = payload.cron_token || '';
                    this.hasChanges = JSON.stringify(this.normalizeParams(this.localParams)) !== JSON.stringify(this.savedParams);
                    this.showToast(payload.message || 'Đã tạo mã Cron mới.', 'success');
                } else {
                    this.showToast(payload.message || 'Không thể tạo mã mới.', 'error');
                }
            } catch (error) {
                this.showToast(error.message || 'Lỗi kết nối.', 'error');
            } finally {
                this.isRegeneratingToken = false;
            }
        },

        resetAutomationDefaults() {
            const defaults = {
                autoNotifyChannel: 'both',
                autoBatchLimit: '25',
                autoMeetTime: '06:30',
                autoSvtxTimes: '11:30,17:15,21:30',
                autoSvtxOverwrite: '0',
                autoCheckinDelayMinutes: '15',
                autoDailyReportTime: '17:30',
                autoSheetSyncTime: '21:45',
                autoSheetSyncTabs: 'online,in-person,exam,external-practice',
                autoShiftRemindTimes: '11:00,16:45,20:45',
                autoOverdueAlertTime: '08:30',
                autoOverdueDays: '3',
                autoRepeatAlertTime: '08:00',
                autoRepeatThreshold: '3',
                autoBackupTime: '02:00',
                autoBackupRetentionDays: '14',
                autoHealthCheckTime: '07:00',
                autoCleanupTime: '03:00',
                autoLogRetentionDays: '180',
            };
            Object.entries(defaults).forEach(([k, v]) => this.patchParam(k, v));
            this.showToast('Đã khôi phục các tham số mặc định. Nhấn "Lưu tất cả thay đổi" để áp dụng.');
        },

        async copyAutomationText(text, label = 'Nội dung') {
            if (!text) return;
            try {
                await navigator.clipboard.writeText(text);
                this.showToast(`Đã sao chép ${label}.`, 'success');
            } catch {
                this.showToast('Không thể sao chép tự động, vui lòng bôi đen và copy thủ công.', 'error');
            }
        },

        defaultPeriodTimeTable() {
            return {
                '1': { start: '07:00', end: '07:50' },
                '2': { start: '07:50', end: '08:40' },
                '3': { start: '08:40', end: '09:25' },
                '4': { start: '09:35', end: '10:25' },
                '5': { start: '10:25', end: '11:15' },
                '6': { start: '11:15', end: '12:05' },
                '7': { start: '13:00', end: '13:50' },
                '8': { start: '13:50', end: '14:40' },
                '9': { start: '14:40', end: '15:25' },
                '10': { start: '15:35', end: '16:25' },
                '11': { start: '16:25', end: '17:15' },
                '12': { start: '17:15', end: '18:05' },
                '13': { start: '18:15', end: '19:05' },
                '14': { start: '19:05', end: '19:55' },
                '15': { start: '20:05', end: '21:00' },
                '16': { start: '21:00', end: '21:50' },
                '17': { start: '21:50', end: '22:40' },
            };
        },

        parsedPeriodTimeTable() {
            const defaults = this.defaultPeriodTimeTable();
            try {
                const raw = this.localParams.periodTimeTable;
                const parsed = typeof raw === 'string' && raw.trim() ? JSON.parse(raw) : (raw && typeof raw === 'object' ? raw : {});
                Object.keys(defaults).forEach((k) => {
                    if (parsed[k] && typeof parsed[k] === 'object') {
                        if (parsed[k].start) defaults[k].start = parsed[k].start;
                        if (parsed[k].end) defaults[k].end = parsed[k].end;
                    }
                });
            } catch (_) {}
            return defaults;
        },

        getPeriodTime(periodNum, edge) {
            const table = this.parsedPeriodTimeTable();
            return table[String(periodNum)]?.[edge] || '';
        },

        setPeriodTime(periodNum, edge, value) {
            const table = this.parsedPeriodTimeTable();
            const key = String(periodNum);
            if (!table[key]) table[key] = { start: '', end: '' };
            table[key][edge] = value || '';
            this.patchParam('periodTimeTable', JSON.stringify(table));
        },

        resetPeriodTimeDefaults() {
            this.patchParam('periodTimeTable', JSON.stringify(this.defaultPeriodTimeTable()));
            this.showToast('Đã khôi phục khung giờ tiết học chuẩn NTTU. Nhấn "Lưu tất cả thay đổi" để áp dụng.', 'success');
        },

        async downloadPmtBotConfig() {
            if (!this.pmtBotUrls?.downloadConfig) return;
            this.pmtBotDownloading = true;
            try {
                if (this.isChanged && this.canEdit) {
                    await this.save();
                }
                window.location.href = `${this.pmtBotUrls.downloadConfig}?t=${Date.now()}`;
            } finally {
                setTimeout(() => { this.pmtBotDownloading = false; }, 800);
            }
        },

        async downloadPmtBotPackage() {
            if (!this.pmtBotUrls?.downloadPackage) return;
            if (!this.pmtBotExeStatus?.exists) {
                this.showToast('Vui lòng tải lên file pmt_ems_bot.exe mẫu trước.', 'error');
                return;
            }
            this.pmtBotDownloading = true;
            try {
                if (this.isChanged && this.canEdit) {
                    await this.save();
                }
                window.location.href = `${this.pmtBotUrls.downloadPackage}?t=${Date.now()}`;
            } finally {
                setTimeout(() => { this.pmtBotDownloading = false; }, 1200);
            }
        },

        async uploadPmtBotExe(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file || this.pmtBotUploading || !this.pmtBotUrls?.uploadExe) return;
            if (!file.name.toLowerCase().endsWith('.exe')) {
                this.showToast('Vui lòng chọn đúng tệp pmt_ems_bot.exe.', 'error');
                return;
            }

            const CHUNK_SIZE = 4 * 1024 * 1024; // 4MB mỗi mảnh (an toàn dưới mức post_max_size=8M)
            const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
            const uploadId = `exe_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`;

            this.pmtBotUploading = true;
            this.pmtBotUploadPercent = 0;

            try {
                let lastPayload = null;
                for (let idx = 0; idx < totalChunks; idx++) {
                    const start = idx * CHUNK_SIZE;
                    const end = Math.min(file.size, start + CHUNK_SIZE);
                    const blob = file.slice(start, end);

                    const fd = new FormData();
                    fd.append('chunk', blob, `chunk_${idx}.part`);
                    fd.append('chunk_index', String(idx));
                    fd.append('total_chunks', String(totalChunks));
                    fd.append('upload_id', uploadId);
                    fd.append('filename', file.name);

                    const res = await fetch(this.pmtBotUrls.uploadExe, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken(),
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: fd,
                    });
                    const payload = await this.parseJsonResponse(res);
                    if (!res.ok || !payload.success) {
                        throw new Error(payload.message || `Lỗi tải lên ở mảnh ${idx + 1}/${totalChunks}.`);
                    }
                    lastPayload = payload;
                    this.pmtBotUploadPercent = Math.round(((idx + 1) / totalChunks) * 100);
                }

                if (lastPayload?.status) {
                    this.pmtBotExeStatus = lastPayload.status;
                }
                this.showToast(lastPayload?.message || 'Đã tải lên file pmt_ems_bot.exe mẫu thành công.', 'success');
            } catch (error) {
                this.showToast(error.message || 'Lỗi khi tải lên file pmt_ems_bot.exe.', 'error');
            } finally {
                this.pmtBotUploading = false;
            }
        },
    }));
}
