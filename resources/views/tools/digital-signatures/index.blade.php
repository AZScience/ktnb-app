@extends('layouts.nttu')
@section('title', 'Chữ ký số')
@section('page-section', 'Công cụ nội bộ')
@section('page-title', 'Chữ ký số & Xác thực chứng từ')
@section('page-description', 'Khởi tạo chữ ký số cá nhân (RSA-2048 + SHA-256 + Mã PIN), ký chứng từ mới hoặc chứng từ đã làm trước đó, ký duyệt nhiều cấp và xuất bản in kèm mã QR xác thực.')

@section('content')
<div
    x-data="{
        tab: '{{ $userSignature ? (request('prefill_type') ? 'sign' : 'registry') : 'profile' }}',
        docType: @js($prefill['type']),
        docDate: @js($prefill['date']),
        scheduleModule: @js($prefill['module']),
        sourceKind: @js($prefill['source_kind']),
        sourceId: @js($prefill['source_id']),
        sourceSearch: '',
        sourceItems: [],
        loadingSources: false,
        coSignDoc: null,
        coSignRole: 'Lãnh đạo phê duyệt',
        coSignPin: '',
        revokeDoc: null,
        revokeReason: '',
        sigImage: @js($userSignature?->signature_image ?? ''),
        drawing: false,
        ctx: null,
        init() {
            if (['incident_record', 'student_violation', 'confirmation'].includes(this.docType)) {
                this.loadSources();
            }
            this.$nextTick(() => this.initCanvas());
        },
        async loadSources() {
            if (!['incident_record', 'student_violation', 'confirmation'].includes(this.docType)) return;
            this.loadingSources = true;
            try {
                const params = new URLSearchParams({ type: this.docType, kind: this.sourceKind, q: this.sourceSearch });
                const res = await fetch(`{{ route('digital-signatures.sources') }}?${params.toString()}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.sourceItems = Array.isArray(data.items) ? data.items : [];
                if (!this.sourceId && this.sourceItems.length > 0) {
                    this.sourceId = this.sourceItems[0].id;
                }
            } catch (e) {
                this.sourceItems = [];
            } finally {
                this.loadingSources = false;
            }
        },
        initCanvas() {
            const canvas = this.$refs.sigCanvas;
            if (!canvas) return;
            this.ctx = canvas.getContext('2d');
            this.ctx.lineWidth = 2.2;
            this.ctx.lineCap = 'round';
            this.ctx.strokeStyle = '#0f2d6b';
        },
        canvasPos(e) {
            const rect = this.$refs.sigCanvas.getBoundingClientRect();
            const touch = e.touches ? e.touches[0] : e;
            return {
                x: (touch.clientX - rect.left) * (this.$refs.sigCanvas.width / rect.width),
                y: (touch.clientY - rect.top) * (this.$refs.sigCanvas.height / rect.height),
            };
        },
        startDraw(e) {
            if (!this.ctx) this.initCanvas();
            this.drawing = true;
            const p = this.canvasPos(e);
            this.ctx.beginPath();
            this.ctx.moveTo(p.x, p.y);
        },
        draw(e) {
            if (!this.drawing || !this.ctx) return;
            const p = this.canvasPos(e);
            this.ctx.lineTo(p.x, p.y);
            this.ctx.stroke();
        },
        endDraw() {
            if (!this.drawing) return;
            this.drawing = false;
            this.sigImage = this.$refs.sigCanvas.toDataURL('image/png');
        },
        clearCanvas() {
            if (this.$refs.sigCanvas && this.ctx) {
                this.ctx.clearRect(0, 0, this.$refs.sigCanvas.width, this.$refs.sigCanvas.height);
            }
            this.sigImage = '';
        },
        handleUploadSignature(e) {
            const file = e.target.files?.[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (ev) => {
                this.sigImage = String(ev.target?.result || '');
            };
            reader.readAsDataURL(file);
        },
    }"
    class="space-y-4"
>
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 flex flex-wrap items-center justify-between gap-2">
            <span>{{ session('success') }}</span>
            @if (session('last_signed_print_url'))
                <a href="{{ session('last_signed_print_url') }}" target="_blank"
                    class="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                    Mở bản in có chữ ký số & QR
                </a>
            @endif
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <div class="nttu-card overflow-hidden shadow-sm">
        <div class="flex flex-col gap-3 border-b px-5 py-4 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-2.5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-600/10 text-blue-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </div>
                <div>
                    <h2 class="text-lg font-bold text-gray-900">Hệ thống Chữ ký số nội bộ (RSA-2048 & QR)</h2>
                    <p class="text-xs text-gray-500">
                        @if ($userSignature)
                            Chứng thư cá nhân: <strong class="text-emerald-700">{{ $userSignature->signer_name }}</strong>
                            ({{ $userSignature->signer_title ?: 'Cán bộ' }}) — Mã khóa: <code class="text-[11px]">{{ substr($userSignature->key_fingerprint, 0, 14) }}...</code>
                        @else
                            <span class="text-amber-700 font-medium">Bạn chưa khởi tạo chữ ký số cá nhân. Hãy tạo ở tab "Hồ sơ chữ ký số" trước khi ký.</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap gap-1 rounded-lg bg-slate-200/70 p-1">
                <button type="button" @click="tab = 'sign'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition"
                    :class="tab === 'sign' ? 'bg-white text-blue-700 shadow-sm' : 'text-gray-600 hover:bg-white/70'">
                    Ký chứng từ
                </button>
                <button type="button" @click="tab = 'registry'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition"
                    :class="tab === 'registry' ? 'bg-white text-blue-700 shadow-sm' : 'text-gray-600 hover:bg-white/70'">
                    Sổ chứng từ đã ký ({{ $documents->count() }})
                </button>
                <button type="button" @click="tab = 'profile'; $nextTick(() => initCanvas())"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition"
                    :class="tab === 'profile' ? 'bg-white text-blue-700 shadow-sm' : 'text-gray-600 hover:bg-white/70'">
                    Hồ sơ chữ ký số
                </button>
            </div>
        </div>

        {{-- TAB 1: KÝ CHỨNG TỪ --}}
        <div x-show="tab === 'sign'" x-cloak class="p-6">
            @if (! $userSignature)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                    Bạn cần khởi tạo <strong>Chữ ký số cá nhân & mã PIN</strong> trước khi ký chứng từ.
                    <button type="button" @click="tab = 'profile'" class="ml-2 underline font-bold text-amber-900">Thiết lập ngay →</button>
                </div>
            @else
                <form method="POST" action="{{ route('digital-signatures.sign') }}" enctype="multipart/form-data" class="max-w-3xl space-y-5">
                    @csrf
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wide text-gray-600 mb-1.5">Loại chứng từ cần ký</label>
                            <select name="document_type" x-model="docType" @change="sourceId = ''; loadSources()" class="nttu-form-control w-full">
                                @foreach ($documentTypes as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wide text-gray-600 mb-1.5">Vai trò người ký</label>
                            <input type="text" name="role_label" value="Người lập / Ký xác nhận" class="nttu-form-control w-full" placeholder="VD: Người lập, Cán bộ kiểm tra, Trưởng phòng">
                        </div>
                    </div>

                    {{-- Tùy chọn theo Lịch học --}}
                    <div x-show="docType === 'schedule'" class="grid gap-4 rounded-xl border border-blue-100 bg-blue-50/50 p-4 md:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Ngày lịch học (dd/mm/yyyy)</label>
                            <input type="text" name="document_date" x-model="docDate" class="nttu-form-control w-full" placeholder="14/12/2026">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Loại lịch học</label>
                            <select name="schedule_module" x-model="scheduleModule" class="nttu-form-control w-full">
                                @foreach ($scheduleModules as $mKey => $mLabel)
                                    <option value="{{ $mKey }}">{{ $mLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Tùy chọn theo Báo cáo ngày --}}
                    <div x-show="docType === 'daily_report'" class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-4">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Ngày báo cáo (dd/mm/yyyy)</label>
                        <input type="text" name="document_date" x-model="docDate" :disabled="docType !== 'daily_report'" class="nttu-form-control max-w-xs" placeholder="14/12/2026">
                    </div>

                    {{-- Tùy chọn theo Biên bản / Vi phạm / Xác nhận (hỗ trợ cả chứng từ cũ) --}}
                    <div x-show="['incident_record', 'student_violation', 'confirmation'].includes(docType)" class="space-y-3 rounded-xl border border-indigo-100 bg-indigo-50/40 p-4">
                        <template x-if="docType === 'confirmation'">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Nguồn giấy xác nhận</label>
                                <select name="source_kind" x-model="sourceKind" @change="sourceId = ''; loadSources()" class="nttu-form-control max-w-sm">
                                    <option value="service_request">Yêu cầu dịch vụ</option>
                                    <option value="petition">Đơn kiến nghị</option>
                                    <option value="asset_reception">Tiếp nhận tài sản / Gương người tốt</option>
                                </select>
                            </div>
                        </template>
                        <div class="flex flex-wrap gap-2">
                            <input type="text" x-model="sourceSearch" @keydown.enter.prevent="loadSources()" class="nttu-form-control flex-1 min-w-[200px]" placeholder="Tìm theo tên, MSSV, số biên bản...">
                            <button type="button" @click="loadSources()" class="rounded-md border border-indigo-200 bg-white px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">
                                <span x-text="loadingSources ? 'Đang tải...' : 'Tìm hồ sơ'"></span>
                            </button>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Chọn chứng từ / biên bản (bao gồm cả chứng từ đã tạo trước đó)</label>
                            <select name="source_id" x-model="sourceId" class="nttu-form-control w-full">
                                <template x-if="sourceItems.length === 0">
                                    <option value="">-- Không có hồ sơ phù hợp --</option>
                                </template>
                                <template x-for="item in sourceItems" :key="item.id">
                                    <option :value="item.id" x-text="item.label"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    {{-- Tùy chọn tải lên file chứng từ cũ (.pdf, .docx, .xlsx) --}}
                    <div x-show="docType === 'other'" class="space-y-3 rounded-xl border border-amber-100 bg-amber-50/50 p-4">
                        <p class="text-xs text-amber-900">Tải lên bất kỳ file chứng từ đã làm trước đó (PDF, Word, Excel...) — hệ thống tính mã băm <strong>SHA-256</strong> của file gốc, ký số mật mã RSA và cấp phiếu chứng thực + mã QR.</p>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Chọn tệp chứng từ (tối đa 20MB)</label>
                            <input type="file" name="document_file" class="block w-full text-xs text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-amber-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-amber-700">
                        </div>
                        <div class="grid gap-3 md:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Tiêu đề chứng từ</label>
                                <input type="text" name="document_title" class="nttu-form-control w-full" placeholder="VD: Biên bản kiểm tra ngày 10/12/2026">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Ngày chứng từ (dd/mm/yyyy)</label>
                                <input type="text" name="document_date" :disabled="docType !== 'other'" x-model="docDate" class="nttu-form-control w-full">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Tóm tắt nội dung (tùy chọn)</label>
                            <textarea name="content_summary" rows="2" class="nttu-form-control w-full" placeholder="Mô tả ngắn gọn nội dung chứng từ..."></textarea>
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wide text-gray-600 mb-1.5">Tiêu đề tùy chỉnh (bỏ trống để tự tạo)</label>
                            <input type="text" name="custom_title" class="nttu-form-control w-full" placeholder="Tùy chọn...">
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wide text-red-700 mb-1.5">Mã PIN ký số *</label>
                            <input type="password" name="pin" required autocomplete="off" class="nttu-form-control w-full border-red-200 focus:border-red-500" placeholder="Nhập mã PIN ký số của bạn">
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-[var(--nttu-table-head)] px-6 py-2.5 text-sm font-semibold text-white shadow hover:opacity-90">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            Ký số chứng từ
                        </button>
                    </div>
                </form>
            @endif
        </div>

        {{-- TAB 2: SỔ CHỨNG TỪ ĐÃ KÝ --}}
        <div x-show="tab === 'registry'" x-cloak class="p-6 space-y-4">
            <form method="GET" action="{{ route('digital-signatures.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="q" value="{{ $filters['search'] }}" class="nttu-form-control w-60 text-sm" placeholder="Tìm mã xác thực, tiêu đề, ngày...">
                <select name="type" class="nttu-form-control text-sm">
                    <option value="">Tất cả loại chứng từ</option>
                    @foreach ($documentTypes as $key => $label)
                        <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="status" class="nttu-form-control text-sm">
                    <option value="">Tất cả trạng thái</option>
                    <option value="valid" @selected($filters['status'] === 'valid')>Hợp lệ</option>
                    <option value="revoked" @selected($filters['status'] === 'revoked')>Đã thu hồi</option>
                </select>
                <button type="submit" class="rounded-md bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700">Lọc</button>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-[var(--nttu-table-head)] text-white">
                        <tr>
                            <th class="px-3 py-2.5 text-left font-semibold">Mã xác thực</th>
                            <th class="px-3 py-2.5 text-left font-semibold">Chứng từ</th>
                            <th class="px-3 py-2.5 text-left font-semibold">Ngày</th>
                            <th class="px-3 py-2.5 text-left font-semibold">Người ký (nhiều cấp)</th>
                            <th class="px-3 py-2.5 text-center font-semibold">Trạng thái</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($documents as $doc)
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2.5 font-mono font-bold text-blue-700 whitespace-nowrap">{{ $doc->verification_code }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold text-gray-900">{{ $doc->document_title }}</div>
                                    <div class="text-[11px] text-gray-500">{{ $documentTypes[$doc->document_type] ?? $doc->document_type }} @if($doc->content_summary) — {{ \Illuminate\Support\Str::limit($doc->content_summary, 90) }} @endif</div>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-700">{{ $doc->document_date }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="space-y-1">
                                        @foreach (($doc->signatures ?? []) as $idx => $entry)
                                            <div class="text-[11px]">
                                                <span class="font-semibold text-gray-900">{{ $idx + 1 }}. {{ $entry['signer_name'] ?? '' }}</span>
                                                <span class="text-gray-500">({{ $entry['role_label'] ?? '' }} · {{ $entry['signed_at_label'] ?? '' }})</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                    @if ($doc->status === 'valid')
                                        <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">Hợp lệ</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-red-100 px-2.5 py-0.5 text-[11px] font-bold text-red-700" title="{{ $doc->revoke_reason }}">Đã thu hồi</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap space-x-1">
                                    <a href="{{ route('digital-signatures.print', $doc) }}" target="_blank"
                                        class="inline-flex rounded border border-blue-200 bg-blue-50 px-2 py-1 text-[11px] font-semibold text-blue-700 hover:bg-blue-100">
                                        In / PDF
                                    </a>
                                    <a href="{{ route('digital-signatures.verify', $doc->verification_code) }}" target="_blank"
                                        class="inline-flex rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100">
                                        Xác thực QR
                                    </a>
                                    @if ($doc->status === 'valid' && $userSignature)
                                        <button type="button" @click="coSignDoc = { id: '{{ $doc->id }}', code: '{{ $doc->verification_code }}', title: @js($doc->document_title), url: '{{ route('digital-signatures.co-sign', $doc) }}' }; coSignPin = ''"
                                            class="inline-flex rounded border border-indigo-200 bg-indigo-50 px-2 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100">
                                            Ký duyệt thêm
                                        </button>
                                        <button type="button" @click="revokeDoc = { id: '{{ $doc->id }}', code: '{{ $doc->verification_code }}', url: '{{ route('digital-signatures.revoke', $doc) }}' }; revokeReason = ''"
                                            class="inline-flex rounded border border-red-200 bg-red-50 px-2 py-1 text-[11px] font-semibold text-red-700 hover:bg-red-100">
                                            Thu hồi
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-gray-500">Chưa có chứng từ nào được ký số.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- TAB 3: HỒ SƠ CHỮ KÝ SỐ CÁ NHÂN --}}
        <div x-show="tab === 'profile'" x-cloak class="p-6">
            <form method="POST" action="{{ route('digital-signatures.profile') }}" class="grid gap-6 lg:grid-cols-5">
                @csrf
                <input type="hidden" name="signature_image" :value="sigImage">
                <div class="space-y-4 lg:col-span-3">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Họ tên hiển thị trên chữ ký *</label>
                            <input type="text" name="signer_name" required value="{{ old('signer_name', $userSignature->signer_name ?? auth()->user()->name) }}" class="nttu-form-control w-full">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Chức vụ / Chức danh</label>
                            <input type="text" name="signer_title" value="{{ old('signer_title', $userSignature->signer_title ?? '') }}" class="nttu-form-control w-full" placeholder="VD: Chuyên viên, Trưởng phòng...">
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Đơn vị công tác</label>
                            <input type="text" name="signer_department" value="{{ old('signer_department', $userSignature->signer_department ?? 'Phòng Kiểm tra nội bộ') }}" class="nttu-form-control w-full">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-red-700 mb-1">
                                Mã PIN ký số {{ $userSignature ? '(để trống nếu giữ nguyên PIN cũ)' : '* (4–16 ký tự)' }}
                            </label>
                            <input type="password" name="pin" {{ $userSignature ? '' : 'required' }} minlength="4" maxlength="16" autocomplete="new-password" class="nttu-form-control w-full" placeholder="Nhập mã PIN ký số">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-gray-700">Mẫu chữ ký tay (vẽ trực tiếp hoặc tải ảnh PNG/JPG)</label>
                            <div class="flex items-center gap-2">
                                <label class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-slate-50">
                                    Tải ảnh chữ ký
                                    <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="handleUploadSignature($event)">
                                </label>
                                <button type="button" @click="clearCanvas()" class="rounded border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-100">Xóa nét</button>
                            </div>
                        </div>
                        <canvas x-ref="sigCanvas" width="520" height="160"
                            @mousedown="startDraw($event)" @mousemove="draw($event)" @mouseup="endDraw()" @mouseleave="endDraw()"
                            @touchstart.prevent="startDraw($event)" @touchmove.prevent="draw($event)" @touchend.prevent="endDraw()"
                            class="w-full rounded-xl border-2 border-dashed border-slate-300 bg-white cursor-crosshair touch-none"></canvas>
                    </div>

                    @if ($userSignature)
                        <label class="inline-flex items-center gap-2 text-xs text-gray-600 cursor-pointer">
                            <input type="checkbox" name="rotate_key" value="1" class="rounded border-gray-300 text-blue-600">
                            <span>Tạo lại cặp khóa RSA-2048 mới (không ảnh hưởng các chứng từ đã ký trước đây)</span>
                        </label>
                    @endif

                    <div>
                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-[var(--nttu-table-head)] px-5 py-2.5 text-sm font-semibold text-white hover:opacity-90">
                            Lưu hồ sơ chữ ký số
                        </button>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="rounded-xl border-2 border-emerald-500/70 bg-emerald-50/40 p-4 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Xem trước khung chữ ký số</p>
                        <div class="rounded-lg border border-emerald-300 bg-white p-3.5 text-xs space-y-1.5 shadow-sm">
                            <div class="flex items-center gap-1.5 text-emerald-700 font-bold">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                <span>ĐÃ KÝ SỐ ĐIỆN TỬ</span>
                            </div>
                            <template x-if="sigImage">
                                <img :src="sigImage" alt="Chữ ký" class="max-h-20 object-contain my-1">
                            </template>
                            <div class="font-bold text-gray-900">{{ $userSignature->signer_name ?? auth()->user()->name }}</div>
                            <div class="text-[11px] text-gray-600">{{ $userSignature->signer_title ?? 'Cán bộ' }} — {{ $userSignature->signer_department ?? 'Phòng Kiểm tra nội bộ' }}</div>
                            <div class="text-[10px] text-gray-500">Ngày ký: {{ now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</div>
                            @if ($userSignature)
                                <div class="text-[10px] font-mono text-gray-400 break-all">Fingerprint: {{ substr($userSignature->key_fingerprint, 0, 24) }}...</div>
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal ký duyệt bổ sung --}}
    <div x-show="coSignDoc" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-2xl space-y-4">
            <h3 class="text-base font-bold text-gray-900">Ký duyệt bổ sung (Cấp tiếp theo)</h3>
            <p class="text-xs text-gray-600">Chứng từ: <strong x-text="coSignDoc?.code"></strong> — <span x-text="coSignDoc?.title"></span></p>
            <form method="POST" :action="coSignDoc?.url" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Vai trò ký duyệt</label>
                    <input type="text" name="role_label" x-model="coSignRole" required class="nttu-form-control w-full">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-red-700 mb-1">Mã PIN ký số *</label>
                    <input type="password" name="pin" x-model="coSignPin" required autocomplete="off" class="nttu-form-control w-full">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="coSignDoc = null" class="rounded-md border px-3 py-1.5 text-xs font-semibold text-gray-700">Hủy</button>
                    <button type="submit" class="rounded-md bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700">Xác nhận ký duyệt</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal thu hồi --}}
    <div x-show="revokeDoc" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-2xl space-y-4">
            <h3 class="text-base font-bold text-red-700">Thu hồi chữ ký số</h3>
            <p class="text-xs text-gray-600">Chứng từ <strong x-text="revokeDoc?.code"></strong> sẽ chuyển sang trạng thái <strong>Đã thu hồi</strong> trên trang quét QR xác thực.</p>
            <form method="POST" :action="revokeDoc?.url" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Lý do thu hồi *</label>
                    <input type="text" name="reason" x-model="revokeReason" required class="nttu-form-control w-full" placeholder="VD: Sai số liệu, thay thế bằng bản mới...">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="revokeDoc = null" class="rounded-md border px-3 py-1.5 text-xs font-semibold text-gray-700">Đóng</button>
                    <button type="submit" class="rounded-md bg-red-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-red-700">Thu hồi</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
