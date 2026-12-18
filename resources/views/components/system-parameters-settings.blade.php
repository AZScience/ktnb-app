@props([
    'params' => [],
    'saveUrl' => '',
    'verifyUrls' => [],
    'lecturerPortalUrl' => '',
    'automationCatalog' => [],
    'automationStatuses' => [],
    'automationCronUrl' => '',
    'automationUrls' => [],
    'pmtBotUrls' => [],
    'pmtBotExeStatus' => [],
])

@php
    $tabs = [
        ['id' => 'interface', 'label' => 'Giao diện', 'icon' => 'layout', 'tone' => 'rose'],
        ['id' => 'integration', 'label' => 'Tích hợp', 'icon' => 'database', 'tone' => 'green'],
        ['id' => 'lcms', 'label' => 'Trang liên kết', 'icon' => 'globe', 'tone' => 'orange'],
        ['id' => 'lecturer-portal', 'label' => 'Cổng Giảng viên', 'icon' => 'user-circle', 'tone' => 'indigo'],
        ['id' => 'email', 'label' => 'Email', 'icon' => 'mail', 'tone' => 'blue'],
        ['id' => 'ai', 'label' => 'AI', 'icon' => 'sparkles', 'tone' => 'purple'],
        ['id' => 'evidence', 'label' => 'Minh chứng', 'icon' => 'camera', 'tone' => 'amber'],
        ['id' => 'periods', 'label' => 'Tiết học', 'icon' => 'clock', 'tone' => 'cyan'],
        ['id' => 'automation', 'label' => 'Tự động hóa', 'icon' => 'activity', 'tone' => 'teal'],
    ];
@endphp

@php $pagePerms = $nttuPage('/settings/parameters'); @endphp

<div
    x-data="systemParametersPage({
        params: @js($params),
        saveUrl: @js($saveUrl),
        verifyUrls: @js($verifyUrls),
        lecturerPortalUrl: @js($lecturerPortalUrl),
        automationCatalog: @js($automationCatalog),
        automationStatuses: @js($automationStatuses),
        automationCronUrl: @js($automationCronUrl),
        automationUrls: @js($automationUrls),
        pmtBotUrls: @js($pmtBotUrls),
        pmtBotExeStatus: @js($pmtBotExeStatus),
        canEdit: @js($pagePerms['edit']),
    })"
    class="space-y-4"
