@props(['field'])

<div class="space-y-1.5" x-show="fieldVisible('{{ $field['key'] }}')" x-cloak
     x-data="{
        dsOpen: false,
        dsLoading: false,
        dsError: '',
        dsPin: '',
        dsSigners: [],
        dsSignerId: '',
        async openDigitalSign() {
            this.dsError = '';
            this.dsPin = '';
            this.dsOpen = true;
            if (this.dsSigners.length === 0) {
                try {
                    const res = await fetch('{{ route('digital-signatures.signers') }}', {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const data = await res.json();
                    this.dsSigners = Array.isArray(data.signers) ? data.signers : [];
                    const current = this.dsSigners.find((s) => s.is_current);
                    this.dsSignerId = current ? String(current.user_id) : (this.dsSigners[0] ? String(this.dsSigners[0].user_id) : '');
                } catch (e) {
                    this.dsError = 'Không tải được danh sách chữ ký số.';
                }
            }
        },
        async submitDigitalSign() {
            if (!this.dsPin.trim()) {
                this.dsError = 'Vui lòng nhập mã PIN ký số.';
                return;
            }
            this.dsLoading = true;
            this.dsError = '';
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const res = await fetch('{{ route('digital-signatures.apply-stamp') }}', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        signer_user_id: this.dsSignerId || null,
                        pin: this.dsPin,
                        context: 'Vi phạm sinh viên (Ký tên xác nhận)',
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Mã PIN không đúng hoặc chưa thiết lập chữ ký số.');
                }
                form.signature_base64 = data.signature_image;
                form.signed = 'Đã ký';
                this.dsOpen = false;
                this.dsPin = '';
            } catch (e) {
                this.dsError = e.message || 'Lỗi áp dụng chữ ký số.';
            } finally {
                this.dsLoading = false;
            }
        },
     }">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label class="flex items-center gap-2 text-sm text-gray-500">
            <x-form-field-icon name="briefcase" tone="blue" />
            <span>{{ $field['label'] }}</span>
        </label>
        <div x-show="!isViewMode" class="inline-flex items-center gap-1.5">
            <button type="button" @click.stop="violationOpenSignature()"
                class="inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50/80 px-2 py-1 text-[11px] font-semibold text-blue-700 hover:bg-blue-100">
                Ký trực tiếp
            </button>
            <button type="button" @click.stop="openDigitalSign()"
                class="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50/80 px-2 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100">
                Dùng chữ ký số
            </button>
        </div>
    </div>

    <div class="relative h-[100px] w-full overflow-hidden rounded-lg border-2 border-dashed transition-all"
         :class="form.signature_base64 ? 'border-[var(--nttu-primary)]/50 bg-cyan-50/30' : 'border-gray-300 hover:border-[var(--nttu-primary)]/30'"
         @click="!isViewMode && violationOpenSignature()">
        <template x-if="form.signature_base64">
            <img :src="form.signature_base64" alt="Chữ ký" class="h-full w-full object-contain p-2">
        </template>
        <template x-if="!form.signature_base64">
            <div class="flex h-full flex-col items-center justify-center gap-1 p-2 text-center text-gray-400">
                <svg class="h-5 w-5 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                <span class="text-xs" x-text="isViewMode ? 'Chưa có chữ ký' : 'Nhấp để ký tên trực tiếp hoặc chọn Dùng chữ ký số'"></span>
            </div>
        </template>
        <button type="button" x-show="form.signature_base64 && !isViewMode" @click.stop="violationClearSignature()"
                class="absolute right-1 top-1 inline-flex h-6 w-6 items-center justify-center rounded-full bg-red-500 text-white shadow">
            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <div x-show="dialogMode !== 'add'" class="mt-2 flex items-center gap-2 rounded-md border border-slate-100 bg-white/50 px-2 py-1">
        <span class="text-[10px] font-bold uppercase tracking-tight text-slate-600">Trạng thái: <span x-text="form.signed || 'Chưa ký'"></span></span>
    </div>

    {{-- Modal chọn chữ ký số --}}
    <div x-show="dsOpen" x-cloak class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4" @click.self="dsOpen = false">
        <div class="w-full max-w-sm rounded-xl bg-white p-5 shadow-2xl space-y-3" @click.stop>
            <h4 class="text-sm font-bold text-gray-900">Áp dụng Chữ ký số — {{ $field['label'] }}</h4>
            <template x-if="dsSigners.length === 0">
                <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-md p-2.5">
                    Chưa có chữ ký số nào. Hãy vào <a href="{{ route('digital-signatures.index') }}" target="_blank" class="underline font-bold">Chữ ký số → Hồ sơ chữ ký số</a> để tạo trước.
                </p>
            </template>
            <template x-if="dsSigners.length > 0">
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Người ký</label>
                        <select x-model="dsSignerId" class="nttu-form-control w-full text-xs">
                            <template x-for="s in dsSigners" :key="s.user_id">
                                <option :value="String(s.user_id)" x-text="s.signer_name + (s.signer_title ? ' (' + s.signer_title + ')' : '')"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-red-700 mb-1">Mã PIN ký số *</label>
                        <input type="password" x-model="dsPin" @keydown.enter.prevent="submitDigitalSign()" autocomplete="off" class="nttu-form-control w-full text-xs" placeholder="Nhập mã PIN ký số">
                    </div>
                </div>
            </template>
            <p x-show="dsError" x-text="dsError" class="text-xs text-red-600"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="dsOpen = false" class="rounded-md border px-3 py-1.5 text-xs font-semibold text-gray-700">Hủy</button>
                <button type="button" x-show="dsSigners.length > 0" @click="submitDigitalSign()" :disabled="dsLoading"
                    class="rounded-md bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                    <span x-text="dsLoading ? 'Đang xác thực...' : 'Xác nhận ký số'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