>
    <div x-show="toast" x-cloak
        class="fixed top-4 right-4 z-[70] max-w-md rounded-lg px-4 py-3 text-sm text-white shadow-lg flex items-center justify-between gap-3"
        :class="toast?.type === 'success' ? 'bg-green-600' : 'bg-red-600'">
        <span x-text="toast?.message"></span>
        <button type="button" @click="toast = null" class="shrink-0 rounded-full p-1 text-white/70 hover:bg-black/10 hover:text-white transition-colors" title="Đóng">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
        </button>
    </div>

    <div x-show="isChanged" x-cloak class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Bạn có thay đổi chưa lưu. Hãy nhấn <strong>Lưu tất cả thay đổi</strong> ở cuối trang trước khi rời đi.
    </div>

    <div class="nttu-card shadow-sm overflow-hidden">
        <div class="flex flex-col gap-4 border-b px-4 py-4 md:flex-row md:items-center md:justify-between md:px-6">
            <h2 class="flex items-center gap-2 text-xl font-semibold text-gray-900">
                <x-form-field-icon name="settings" tone="lime" class="h-6 w-6" />
                <span>Cấu hình tham số</span>
            </h2>
            <div class="flex flex-wrap gap-1 rounded-lg bg-slate-200/60 p-1">
                @foreach ($tabs as $tabItem)
                    <button type="button" @click="tab = '{{ $tabItem['id'] }}'"
                        class="inline-flex items-center gap-1.5 rounded-md px-3 py-2 text-xs font-semibold transition"
                        :class="tab === '{{ $tabItem['id'] }}' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:bg-white/70'">
                        <x-form-field-icon :name="$tabItem['icon']" :tone="$tabItem['tone']" class="h-4 w-4" />
                        <span>{{ $tabItem['label'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Giao diện --}}
        <div x-show="tab === 'interface'" x-cloak class="space-y-8 p-6">
            <div class="flex items-start gap-4">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-500/10">
                    <x-form-field-icon name="layout" tone="rose" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Cấu hình Giao diện</h3>
                    <p class="mt-0.5 text-sm text-gray-500">Thiết lập logo, trang đăng nhập và thông tin liên hệ hiển thị trên hệ thống.</p>
                </div>
            </div>

            {{-- 1. Thương hiệu ứng dụng --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-500 text-xs font-bold text-white">1</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Thương hiệu ứng dụng</h4>
                        <p class="text-xs text-gray-500">Logo hiển thị trên thanh điều hướng và tiêu đề trang.</p>
                    </div>
                </div>
                <div class="grid gap-6 p-5 lg:grid-cols-5">
                    <div class="space-y-4 lg:col-span-3">
                        <div class="space-y-2">
                            <x-form-label icon="layout" tone="rose">Logo / Banner</x-form-label>
                            <input type="text" class="nttu-form-control w-full" placeholder="https://... hoặc tải ảnh bên dưới"
                                x-model="localParams.bannerUrl">
                            <p class="text-xs text-gray-500">Nên dùng PNG nền trong suốt. Kích thước gợi ý: 800×400 px.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-dashed border-slate-300 bg-white px-3 py-2 text-sm hover:bg-slate-50" :class="isUploadingImage ? 'pointer-events-none opacity-50' : ''">
                                <x-form-field-icon name="upload" tone="blue" class="h-4 w-4" />
                                <span x-text="isUploadingImage ? 'Đang xử lý...' : 'Tải ảnh lên'"></span>
                                <input type="file" accept="image/*" class="hidden" @change="handleImageUpload($event, 'bannerUrl', 800, 400, 0.8)">
                            </label>
                            <button type="button" x-show="hasBanner()" @click="patchParam('bannerUrl', '')"
                                class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-red-600 hover:bg-red-50">
                                <x-form-field-icon name="delete" tone="destructive" class="h-4 w-4" />
                                Xóa ảnh
                            </button>
                        </div>
                        <div class="max-w-xs">
                            <x-form-label icon="activity" tone="orange">Chiều cao hiển thị (px)</x-form-label>
                            <input type="number" min="24" max="120" step="1" class="nttu-form-control w-full" x-model="localParams.bannerHeight">
                            <p class="mt-1 text-xs text-gray-500">Phạm vi khuyến nghị: 32–80 px.</p>
                        </div>
                    </div>
                    <div class="lg:col-span-2">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Xem trước Sidebar Menu</p>
                    <div class="overflow-hidden rounded-lg border bg-white shadow-sm flex h-40">
                        <!-- Sidebar preview -->
                        <div class="w-48 shrink-0 border-r bg-white flex flex-col">
                            <div class="flex h-16 shrink-0 items-center justify-center overflow-hidden border-b px-2">
                                <template x-if="hasBanner()">
                                    <img :src="localParams.bannerUrl" alt="Logo" class="w-full object-contain" :style="`height: ${bannerPreviewHeight()}px; max-height: ${bannerPreviewHeight()}px`">
                                </template>
                                <template x-if="!hasBanner()">
                                    <span class="text-xl font-bold text-[var(--nttu-primary)]">N</span>
                                </template>
                            </div>
                            <div class="flex-1 p-3 space-y-3">
                                <div class="flex items-center gap-2">
                                    <div class="h-4 w-4 rounded bg-indigo-500"></div>
                                    <div class="h-4 flex-1 rounded bg-gray-100"></div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="h-4 w-4 rounded bg-orange-500"></div>
                                    <div class="h-4 w-2/3 rounded bg-gray-100"></div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <div class="h-4 w-4 rounded bg-green-500"></div>
                                    <div class="h-4 w-3/4 rounded bg-gray-100"></div>
                                </div>
                            </div>
                        </div>
                        <!-- Main content preview -->
                        <div class="flex-1 bg-slate-50 flex flex-col">
                            <div class="h-12 shrink-0 border-b bg-white flex items-center justify-between px-4">
                                <div class="h-4 w-4 rounded bg-gray-200"></div>
                                <div class="h-6 w-6 rounded-full bg-blue-100"></div>
                            </div>
                            <div class="flex-1 p-4 flex items-center justify-center text-xs italic text-gray-400">
                                Nội dung trang
                            </div>
                        </div>
                    </div>
                </div>
                </div>
            </section>

            {{-- 2. Tiêu đề thanh tiêu đề (Header Title) --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">2</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Tiêu đề thanh tiêu đề (Header Title)</h4>
                        <p class="text-xs text-gray-500">Tùy chỉnh nội dung chữ, màu sắc, cỡ chữ, độ đậm và định dạng tiêu đề trên thanh điều hướng hệ thống.</p>
                    </div>
                </div>
                <div class="grid gap-6 p-5 lg:grid-cols-12">
                    {{-- Cột cài đặt (7 cols) --}}
                    <div class="space-y-4 lg:col-span-7">
                        {{-- Nội dung tiêu đề --}}
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <x-form-label icon="edit" tone="indigo">Nội dung tiêu đề</x-form-label>
                                <button type="button" 
                                    @click="localParams.headerTitleText = 'CÔNG CỤ KIỂM SOÁT'" 
                                    class="text-xs text-indigo-600 hover:text-indigo-800 hover:underline">
                                    Khôi phục mặc định
                                </button>
                            </div>
                            <input type="text" class="nttu-form-control w-full font-medium" 
                                placeholder="CÔNG CỤ KIỂM SOÁT"
                                x-model="localParams.headerTitleText">
                            <p class="text-xs text-gray-500">Tiêu đề xuất hiện ở chính giữa thanh trên cùng (Header) của ứng dụng.</p>
                        </div>

                        {{-- Màu chữ & Bảng màu nhanh --}}
                        <div class="space-y-2">
                            <x-form-label icon="sparkles" tone="rose">Màu sắc tiêu đề chính</x-form-label>
                            <div class="flex items-center gap-3">
                                <input type="color" class="h-10 w-12 cursor-pointer rounded-lg border border-slate-300 p-1 bg-white shadow-sm"
                                    x-model="localParams.headerTitleColor">
                                <input type="text" class="nttu-form-control w-32 uppercase font-mono text-sm"
                                    placeholder="#111827"
                                    x-model="localParams.headerTitleColor">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" @click="localParams.headerTitleColor = '#111827'" title="Đen xám (Mặc định)"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#111827' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #111827;"></button>
                                    <button type="button" @click="localParams.headerTitleColor = '#0054a6'" title="Xanh NTTU"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#0054a6' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #0054a6;"></button>
                                    <button type="button" @click="localParams.headerTitleColor = '#1d4ed8'" title="Xanh dương"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#1d4ed8' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #1d4ed8;"></button>
                                    <button type="button" @click="localParams.headerTitleColor = '#b91c1c'" title="Đỏ đô"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#b91c1c' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #b91c1c;"></button>
                                    <button type="button" @click="localParams.headerTitleColor = '#047857'" title="Xanh ngọc"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#047857' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #047857;"></button>
                                    <button type="button" @click="localParams.headerTitleColor = '#d97706'" title="Vàng hổ phách"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#d97706' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #d97706;"></button>
                                    <button type="button" @click="localParams.headerTitleColor = '#7c3aed'" title="Tím"
                                        class="h-7 w-7 rounded-full border border-slate-300 transition hover:scale-110 active:scale-95 shadow-sm"
                                        :class="localParams.headerTitleColor === '#7c3aed' ? 'ring-2 ring-indigo-500 ring-offset-2' : ''"
                                        style="background-color: #7c3aed;"></button>
                                </div>
                            </div>
                        </div>

                        {{-- Hiệu ứng Gradient đa sắc --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <x-form-label icon="sparkles" tone="purple">Màu sắc Gradient</x-form-label>
                                <select class="nttu-form-control w-full" x-model="localParams.headerTitleGradient">
                                    <option value="none">Đơn sắc (Dùng màu chính)</option>
                                    <option value="blue-cyan">Xanh NTTU ➔ Cyan hiện đại</option>
                                    <option value="purple-pink">Tím hoàng gia ➔ Hồng rực rỡ</option>
                                    <option value="sunset">Hoàng hôn Đỏ ➔ Cam ➔ Vàng</option>
                                    <option value="emerald">Xanh lục ngọc bảo sang trọng</option>
                                    <option value="gold">Vàng ánh kim cao cấp</option>
                                    <option value="custom">Tùy chỉnh 2 màu...</option>
                                </select>
                            </div>

                            <div class="space-y-1.5" x-show="localParams.headerTitleGradient === 'custom'" x-cloak>
                                <x-form-label icon="tag" tone="teal">Màu Gradient thứ 2</x-form-label>
                                <div class="flex items-center gap-2">
                                    <input type="color" class="h-10 w-12 cursor-pointer rounded-lg border border-slate-300 p-1 bg-white shadow-sm"
                                        x-model="localParams.headerTitleGradientColor2">
                                    <input type="text" class="nttu-form-control flex-1 uppercase font-mono text-sm"
                                        placeholder="#06b6d4"
                                        x-model="localParams.headerTitleGradientColor2">
                                </div>
                            </div>
                        </div>

                        {{-- Cỡ chữ & Độ đậm --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <x-form-label icon="tag" tone="blue">Cỡ chữ (Font Size)</x-form-label>
                                <div class="flex items-center gap-2">
                                    <select class="nttu-form-control flex-1" x-model="localParams.headerTitleFontSize">
                                        <option value="14">14px - Rất nhỏ</option>
                                        <option value="16">16px - Nhỏ</option>
                                        <option value="18">18px - Vừa</option>
                                        <option value="20">20px - Tiêu chuẩn (Mặc định)</option>
                                        <option value="22">22px - Lớn</option>
                                        <option value="24">24px - Rất lớn</option>
                                        <option value="28">28px - Cực lớn</option>
                                    </select>
                                    <div class="flex items-center gap-1 w-20 shrink-0">
                                        <input type="number" min="12" max="36" step="1" class="nttu-form-control w-full text-center" x-model="localParams.headerTitleFontSize">
                                        <span class="text-xs text-gray-500 font-medium">px</span>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <x-form-label icon="activity" tone="amber">Độ đậm (Font Weight)</x-form-label>
                                <select class="nttu-form-control w-full" x-model="localParams.headerTitleFontWeight">
                                    <option value="400">400 - Thường (Normal)</option>
                                    <option value="500">500 - Vừa (Medium)</option>
                                    <option value="600">600 - Bán đậm (Semi-Bold)</option>
                                    <option value="700">700 - Đậm (Bold - Mặc định)</option>
                                    <option value="800">800 - Rất đậm (Extra-Bold)</option>
                                    <option value="900">900 - Siêu đậm (Black)</option>
                                </select>
                            </div>
                        </div>

                        {{-- Định dạng chữ: Kiểu chữ, In hoa, Khoảng cách ký tự --}}
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="space-y-1.5">
                                <x-form-label icon="layout" tone="purple">Kiểu viết hoa</x-form-label>
                                <select class="nttu-form-control w-full" x-model="localParams.headerTitleTransform">
                                    <option value="uppercase">IN HOA (Mặc định)</option>
                                    <option value="none">Bình thường (như nhập)</option>
                                    <option value="capitalize">Viết Hoa Chữ Đầu Từ</option>
                                </select>
                            </div>

                            <div class="space-y-1.5">
                                <x-form-label icon="note" tone="teal">Kiểu dáng (Style)</x-form-label>
                                <select class="nttu-form-control w-full" x-model="localParams.headerTitleStyle">
                                    <option value="normal">Thẳng đứng (Mặc định)</option>
                                    <option value="italic">Chữ in nghiêng</option>
                                </select>
                            </div>

                            <div class="space-y-1.5">
                                <x-form-label icon="activity" tone="lime">Khoảng cách ký tự</x-form-label>
                                <select class="nttu-form-control w-full" x-model="localParams.headerTitleLetterSpacing">
                                    <option value="0">Bình thường (0)</option>
                                    <option value="0.025em">Rộng nhẹ (0.025em)</option>
                                    <option value="0.05em">Rộng vừa (0.05em - Mặc định)</option>
                                    <option value="0.1em">Rất rộng (0.1em)</option>
                                </select>
                            </div>
                        </div>

                        {{-- KHỐI MỚI: HIỆU ỨNG ĐỔ BÓNG, HOẠT ẢNH & KHUNG TRANG TRÍ --}}
                        <div class="rounded-lg border border-indigo-100 bg-indigo-50/40 p-4 space-y-4">
                            <div class="flex items-center gap-2">
                                <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-600 text-[10px] font-bold text-white">★</span>
                                <h5 class="text-xs font-bold uppercase tracking-wide text-indigo-950">Hiệu ứng đặc biệt (Effects &amp; Animations)</h5>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                {{-- Hiệu ứng đổ bóng & Ánh sáng --}}
                                <div class="space-y-1.5">
                                    <x-form-label icon="shield" tone="blue">Đổ bóng &amp; Ánh sáng</x-form-label>
                                    <select class="nttu-form-control w-full" x-model="localParams.headerTitleEffect">
                                        <option value="none">Không đổ bóng</option>
                                        <option value="shadow-soft">Bóng mờ êm dịu</option>
                                        <option value="shadow-3d">Nổi khối 3D sống động</option>
                                        <option value="glow-neon">Phát sáng Neon viền</option>
                                        <option value="shadow-strong">Đổ bóng đậm chiều sâu</option>
                                        <option value="letterpress">Chìm khối Letterpress</option>
                                    </select>
                                </div>

                                {{-- Hoạt ảnh chuyển động --}}
                                <div class="space-y-1.5">
                                    <x-form-label icon="sparkles" tone="amber">Hiệu ứng hoạt ảnh</x-form-label>
                                    <select class="nttu-form-control w-full" x-model="localParams.headerTitleAnimation">
                                        <option value="none">Tĩnh (Không hoạt ảnh)</option>
                                        <option value="shimmer">Ánh kim quét lấp lánh (Shimmer)</option>
                                        <option value="pulse">Nhịp thở mềm mại (Soft Pulse)</option>
                                        <option value="glow-pulse">Hào quang phát sáng (Glow Pulse)</option>
                                        <option value="float">Bồng bềnh nhẹ nhàng (Floating)</option>
                                    </select>
                                </div>

                                {{-- Khung viền trang trí --}}
                                <div class="space-y-1.5">
                                    <x-form-label icon="layout" tone="teal">Khung / Nền bao quanh</x-form-label>
                                    <select class="nttu-form-control w-full" x-model="localParams.headerTitleBadge">
                                        <option value="none">Không khung nền</option>
                                        <option value="pill-subtle">Viên nang mờ (Subtle Pill)</option>
                                        <option value="pill-glass">Kính mờ cao cấp (Glassmorphism)</option>
                                        <option value="underline-gradient">Gạch chân nghệ thuật</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Cột xem trước trực tiếp (5 cols) --}}
                    <div class="lg:col-span-5 flex flex-col justify-start">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Xem trước thanh điều hướng (Live Preview)</p>
                        
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 shadow-inner space-y-3">
                            {{-- Header bar mô phỏng thật --}}
                            <div class="flex h-16 items-center justify-between rounded-lg border border-slate-200 bg-white px-4 shadow-sm overflow-hidden">
                                {{-- Nút hamburger mô phỏng --}}
                                <div class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-[var(--nttu-primary)] hover:bg-slate-100">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                                    </svg>
                                </div>

                                {{-- Title preview with dynamic styling and wrapper badge --}}
                                <div class="flex flex-1 items-center justify-center px-2 text-center overflow-hidden">
                                    <div :class="headerTitleBadgeClass()">
                                        <span
                                            class="truncate transition-all duration-150"
                                            :style="headerTitlePreviewStyle()"
                                            x-text="localParams.headerTitleText || 'CÔNG CỤ KIỂM SOÁT'"
                                        ></span>
                                    </div>
                                </div>

                                {{-- Icon chuông & User mô phỏng --}}
                                <div class="flex items-center gap-1 shrink-0">
                                    <div class="inline-flex h-8 w-8 items-center justify-center rounded-full text-gray-500 hover:bg-slate-100">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                        </svg>
                                    </div>
                                    <div class="h-8 w-8 rounded-full border border-slate-200 bg-indigo-50 flex items-center justify-center text-xs font-bold text-indigo-700">
                                        VP
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-md border border-indigo-100 bg-indigo-50/60 p-2 text-center text-xs text-indigo-900">
                                ⚡ <strong>Cập nhật trực tiếp:</strong> Tiêu đề trên thanh Header ở đầu trang được đồng bộ tự động ngay khi bạn chỉnh sửa và cập nhật lưu trữ vĩnh viễn khi bấm <em>Lưu tất cả thay đổi</em>.
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 3. Trang đăng nhập --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-500 text-xs font-bold text-white">3</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Trang đăng nhập</h4>
                        <p class="text-xs text-gray-500">Hình nền và câu trích dẫn ở màn hình đăng nhập.</p>
                    </div>
                </div>
                <div class="grid gap-6 p-5 xl:grid-cols-2">
                    <div class="space-y-5">
                        <div class="space-y-2">
                            <x-form-label icon="camera" tone="blue">Hình nền (nửa trái màn hình)</x-form-label>
                            <input type="text" class="nttu-form-control w-full" placeholder="https://... hoặc tải ảnh"
                                x-model="localParams.loginImageUrl">
                            <p class="text-xs text-gray-500">Ảnh ngang, gợi ý 1200×800 px. Hiển thị trên desktop.</p>
                            <div class="flex flex-wrap gap-2">
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-dashed border-slate-300 bg-white px-3 py-2 text-sm hover:bg-slate-50" :class="isUploadingImage ? 'pointer-events-none opacity-50' : ''">
                                    <x-form-field-icon name="upload" tone="blue" class="h-4 w-4" />
                                    Tải ảnh lên
                                    <input type="file" accept="image/*" class="hidden" @change="handleImageUpload($event, 'loginImageUrl', 1200, 800, 0.7)">
                                </label>
                                <button type="button" x-show="hasLoginImage()" @click="patchParam('loginImageUrl', '')"
                                    class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-red-600 hover:bg-red-50">
                                    <x-form-field-icon name="delete" tone="destructive" class="h-4 w-4" />
                                    Xóa ảnh
                                </button>
                            </div>
                        </div>
                        <div>
                            <x-form-label icon="note" tone="teal">Câu trích dẫn</x-form-label>
                            <textarea rows="3" class="nttu-form-control w-full" x-model="localParams.loginQuote" placeholder="Nhập câu trích dẫn truyền cảm hứng..."></textarea>
                        </div>
                        <div>
                            <x-form-label icon="user" tone="indigo">Tác giả trích dẫn</x-form-label>
                            <input type="text" class="nttu-form-control w-full" x-model="localParams.loginQuoteAuthor" placeholder="Tên tác giả hoặc nguồn trích dẫn">
                        </div>
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Xem trước trang đăng nhập</p>
                        <div class="overflow-hidden rounded-lg border bg-white shadow-sm">
                            <div class="grid min-h-[220px] grid-cols-2">
                                <div class="relative overflow-hidden bg-slate-200">
                                    <template x-if="hasLoginImage()">
                                        <img :src="localParams.loginImageUrl" alt="Login bg" class="absolute inset-0 h-full w-full object-cover">
                                    </template>
                                    <div class="absolute inset-0 bg-gradient-to-t from-zinc-900/70 to-transparent"></div>
                                    <div class="absolute inset-x-0 bottom-0 space-y-1 p-3 text-[10px] leading-snug text-white">
                                        <p class="italic">&ldquo;<span x-text="localParams.loginQuote || 'Câu trích dẫn...'"></span>&rdquo;</p>
                                        <p class="text-right font-semibold">— <span x-text="localParams.loginQuoteAuthor || 'Tác giả'"></span></p>
                                    </div>
                                </div>
                                <div class="flex flex-col items-center justify-center gap-2 bg-white p-4">
                                    <div class="h-6 w-16 rounded bg-slate-100"></div>
                                    <div class="h-2 w-20 rounded bg-slate-100"></div>
                                    <div class="mt-2 h-7 w-full max-w-[88px] rounded bg-[var(--nttu-table-head)]/80"></div>
                                    <span class="text-[9px] text-gray-400">Form đăng nhập</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 4. Liên hệ & hỗ trợ --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-teal-500 text-xs font-bold text-white">4</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Liên hệ &amp; hỗ trợ</h4>
                        <p class="text-xs text-gray-500">Thông tin hiển thị khi người dùng cần trợ giúp hoặc liên hệ quản trị.</p>
                    </div>
                </div>
                <div class="grid gap-4 p-5 md:grid-cols-2">
                    <div>
                        <x-form-label icon="mail" tone="blue">Email quản trị</x-form-label>
                        <input type="email" class="nttu-form-control w-full" x-model="localParams.adminEmail" placeholder="admin@ntt.edu.vn">
                        <p class="mt-1 text-xs text-gray-500">Email nhận yêu cầu hỗ trợ kỹ thuật.</p>
                    </div>
                    <div>
                        <x-form-label icon="phone" tone="green">Số điện thoại hỗ trợ</x-form-label>
                        <input type="text" class="nttu-form-control w-full" x-model="localParams.supportPhone" placeholder="0xxx xxx xxx">
                    </div>
                    <div class="md:col-span-2">
                        <x-form-label icon="tag" tone="primary">Website</x-form-label>
                        <input type="url" class="nttu-form-control w-full" x-model="localParams.website" placeholder="https://ntt.edu.vn">
                    </div>
                    <div class="md:col-span-2">
                        <x-form-label icon="file-text" tone="blue">Nội dung chân trang (Footer / Bản quyền)</x-form-label>
                        <input type="text" class="nttu-form-control w-full" x-model="localParams.footerText" placeholder="Bản quyền © 2026 thuộc về Đại học Nguyễn Tất Thành - Phòng Kiểm tra Nội bộ. All rights reserved.">
                        <p class="mt-1 text-xs text-gray-500">Dòng chữ hiển thị ở cuối tất cả các trang hệ thống.</p>
                    </div>
                </div>
            </section>
        </div>

        {{-- Tích hợp --}}
        <div x-show="tab === 'integration'" x-cloak class="space-y-4 p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-green-500/10">
                    <x-form-field-icon name="database" tone="green" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Tích hợp Google Sheets (AI Assistant)</h3>
                    <p class="text-sm text-gray-500">Cấu hình kết nối để Trợ lý AI có thể đọc dữ liệu nội bộ.</p>
                </div>
            </div>
            <div>
                <x-form-label icon="tag" tone="green">Google Sheet ID</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.googleSheetId" placeholder="1a2b3c4d5e6f7g8h9i0j...">
            </div>
            <div>
                <x-form-label icon="file-text" tone="blue">Tên Tab Hỏi đáp (FAQ)</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.faqSheetTabName" placeholder="FAQ">
            </div>
            <hr class="border-slate-200">
            <div>
                <x-form-label icon="mail" tone="teal">Service Account Email</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.googleServiceAccountEmail" placeholder="example@project-id.iam.gserviceaccount.com">
            </div>
            <div>
                <x-form-label icon="lock" tone="orange">Private Key</x-form-label>
                <textarea rows="5" class="nttu-form-control w-full font-mono text-xs" x-model="localParams.googlePrivateKey"
                    placeholder="-----BEGIN PRIVATE KEY-----&#10;...&#10;-----END PRIVATE KEY-----"></textarea>
            </div>
            <div class="flex justify-end">
                <button type="button" @click="verifyGoogle()" :disabled="isVerifyingGoogle"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-[var(--nttu-primary)] hover:bg-slate-50 disabled:opacity-50">
                    <x-form-field-icon name="refresh" tone="green" class="h-4 w-4" />
                    <span x-text="isVerifyingGoogle ? 'Đang kiểm tra...' : 'Kiểm tra kết nối Google Sheet'"></span>
                </button>
            </div>

            <hr class="my-6 border-slate-200">

            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10">
                    <x-form-field-icon name="layout" tone="green" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Google Sheet – Báo cáo tổng hợp học kỳ</h3>
                    <p class="text-sm text-gray-500">Dùng cho đẩy dữ liệu từ Người tốt việc tốt, Tiếp nhận yêu cầu và Tiếp nhận đơn thư (tách với Sheet báo cáo cuối ngày).</p>
                </div>
            </div>
            <div>
                <x-form-label icon="tag" tone="green">Google Sheet ID (báo cáo tổng hợp)</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.summaryReportGoogleSheetId"
                    placeholder="18eUrHg297CBKNRkpIqLzQICatmmDeGNK-D16minE7Uo">
                <p class="mt-1 text-xs text-gray-500">Sheet mặc định: <strong>TỔNG HỢP GHI NHẬN KIỂM TRA HỌC KỲ</strong> (<code>18eUrHg297CBKNRkpIqLzQICatmmDeGNK-D16minE7Uo</code>). Có thể dán cả URL Google Sheet. Dùng chung Service Account bên trên.</p>
            </div>
            <div class="flex justify-end">
                <button type="button" @click="verifySummaryGoogle()" :disabled="isVerifyingSummaryGoogle"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-[var(--nttu-primary)] hover:bg-slate-50 disabled:opacity-50">
                    <x-form-field-icon name="refresh" tone="green" class="h-4 w-4" />
                    <span x-text="isVerifyingSummaryGoogle ? 'Đang kiểm tra...' : 'Kiểm tra Sheet tổng hợp học kỳ'"></span>
                </button>
            </div>
        </div>

        {{-- Trang LCMS --}}
        <div x-show="tab === 'lcms'" x-cloak class="space-y-4 p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-orange-500/10">
                    <x-form-field-icon name="globe" tone="orange" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Trang E-Learning (LCMS)</h3>
                    <p class="text-sm text-gray-500">Cấu hình tài khoản đăng nhập để cào dữ liệu và lấy Link Google Meet từ Moodle.</p>
                </div>
            </div>
            <div>
                <x-form-label icon="link" tone="blue">Đường dẫn trang LCMS (URL)</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.lcmsUrl" placeholder="https://lcms.ntt.edu.vn">
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-form-label icon="user" tone="orange">Tên đăng nhập LCMS</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.lcmsUser" placeholder="Tài khoản...">
                </div>
                <div>
                    <x-form-label icon="key" tone="red">Mật khẩu LCMS</x-form-label>
                    <input type="password" class="nttu-form-control w-full" x-model="localParams.lcmsPass" placeholder="Mật khẩu...">
                </div>
            </div>

            <hr class="my-4 border-slate-200">

            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10">
                    <x-form-field-icon name="globe" tone="emerald" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Cổng LMS Đào tạo Từ xa (SVTX)</h3>
                    <p class="text-sm text-gray-500">Cấu hình tài khoản Portal Giảng viên để lấy Link Google Meet và dữ liệu từ trang Chấm công lịch học (<strong>svtx.ntt.edu.vn</strong>).</p>
                </div>
            </div>
            <div>
                <x-form-label icon="link" tone="blue">Đường dẫn cổng LMS Từ xa (URL)</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.svtxUrl" placeholder="https://svtx.ntt.edu.vn">
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-form-label icon="user" tone="emerald">Mã cán bộ / Tên đăng nhập</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.svtxUser" placeholder="Nhập mã cán bộ...">
                </div>
                <div>
                    <x-form-label icon="key" tone="red">Mật khẩu</x-form-label>
                    <input type="password" class="nttu-form-control w-full" x-model="localParams.svtxPass" placeholder="Nhập mật khẩu...">
                </div>
            </div>

            <hr class="my-4 border-slate-200">

            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-500/10">
                    <x-form-field-icon name="activity" tone="blue" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Bot tự động xuất lịch PMT-EMS (<span class="font-mono text-base text-[var(--nttu-primary)]">pmt_ems_bot</span>)</h3>
                    <p class="text-sm text-gray-500">Lưu tập trung cấu hình cho công cụ tự động xuất lịch từ PMT-EMS và đẩy lên hệ thống web, kèm nút tạo gói tải về chạy ngay.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-form-label icon="calendar" tone="orange">Ngày tải lịch</x-form-label>
                    <select class="nttu-form-control w-full" x-model="localParams.pmtBotTargetDate">
                        <option value="tomorrow">Ngày mai (Mặc định)</option>
                        <option value="today">Ngày hiện tại</option>
                    </select>
                </div>
                <div>
                    <x-form-label icon="folder" tone="blue">Thư mục lưu file Excel (save_dir)</x-form-label>
                    <input type="text" class="nttu-form-control w-full font-mono text-xs" x-model="localParams.pmtBotSaveDir" placeholder="I:\My Drive\lichhoc">
                </div>
            </div>

            <div>
                <x-form-label icon="link" tone="blue">Link website KTNB (domain)</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.pmtBotDomain" placeholder="https://kiemtranoibo-ccks.ntt.edu.vn">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-form-label icon="mail" tone="blue">Email đăng nhập web KTNB</x-form-label>
                    <input type="email" class="nttu-form-control w-full" x-model="localParams.pmtBotWebEmail" placeholder="email@ntt.edu.vn">
                </div>
                <div x-data="{ showPwd: false }">
                    <x-form-label icon="key" tone="red">Mật khẩu web KTNB</x-form-label>
                    <div class="relative">
                        <input :type="showPwd ? 'text' : 'password'" class="nttu-form-control w-full pr-10" x-model="localParams.pmtBotWebPassword" placeholder="Mật khẩu tài khoản web...">
                        <button type="button" @click="showPwd = !showPwd" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600" :title="showPwd ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'">
                            <svg x-show="!showPwd" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            <svg x-show="showPwd" x-cloak class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                        </button>
                    </div>
                </div>
            </div>

            <div>
                <x-form-label icon="folder" tone="indigo">Đường dẫn phần mềm PMT-EMS (AutoUpdate.exe)</x-form-label>
                <input type="text" class="nttu-form-control w-full font-mono text-xs" x-model="localParams.pmtBotExePath" placeholder="C:\Program Files (x86)\PMT-EMS\PMT-EMS Education\AutoUpdate.exe">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-form-label icon="user" tone="indigo">Tên đăng nhập phần mềm PMT-EMS</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.pmtBotPmtUsername" placeholder="Ví dụ: 01042434">
                </div>
                <div x-data="{ showPwd: false }">
                    <x-form-label icon="key" tone="red">Mật khẩu phần mềm PMT-EMS</x-form-label>
                    <div class="relative">
                        <input :type="showPwd ? 'text' : 'password'" class="nttu-form-control w-full pr-10" x-model="localParams.pmtBotPmtPassword" placeholder="Mật khẩu đăng nhập PMT-EMS...">
                        <button type="button" @click="showPwd = !showPwd" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600" :title="showPwd ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'">
                            <svg x-show="!showPwd" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            <svg x-show="showPwd" x-cloak class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                        </button>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-blue-200 bg-blue-50/60 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-sm">
                        <p class="font-semibold text-slate-800">Tạo & tải gói chạy <span class="font-mono text-[var(--nttu-primary)]">pmt_ems_bot.exe</span> theo cấu hình trên</p>
                        <p class="text-xs text-slate-600 mt-0.5" x-show="pmtBotExeStatus?.exists" x-cloak>
                            Trạng thái file <code>.exe</code> mẫu trên máy chủ:
                            <span class="font-semibold text-emerald-700">Đã sẵn sàng</span>
                            (<span x-text="pmtBotExeStatus.size_mb + ' MB'"></span> · cập nhật <span x-text="pmtBotExeStatus.updated_at"></span>)
                        </p>
                        <p class="text-xs text-amber-700 mt-0.5" x-show="!pmtBotExeStatus?.exists" x-cloak>
                            Chưa có file <code>pmt_ems_bot.exe</code> mẫu trên máy chủ — bấm <strong>Tải lên file .exe mẫu</strong> (1 lần duy nhất) để kích hoạt nút tải gói <code>.zip</code>.
                        </p>
                    </div>
                </div>

                <div x-show="pmtBotUploading" x-cloak class="space-y-1">
                    <div class="flex items-center justify-between text-xs font-medium text-blue-800">
                        <span>Đang tải file pmt_ems_bot.exe mẫu lên máy chủ...</span>
                        <span x-text="pmtBotUploadPercent + '%'"></span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-blue-200">
                        <div class="h-full bg-[var(--nttu-primary)] transition-all duration-200" :style="'width: ' + pmtBotUploadPercent + '%'"></div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button"
                        @click="downloadPmtBotPackage()"
                        :disabled="pmtBotDownloading || pmtBotUploading || !pmtBotExeStatus?.exists"
                        class="inline-flex items-center gap-2 rounded-lg bg-[var(--nttu-primary)] px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:opacity-95 disabled:opacity-50">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span x-text="pmtBotDownloading ? 'Đang đóng gói...' : 'Tạo & tải pmt_ems_bot.zip (.exe + cấu hình)'"></span>
                    </button>

                    <button type="button"
                        @click="downloadPmtBotConfig()"
                        :disabled="pmtBotDownloading || pmtBotUploading"
                        class="inline-flex items-center gap-2 rounded-lg border border-blue-300 bg-white px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Chỉ tải bot_config.json</span>
                    </button>

                    <label x-show="canEdit" class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        :class="pmtBotUploading && 'pointer-events-none opacity-50'">
                        <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <span x-text="pmtBotExeStatus?.exists ? 'Cập nhật file .exe mẫu' : 'Tải lên file .exe mẫu'"></span>
                        <input type="file" accept=".exe" class="hidden" @change="uploadPmtBotExe($event)">
                    </label>
                </div>
            </div>

            <div class="rounded bg-slate-50 p-4 border border-slate-200 mt-2 text-sm text-slate-700">
                <p><strong>Lưu ý:</strong> Mật khẩu bạn nhập ở đây sẽ được lưu trữ dưới dạng bản rõ (plaintext) trong cơ sở dữ liệu để hệ thống có thể giả lập thao tác đăng nhập. Vui lòng sử dụng tài khoản chung / tài khoản dành riêng cho bot nếu có thể.</p>
            </div>
        </div>

        {{-- Cổng Giảng viên --}}
        <div x-show="tab === 'lecturer-portal'" x-cloak class="space-y-4 p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-500/10">
                    <x-form-field-icon name="user-circle" tone="indigo" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Cổng Check-in Giảng viên</h3>
                    <p class="text-sm text-gray-500">Cấu hình đăng nhập Google cho trang công khai <strong>/lecturer-portal</strong> (TH ngoài trường).</p>
                </div>
            </div>

            <div class="rounded-xl border px-4 py-3 text-sm"
                :class="hasGoogleClientId() ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900'">
                <span x-text="hasGoogleClientId()
                    ? 'Đã có Google Client ID — giảng viên có thể đăng nhập Google trên cổng check-in.'
                    : 'Chưa cấu hình Google Client ID — cổng check-in sẽ báo lỗi cho giảng viên cho đến khi bạn lưu Client ID bên dưới.'"></span>
            </div>

            <div>
                <x-form-label icon="key" tone="indigo">Google Client ID (OAuth Web)</x-form-label>
                <input type="text" class="nttu-form-control w-full font-mono text-sm" x-model="localParams.googleClientId"
                    placeholder="123456789-xxxx.apps.googleusercontent.com">
                <p class="mt-1 text-xs text-gray-500">Lấy từ Google Cloud Console → mục <strong>Clients</strong> (ứng dụng Web). Chỉ cần Client ID, không cần Client Secret.</p>
            </div>

            <div>
                <x-form-label icon="mail" tone="blue">Miền email Google được phép</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.lecturerPortalEmailDomains"
                    placeholder="nttu.edu.vn,ntt.edu.vn,gmail.com">
                <p class="mt-1 text-xs text-gray-500">Phân tách bằng dấu phẩy. Email có trong <strong>Quản lý giảng viên</strong> luôn được chấp nhận dù miền khác.</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <a :href="lecturerPortalUrl" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-slate-50">
                    <x-form-field-icon name="eye" tone="indigo" class="h-4 w-4" />
                    Mở cổng check-in ↗
                </a>
                <button type="button" @click="verifyLecturerPortal()" :disabled="isVerifyingLecturerPortal"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-[var(--nttu-primary)] hover:bg-slate-50 disabled:opacity-50">
                    <x-form-field-icon name="refresh" tone="indigo" class="h-4 w-4" />
                    <span x-text="isVerifyingLecturerPortal ? 'Đang kiểm tra...' : 'Kiểm tra cấu hình'"></span>
                </button>
            </div>

            <div class="rounded-xl border border-indigo-100 bg-indigo-50/80 p-4 text-xs leading-relaxed text-indigo-900">
                <p class="mb-2 font-bold">Hướng dẫn tạo Client ID (Google đã đổi menu — 2025/2026)</p>
                <p class="mb-2">Google không còn dùng menu cũ <em>APIs &amp; Services → Credentials → Create Credentials</em> trên nhiều tài khoản. Dùng một trong các cách sau:</p>

                <p class="mb-1 font-semibold">Cách 1 — Link trực tiếp (nhanh nhất)</p>
                <ol class="mb-3 list-decimal space-y-1.5 pl-4">
                    <li>Mở <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener" class="font-medium underline">console.cloud.google.com/auth/clients</a> (trang <strong>Clients</strong>)</li>
                    <li>Chọn đúng <strong>Project</strong> ở thanh trên (nếu chưa có project → tạo project trước)</li>
                    <li>Nếu thấy <strong>Get started</strong> / <strong>Bắt đầu</strong> → làm bước đồng ý OAuth (Branding) rồi quay lại trang Clients</li>
                    <li>Bấm <strong>+ Create client</strong> (hoặc <strong>Tạo client</strong>)</li>
                    <li>Loại ứng dụng: <strong>Web application</strong> / <strong>Ứng dụng web</strong></li>
                    <li>Mục <strong>Authorized JavaScript origins</strong> / <strong>Nguồn gốc JavaScript được ủy quyền</strong> — thêm URL (không có dấu <code>/</code> cuối):
                        <code class="rounded bg-white/80 px-1">http://127.0.0.1:8000</code>,
                        <code class="rounded bg-white/80 px-1">http://localhost:8000</code>,
                        <code class="rounded bg-white/80 px-1">https://kiemtranoibo-ccks.ntt.edu.vn</code>
                    </li>
                    <li><strong>Authorized redirect URIs</strong>: để trống (cổng này không cần)</li>
                    <li>Bấm <strong>Create</strong> → copy <strong>Client ID</strong> (dạng <code>xxx.apps.googleusercontent.com</code>)</li>
                </ol>

                <p class="mb-1 font-semibold">Cách 2 — Tìm bằng ô search trên Console</p>
                <ol class="mb-3 list-decimal space-y-1 pl-4">
                    <li>Vào <a href="https://console.cloud.google.com/" target="_blank" rel="noopener" class="font-medium underline">console.cloud.google.com</a></li>
                    <li>Ở thanh tìm kiếm trên cùng, gõ: <strong>Google Auth Platform</strong> hoặc <strong>Clients</strong></li>
                    <li>Chọn kết quả <strong>Google Auth Platform → Clients</strong></li>
                </ol>

                <p class="mb-1 font-semibold">Cách 3 — Menu trái (nếu vẫn thấy giao diện cũ)</p>
                <ol class="list-decimal space-y-1 pl-4">
                    <li><strong>APIs &amp; Services</strong> → <strong>Credentials</strong></li>
                    <li><strong>+ Create Credentials</strong> → <strong>OAuth client ID</strong> → <strong>Web application</strong></li>
                </ol>

                <p class="mt-3 rounded-lg border border-indigo-200 bg-white/60 px-3 py-2 text-indigo-800">
                    Sau khi có Client ID: dán vào ô trên → <strong>Lưu tất cả thay đổi</strong> → bấm <strong>Mở cổng check-in ↗</strong> để thử.
                    Giá trị trong <code>.env</code> vẫn dùng được nếu chưa lưu ở đây.
                </p>
            </div>

            <div class="rounded-xl border border-red-200 bg-red-50/80 p-4 text-xs leading-relaxed text-red-900">
                <p class="mb-2 font-bold">Lỗi 「origin_mismatch」 / Error 400</p>
                <p class="mb-2">Google báo <em>“đăng ký mã nguồn JavaScript”</em> khi URL trên trình duyệt <strong>không khớp</strong> với <strong>Authorized JavaScript origins</strong>.</p>
                <ol class="list-decimal space-y-1 pl-4">
                    <li>Mở <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener" class="font-medium underline">Clients</a> → sửa OAuth client Web</li>
                    <li>Thêm <strong>đúng</strong> origin (xem dòng “Origin trang” trên cổng check-in), ví dụ:
                        <code class="rounded bg-white px-1">http://127.0.0.1:8000</code>,
                        <code class="rounded bg-white px-1">http://localhost:8000</code>,
                        <code class="rounded bg-white px-1">https://kiemtranoibo-ccks.ntt.edu.vn</code>
                    </li>
                    <li>Không thêm path (<code>/lecturer-portal</code>), không dấu <code>/</code> cuối</li>
                    <li>Save → đợi 1–2 phút → thử lại trên <strong>cùng URL</strong> đã khai báo</li>
                </ol>
                <p class="mt-2">Nếu app OAuth đang <strong>Testing</strong>, thêm <code>ngviphuc@gmail.com</code> vào Audience → Test users.</p>
            </div>
        </div>

        {{-- Email --}}
        <div x-show="tab === 'email'" x-cloak class="space-y-4 p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-500/10">
                    <x-form-field-icon name="mail" tone="blue" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Cấu hình SMTP Email</h3>
                    <p class="text-sm text-gray-500">Cài đặt để hệ thống có thể gửi thông báo qua Email khi có tin nhắn mới.</p>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <x-form-label icon="tag" tone="blue">SMTP Host</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.smtpHost" placeholder="smtp.gmail.com">
                </div>
                <div>
                    <x-form-label icon="hash" tone="indigo">SMTP Port</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.smtpPort" placeholder="587">
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <x-form-label icon="mail" tone="blue">Email đăng nhập (Username)</x-form-label>
                    <input type="email" class="nttu-form-control w-full" x-model="localParams.smtpUser">
                </div>
                <div>
                    <x-form-label icon="lock" tone="orange">Mật khẩu ứng dụng (App Password)</x-form-label>
                    <input type="password" class="nttu-form-control w-full" x-model="localParams.smtpPass">
                </div>
            </div>
            <div>
                <x-form-label icon="user" tone="primary">Tên người gửi hiển thị</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.smtpFromName" placeholder="Phòng Kiểm tra nội bộ">
            </div>
            <div>
                <button type="button" @click="testEmail()" :disabled="isTestingEmail"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-[var(--nttu-primary)] hover:bg-slate-50 disabled:opacity-50">
                    <x-form-field-icon name="send" tone="blue" class="h-4 w-4" />
                    <span x-text="isTestingEmail ? 'Đang gửi...' : 'Gửi thử Email kiểm tra kết nối'"></span>
                </button>
            </div>
            <div class="rounded-xl border border-blue-100 bg-blue-50/80 p-4 text-xs leading-relaxed text-blue-800">
                <p class="mb-1 font-bold">Hướng dẫn</p>
                <ul class="list-disc space-y-1 pl-4">
                    <li>Nếu dùng Gmail, hãy bật 2FA và tạo Mật khẩu ứng dụng (App Password).</li>
                    <li>Host thường là <strong>smtp.gmail.com</strong> và Port là <strong>587</strong>.</li>
                    <li>Hệ thống dùng SMTP này khi gửi <strong>tin nhắn nội bộ</strong> và email <strong>Quên mật khẩu</strong> trên trang đăng nhập.</li>
                </ul>
            </div>
        </div>

        {{-- AI --}}
        <div x-show="tab === 'ai'" x-cloak class="space-y-4 p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-purple-500/10">
                    <x-form-field-icon name="sparkles" tone="purple" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Cấu hình Trí tuệ nhân tạo (AI)</h3>
                    <p class="text-sm text-gray-500">Thiết lập các tham số cho trợ lý AI và các chức năng tự động hóa.</p>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <x-form-label icon="tag" tone="purple">Nhà cung cấp AI</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.aiProvider" placeholder="google, openai...">
                </div>
                <div>
                    <x-form-label icon="tag" tone="indigo">Model Name</x-form-label>
                    <select class="nttu-form-control w-full" x-model="localParams.aiModel">
                        <template x-for="opt in aiModelOptions" :key="opt.value">
                            <option :value="opt.value" x-text="opt.label"></option>
                        </template>
                    </select>
                </div>
            </div>
            <div>
                <x-form-label icon="key" tone="amber">AI API Key</x-form-label>
                <input type="password" class="nttu-form-control w-full" x-model="localParams.aiApiKey" placeholder="Dán API Key của bạn vào đây">
            </div>
            <div>
                <x-form-label icon="note" tone="teal">System Prompt (Chỉ dẫn hệ thống)</x-form-label>
                <textarea rows="5" class="nttu-form-control w-full" x-model="localParams.aiSystemPrompt"
                    placeholder="Mô tả cách AI nên cư xử và trả lời..."></textarea>
            </div>
            <div class="flex justify-end">
                <button type="button" @click="verifyAi()" :disabled="isVerifyingAi"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-[var(--nttu-primary)] hover:bg-slate-50 disabled:opacity-50">
                    <x-form-field-icon name="refresh" tone="purple" class="h-4 w-4" />
                    <span x-text="isVerifyingAi ? 'Đang kiểm tra...' : 'Kiểm tra kết nối AI'"></span>
                </button>
            </div>
            <div class="rounded-xl border border-purple-100 bg-purple-50/80 p-4 text-xs leading-relaxed text-purple-800">
                <p class="mb-1 font-bold">Lưu ý</p>
                <p>Các thông số này sẽ được sử dụng cho trợ lý AI hỗ trợ phân tích báo cáo và trả lời câu hỏi nghiệp vụ kiểm tra nội bộ. Hãy cẩn thận khi thay đổi System Prompt vì nó ảnh hưởng trực tiếp đến chất lượng câu trả lời.</p>
            </div>
        </div>

        {{-- Minh chứng --}}
        <div x-show="tab === 'evidence'" x-cloak class="space-y-4 p-6">
            <div class="flex items-center gap-4">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-500/10">
                    <x-form-field-icon name="camera" tone="amber" class="h-5 w-5" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Minh chứng Báo cáo kết thúc ca trực</h3>
                    <p class="text-sm text-gray-500">Cấu hình nơi lưu trữ file và dữ liệu báo cáo minh chứng.</p>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <x-form-label icon="mail" tone="teal">Service Account Email</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.evidenceServiceAccountEmail"
                        placeholder="minh-chung@project-id.iam.gserviceaccount.com">
                </div>
                <div>
                    <x-form-label icon="lock" tone="orange">Private Key</x-form-label>
                    <textarea rows="4" class="nttu-form-control w-full font-mono text-xs" x-model="localParams.evidencePrivateKey"
                        placeholder="-----BEGIN PRIVATE KEY-----"></textarea>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <x-form-label icon="tag" tone="amber">Google Sheet ID (Lưu dữ liệu báo cáo)</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.feedbackSheetId" placeholder="1lneRw5i8mq651ezFpjIquKevK-aR6J4WPRgMCPo2vNA">
                </div>
                <div>
                    <x-form-label icon="file-text" tone="blue">Tên Tab trong Sheet</x-form-label>
                    <input type="text" class="nttu-form-control w-full" x-model="localParams.feedbackTabName" placeholder="Biểu mẫu 1">
                </div>
            </div>
            <hr class="border-slate-200">
            <div>
                <x-form-label icon="folder" tone="pink">Google Drive Folder ID (Lưu ảnh minh chứng)</x-form-label>
                <input type="text" class="nttu-form-control w-full" x-model="localParams.googleDriveFolderId" placeholder="1Xjw3fA-iu4ipVWv-GhrOBq5F8YlQ42iG">
                <p class="mt-1 text-xs italic text-gray-500">* Mở thư mục trên Drive, ID là chuỗi ký tự cuối cùng trên thanh địa chỉ URL. Tất cả ảnh minh chứng tải lên sẽ được lưu vào đây.</p>
            </div>
            <div class="flex justify-end">
                <button type="button" @click="verifyEvidence()" :disabled="isVerifyingEvidence"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-[var(--nttu-primary)] hover:bg-slate-50 disabled:opacity-50">
                    <x-form-field-icon name="refresh" tone="amber" class="h-4 w-4" />
                    <span x-text="isVerifyingEvidence ? 'Đang kiểm tra...' : 'Kiểm tra kết nối Minh chứng'"></span>
                </button>
            </div>
            <div class="rounded-xl border border-amber-100 bg-amber-50/80 p-4 text-xs leading-relaxed text-amber-900">
                <p class="mb-1 font-bold">Hướng dẫn cấu hình</p>
                <ul class="list-disc space-y-1 pl-4">
                    <li>Dùng tài khoản Service Account riêng để tách biệt với hệ thống AI nếu cần.</li>
                    <li>Đảm bảo đã chia sẻ quyền <strong>Editor</strong> cho Service Account trên cả tệp Sheet và Thư mục Drive này.</li>
                </ul>
            </div>
        </div>

        {{-- Tự động hóa --}}
        <div x-show="tab === 'automation'" x-cloak class="space-y-6 p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-4">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-teal-500/10">
                        <x-form-field-icon name="activity" tone="teal" class="h-5 w-5" />
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">Trung tâm Tự động hóa</h3>
                        <p class="mt-0.5 text-sm text-gray-500">Bật/tắt độc lập từng tác vụ, tùy chỉnh khung giờ, ngưỡng cảnh báo và thời gian lưu giữ. Mọi chức năng thủ công vẫn hoạt động bình thường.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" x-show="canEdit" @click="resetAutomationDefaults()"
                        class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-slate-50">
                        Khôi phục mặc định
                    </button>
                    <label class="inline-flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-2.5 shadow-sm transition"
                        :class="isAutoEnabled('autoMasterEnabled') ? 'border-teal-300 bg-teal-50 text-teal-900' : 'border-slate-200 bg-slate-50 text-gray-700'">
                        <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500"
                            :checked="isAutoEnabled('autoMasterEnabled')"
                            @change="toggleAutoParam('autoMasterEnabled')">
                        <span class="text-sm font-bold" x-text="isAutoEnabled('autoMasterEnabled') ? 'Đang BẬT tự động hóa tổng' : 'Đang TẮT tự động hóa tổng'"></span>
                    </label>
                </div>
            </div>

            {{-- Thiết lập chung & Cron Hosting --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-teal-600 text-xs font-bold text-white">0</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Thiết lập chung & Kích hoạt Cron trên Hosting</h4>
                        <p class="text-xs text-gray-500">Cấu hình kênh nhận thông báo, người nhận mặc định, giới hạn mỗi lượt chạy và URL Cron.</p>
                    </div>
                </div>
                <div class="space-y-4 p-5">
                    <div class="grid gap-4 md:grid-cols-3">
                        <div>
                            <x-form-label icon="mail" tone="blue">Kênh gửi thông báo / báo cáo</x-form-label>
                            <select class="nttu-form-control w-full" x-model="localParams.autoNotifyChannel">
                                <option value="both">Cả Tin nhắn nội bộ & Email SMTP</option>
                                <option value="internal">Chỉ Tin nhắn nội bộ</option>
                                <option value="email">Chỉ Email SMTP</option>
                            </select>
                        </div>
                        <div>
                            <x-form-label icon="users" tone="indigo">Email nhận thông báo (phân cách dấu phẩy)</x-form-label>
                            <input type="text" class="nttu-form-control w-full" x-model="localParams.autoNotifyEmails"
                                placeholder="Để trống sẽ dùng Email Quản trị viên">
                        </div>
                        <div>
                            <x-form-label icon="activity" tone="orange">Số dòng tối đa mỗi lượt quét (Batch)</x-form-label>
                            <input type="number" min="5" max="100" step="1" class="nttu-form-control w-full" x-model="localParams.autoBatchLimit">
                            <p class="mt-1 text-[11px] text-gray-500">Khuyến nghị 20–30 dòng trên shared hosting.</p>
                        </div>
                    </div>
                    <div class="rounded-lg border border-teal-200 bg-teal-50/60 p-3.5 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-teal-900">Đường dẫn Cron bảo mật (gọi mỗi 5 phút từ cPanel / Hosting Cron Jobs)</span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="copyAutomationText(automationCronUrl, 'URL Cron')"
                                    class="rounded border border-teal-300 bg-white px-2.5 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50">
                                    Sao chép URL
                                </button>
                                <button type="button" @click="copyAutomationText(`*/5 * * * * curl -s -k &quot;${automationCronUrl}&quot; >/dev/null 2>&1`, 'lệnh Cron cPanel')"
                                    class="rounded border border-teal-300 bg-white px-2.5 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50">
                                    Sao chép lệnh Cron
                                </button>
                                <button type="button" x-show="canEdit" @click="regenerateAutomationToken()" :disabled="isRegeneratingToken"
                                    class="rounded border border-amber-300 bg-white px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 disabled:opacity-50">
                                    <span x-text="isRegeneratingToken ? 'Đang đổi...' : 'Đổi Token'"></span>
                                </button>
                            </div>
                        </div>
                        <input type="text" readonly :value="automationCronUrl" class="w-full rounded border border-teal-200 bg-white px-2.5 py-1.5 font-mono text-xs text-gray-700">
                    </div>
                </div>
            </section>

            {{-- Nhóm 1: Giám sát lịch học & dữ liệu --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-blue-50/70 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">1</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Nhóm 1 — Giám sát lịch học & lấy dữ liệu tự động</h4>
                        <p class="text-xs text-gray-500">Tự động lấy link Google Meet hàng loạt, đồng bộ chấm công SVTX và cảnh báo check-in bất thường.</p>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    {{-- 1.1 Meet links --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-blue-600" :checked="isAutoEnabled('autoMeetEnabled')" @change="toggleAutoParam('autoMeetEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Tự động lấy link Google Meet hàng loạt (Online & Sinh hoạt)</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Quét các lớp thiếu link trong ngày qua SVTX (lớp TX) và LCMS Moodle.</p>
                            <template x-if="automationStatuses.meet_links">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.meet_links.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.meet_links.ran_at"></strong>: <span x-text="automationStatuses.meet_links.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Giờ chạy:</label>
                            <input type="text" class="nttu-form-control w-24 text-xs" x-model="localParams.autoMeetTime" placeholder="06:30">
                            <button type="button" @click="runAutomationTask('meet_links')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'meet_links' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 1.2 SVTX audit --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-blue-600" :checked="isAutoEnabled('autoSvtxEnabled')" @change="toggleAutoParam('autoSvtxEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Tự động đồng bộ chấm công SVTX (lớp TX)</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Lấy kết quả Đạt / Chi tiết thiếu sót từ svtx.ntt.edu.vn vào cột Chi tiết việc phát sinh.</p>
                            <label class="inline-flex items-center gap-1.5 pl-6 text-xs text-gray-600 cursor-pointer">
                                <input type="checkbox" class="h-3.5 w-3.5 rounded border-gray-300 text-blue-600" :checked="isAutoEnabled('autoSvtxOverwrite')" @change="toggleAutoParam('autoSvtxOverwrite')">
                                <span>Cho phép ghi đè nếu ô Chi tiết việc phát sinh đã có dữ liệu</span>
                            </label>
                            <template x-if="automationStatuses.svtx_audit">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.svtx_audit.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.svtx_audit.ran_at"></strong>: <span x-text="automationStatuses.svtx_audit.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Các giờ chạy:</label>
                            <input type="text" class="nttu-form-control w-40 text-xs" x-model="localParams.autoSvtxTimes" placeholder="11:30,17:15,21:30">
                            <button type="button" @click="runAutomationTask('svtx_audit')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'svtx_audit' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 1.3 Check-in alerts --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-blue-600" :checked="isAutoEnabled('autoCheckinAlertEnabled')" @change="toggleAutoParam('autoCheckinAlertEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Đối soát & cảnh báo Check-in Online / Thực hành ngoài</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Quét mỗi 15 phút (07:00–21:30) phát hiện check-in trễ, sai GPS hoặc cảnh báo khuôn mặt.</p>
                            <template x-if="automationStatuses.checkin_alerts">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.checkin_alerts.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.checkin_alerts.ran_at"></strong>: <span x-text="automationStatuses.checkin_alerts.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Trễ (phút):</label>
                            <input type="number" min="5" max="120" class="nttu-form-control w-20 text-xs" x-model="localParams.autoCheckinDelayMinutes">
                            <button type="button" @click="runAutomationTask('checkin_alerts')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'checkin_alerts' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Nhóm 2: Báo cáo & Google Sheet --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-emerald-50/70 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">2</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Nhóm 2 — Báo cáo & đồng bộ Google Sheet tự động</h4>
                        <p class="text-xs text-gray-500">Tổng hợp báo cáo cuối ngày và tự động đẩy dòng ghi nhận phát sinh lên Google Sheet.</p>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    {{-- 2.4 Daily report --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-emerald-600" :checked="isAutoEnabled('autoDailyReportEnabled')" @change="toggleAutoParam('autoDailyReportEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Tự động tổng hợp & gửi Báo cáo ngày</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Gửi tóm tắt tổng lớp, đã/chưa ghi nhận, sự cố nổi bật và vi phạm sinh viên trong ngày.</p>
                            <template x-if="automationStatuses.daily_report">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.daily_report.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.daily_report.ran_at"></strong>: <span x-text="automationStatuses.daily_report.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Giờ gửi:</label>
                            <input type="text" class="nttu-form-control w-24 text-xs" x-model="localParams.autoDailyReportTime" placeholder="17:30">
                            <button type="button" @click="runAutomationTask('daily_report')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'daily_report' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 2.5 Sheet sync --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-emerald-600" :checked="isAutoEnabled('autoSheetSyncEnabled')" @change="toggleAutoParam('autoSheetSyncEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Tự động đẩy dữ liệu lên Google Sheet</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Đồng bộ các tab (mặc định: <code>online,in-person,exam,external-practice</code>), chống đẩy trùng.</p>
                            <div class="pl-6 pt-1 max-w-md">
                                <input type="text" class="nttu-form-control w-full text-xs" x-model="localParams.autoSheetSyncTabs" placeholder="online,in-person,exam,external-practice">
                            </div>
                            <template x-if="automationStatuses.sheet_sync">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.sheet_sync.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.sheet_sync.ran_at"></strong>: <span x-text="automationStatuses.sheet_sync.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Giờ chạy:</label>
                            <input type="text" class="nttu-form-control w-24 text-xs" x-model="localParams.autoSheetSyncTime" placeholder="21:45">
                            <button type="button" @click="runAutomationTask('sheet_sync')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'sheet_sync' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Nhóm 3: Nhắc việc & Cảnh báo chủ động --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-amber-50/70 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-600 text-xs font-bold text-white">3</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Nhóm 3 — Nhắc việc & cảnh báo chủ động</h4>
                        <p class="text-xs text-gray-500">Nhắc lớp chưa ghi nhận trước hết ca, cảnh báo hồ sơ quá hạn và phát hiện tái phạm trong tháng.</p>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    {{-- 3.6 Shift reminder --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-amber-600" :checked="isAutoEnabled('autoShiftRemindEnabled')" @change="toggleAutoParam('autoShiftRemindEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Nhắc lớp chưa ghi nhận trước khi hết ca</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Thống kê nhanh số lớp chưa ghi nhận theo từng khu vực/dãy và gửi nhắc việc.</p>
                            <template x-if="automationStatuses.shift_reminder">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.shift_reminder.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.shift_reminder.ran_at"></strong>: <span x-text="automationStatuses.shift_reminder.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Các giờ nhắc:</label>
                            <input type="text" class="nttu-form-control w-40 text-xs" x-model="localParams.autoShiftRemindTimes" placeholder="11:00,16:45,20:45">
                            <button type="button" @click="runAutomationTask('shift_reminder')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'shift_reminder' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 3.7 Overdue alerts --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-amber-600" :checked="isAutoEnabled('autoOverdueAlertEnabled')" @change="toggleAutoParam('autoOverdueAlertEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Cảnh báo quá hạn Yêu cầu dịch vụ & Đơn kiến nghị</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Nhắc các hồ sơ tiếp nhận quá số ngày quy định nhưng chưa hoàn tất xử lý.</p>
                            <template x-if="automationStatuses.overdue_alerts">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.overdue_alerts.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.overdue_alerts.ran_at"></strong>: <span x-text="automationStatuses.overdue_alerts.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Quá (ngày):</label>
                            <input type="number" min="1" max="60" class="nttu-form-control w-16 text-xs" x-model="localParams.autoOverdueDays">
                            <label class="text-xs text-gray-600">Giờ:</label>
                            <input type="text" class="nttu-form-control w-20 text-xs" x-model="localParams.autoOverdueAlertTime" placeholder="08:30">
                            <button type="button" @click="runAutomationTask('overdue_alerts')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'overdue_alerts' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 3.8 Repeat alerts --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-amber-600" :checked="isAutoEnabled('autoRepeatAlertEnabled')" @change="toggleAutoParam('autoRepeatAlertEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Cảnh báo tái phạm & sự cố lặp lại trong tháng</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Tổng hợp sinh viên vi phạm hoặc giảng viên/lớp phát sinh sự cố từ ngưỡng lần trở lên.</p>
                            <template x-if="automationStatuses.repeat_alerts">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.repeat_alerts.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.repeat_alerts.ran_at"></strong>: <span x-text="automationStatuses.repeat_alerts.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Từ (lần):</label>
                            <input type="number" min="2" max="20" class="nttu-form-control w-16 text-xs" x-model="localParams.autoRepeatThreshold">
                            <label class="text-xs text-gray-600">Giờ:</label>
                            <input type="text" class="nttu-form-control w-20 text-xs" x-model="localParams.autoRepeatAlertTime" placeholder="08:00">
                            <button type="button" @click="runAutomationTask('repeat_alerts')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'repeat_alerts' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Nhóm 4: Vận hành & Bảo trì hệ thống --}}
            <section class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-purple-50/70 px-5 py-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-purple-600 text-xs font-bold text-white">4</span>
                    <div>
                        <h4 class="text-sm font-bold text-gray-900">Nhóm 4 — Vận hành & bảo trì hệ thống tự động</h4>
                        <p class="text-xs text-gray-500">Sao lưu CSDL hàng đêm, kiểm tra sức khỏe kết nối và dọn dẹp file tạm / log cũ.</p>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    {{-- 4.9 Nightly backup --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-purple-600" :checked="isAutoEnabled('autoBackupEnabled')" @change="toggleAutoParam('autoBackupEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Sao lưu CSDL tự động hàng đêm & dọn bản tự động cũ</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Tạo file ZIP lưu vào trang Sao lưu & Khôi phục; chỉ tự xóa bản có đuôi <code>-auto.zip</code> quá hạn.</p>
                            <template x-if="automationStatuses.nightly_backup">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.nightly_backup.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.nightly_backup.ran_at"></strong>: <span x-text="automationStatuses.nightly_backup.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Giữ (ngày):</label>
                            <input type="number" min="1" max="365" class="nttu-form-control w-16 text-xs" x-model="localParams.autoBackupRetentionDays">
                            <label class="text-xs text-gray-600">Giờ:</label>
                            <input type="text" class="nttu-form-control w-20 text-xs" x-model="localParams.autoBackupTime" placeholder="02:00">
                            <button type="button" @click="runAutomationTask('nightly_backup')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-purple-200 bg-purple-50 px-3 py-1.5 text-xs font-semibold text-purple-700 hover:bg-purple-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'nightly_backup' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 4.10 Health check --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-purple-600" :checked="isAutoEnabled('autoHealthCheckEnabled')" @change="toggleAutoParam('autoHealthCheckEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Tự kiểm tra sức khỏe kết nối mỗi sáng</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Kiểm tra Google Sheet, SVTX, AI; chỉ gửi cảnh báo cho Admin khi phát hiện lỗi.</p>
                            <template x-if="automationStatuses.health_check">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.health_check.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.health_check.ran_at"></strong>: <span x-text="automationStatuses.health_check.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Giờ kiểm tra:</label>
                            <input type="text" class="nttu-form-control w-24 text-xs" x-model="localParams.autoHealthCheckTime" placeholder="07:00">
                            <button type="button" @click="runAutomationTask('health_check')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-purple-200 bg-purple-50 px-3 py-1.5 text-xs font-semibold text-purple-700 hover:bg-purple-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'health_check' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                    {{-- 4.11 Cleanup --}}
                    <div class="p-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1 flex-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-purple-600" :checked="isAutoEnabled('autoCleanupEnabled')" @change="toggleAutoParam('autoCleanupEnabled')">
                                <span class="font-semibold text-sm text-gray-900">Tự động dọn file tạm & nhật ký hoạt động cũ</span>
                            </label>
                            <p class="text-xs text-gray-500 pl-6">Xóa file tạm import quá 2 ngày và dọn bảng nhật ký hoạt động vượt quá số ngày lưu trữ.</p>
                            <template x-if="automationStatuses.cleanup">
                                <p class="pl-6 text-[11px]" :class="automationStatuses.cleanup.ok ? 'text-emerald-700' : 'text-red-600'">
                                    <strong x-text="automationStatuses.cleanup.ran_at"></strong>: <span x-text="automationStatuses.cleanup.summary"></span>
                                </p>
                            </template>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pl-6 lg:pl-0">
                            <label class="text-xs text-gray-600">Giữ log (ngày):</label>
                            <input type="number" min="30" max="1095" class="nttu-form-control w-20 text-xs" x-model="localParams.autoLogRetentionDays">
                            <label class="text-xs text-gray-600">Giờ:</label>
                            <input type="text" class="nttu-form-control w-20 text-xs" x-model="localParams.autoCleanupTime" placeholder="03:00">
                            <button type="button" @click="runAutomationTask('cleanup')" :disabled="runningAutomationTask !== null"
                                class="rounded-md border border-purple-200 bg-purple-50 px-3 py-1.5 text-xs font-semibold text-purple-700 hover:bg-purple-100 disabled:opacity-50">
                                <span x-text="runningAutomationTask === 'cleanup' ? 'Đang chạy...' : 'Chạy ngay'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        {{-- Tiết học --}}
        <div x-show="tab === 'periods'" x-cloak class="space-y-6 p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-4">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-cyan-500/10">
                        <x-form-field-icon name="clock" tone="cyan" class="h-5 w-5" />
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">Khung giờ Tiết học (Ca 1, Ca 2, Ca 3)</h3>
                        <p class="mt-0.5 text-sm text-gray-500">Dùng để tự động tính thời điểm bắt đầu lớp học cho tính năng nhắc kiểm tra lớp chưa đến giờ.</p>
                    </div>
                </div>
                <button type="button" x-show="canEdit" @click="resetPeriodTimeDefaults()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-semibold text-cyan-800 hover:bg-cyan-100">
                    <x-form-field-icon name="undo" tone="cyan" class="h-4 w-4" />
                    Khôi phục chuẩn NTTU
                </button>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                @foreach ([
                    ['title' => 'Ca 1 (Sáng · Tiết 1 - 6)', 'badge' => 'bg-sky-50 text-sky-700 border-sky-200', 'periods' => ['1', '2', '3', '4', '5', '6'], 'breakAfter' => '3'],
                    ['title' => 'Ca 2 (Chiều · Tiết 7 - 12)', 'badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'periods' => ['7', '8', '9', '10', '11', '12'], 'breakAfter' => '9'],
                    ['title' => 'Ca 3 (Tối · Tiết 13 - 17)', 'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200', 'periods' => ['13', '14', '15', '16', '17'], 'breakAfter' => '14'],
                ] as $shiftGroup)
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div class="border-b px-4 py-2.5 text-xs font-bold uppercase tracking-wide {{ $shiftGroup['badge'] }}">
                            {{ $shiftGroup['title'] }}
                        </div>
                        <div class="divide-y divide-slate-100 p-3 space-y-2">
                            @foreach ($shiftGroup['periods'] as $pNum)
                                <div class="flex items-center justify-between gap-2 pt-2 first:pt-0">
                                    <span class="w-16 shrink-0 text-xs font-bold text-slate-700">Tiết {{ $pNum }}</span>
                                    <div class="flex items-center gap-1.5 flex-1 justify-end">
                                        <input type="time" class="nttu-form-control h-8 w-28 text-xs px-2"
                                            :value="getPeriodTime('{{ $pNum }}', 'start')"
                                            @change="setPeriodTime('{{ $pNum }}', 'start', $event.target.value)"
                                            :disabled="!canEdit">
                                        <span class="text-xs text-slate-400">–</span>
                                        <input type="time" class="nttu-form-control h-8 w-28 text-xs px-2"
                                            :value="getPeriodTime('{{ $pNum }}', 'end')"
                                            @change="setPeriodTime('{{ $pNum }}', 'end', $event.target.value)"
                                            :disabled="!canEdit">
                                    </div>
                                </div>
                                @if ($pNum === $shiftGroup['breakAfter'])
                                    <div class="pt-2 text-center text-[11px] font-medium italic text-indigo-500">
                                        Nghỉ giải lao 10 phút
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex flex-col justify-end gap-2 border-t bg-slate-50/50 px-4 py-4 sm:flex-row md:px-6">
            <button type="button" x-show="canEdit" x-cloak @click="undo()" :disabled="!isChanged"
                class="inline-flex items-center gap-2 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-slate-50 disabled:opacity-40">
                <x-form-field-icon name="undo" tone="blue" class="h-4 w-4" />
                Hoàn tác
            </button>
            <button type="button" x-show="canEdit" x-cloak @click="save()" :disabled="!isChanged || isSaving"
                class="inline-flex items-center gap-2 rounded-md bg-[var(--nttu-table-head)] px-6 py-2 text-sm font-medium text-white hover:opacity-90 disabled:opacity-50">
                <x-form-field-icon name="save" tone="green" class="h-4 w-4 text-white" />
                <span x-text="isSaving ? 'Đang lưu...' : 'Lưu tất cả thay đổi'"></span>
            </button>
        </div>
    </div>
</div>
