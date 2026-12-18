<!DOCTYPE html>

@php
    $pageTitleKey = 'Công cụ Kiểm soát';
    if (View::hasSection('title')) {
        $pageTitleKey = trim(strip_tags(View::yieldContent('title')));
    } elseif (View::hasSection('page-section')) {
        $pageTitleKey = trim(strip_tags(View::yieldContent('page-section')));
    }
@endphp
<html lang="vi" data-page-title-key="{{ $pageTitleKey }}">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <meta name="ckeditor-upload-url" content="{{ \Illuminate\Support\Facades\Route::has('ckeditor.upload') ? route('ckeditor.upload') : url('/tools/ckeditor/upload') }}">

    <title>
        @hasSection('title')
            @yield('title')
        @elseif (View::hasSection('page-section'))
            @yield('page-section')
        @else
            {{ $headerTitleText ?? 'Công cụ Kiểm soát' }}
        @endif
    </title>

    <script>
        try {
            if (window.innerWidth < 768) {
                document.documentElement.dataset.sidebar = 'collapsed';
            } else {
                document.documentElement.dataset.sidebar = 'expanded';
            }
        } catch (e) {}
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

</head>

<body class="font-sans antialiased text-gray-900">
    <div class="flex h-screen overflow-hidden" x-data="nttuShell(@js($sidebarInitialMenu ?? null))">
        <div
            x-show="sidebarOpen"
            x-cloak
            class="fixed inset-0 z-30 bg-black/50 md:hidden"
            @click="sidebarOpen = false"
        ></div>
        <x-nttu-sidebar />

        <div class="flex min-w-0 flex-1 flex-col overflow-hidden w-full max-w-full">

            <x-nttu-header />

            <main class="flex-1 overflow-y-auto overflow-x-hidden min-w-0 w-full max-w-full bg-[var(--nttu-bg)] p-3 sm:p-4 md:p-6">

                @php
                    use App\Support\PageHeading;

                    $pageSectionLabel = View::hasSection('page-section')
                        ? trim(strip_tags(View::yieldContent('page-section')))
                        : '';
                    $pageTitleLabel = View::hasSection('page-title')
                        ? trim(strip_tags(View::yieldContent('page-title')))
                        : '';
                    $pageTitleIsSubtitle = PageHeading::isSubtitle($pageTitleLabel);
                    $showPageTitleHeading = $pageTitleLabel !== '' && ! $pageTitleIsSubtitle;
                    $mainHeadingLabel = $showPageTitleHeading ? $pageTitleLabel : $pageSectionLabel;
                @endphp

                @if ($mainHeadingLabel !== '' && ! View::hasSection('hide-page-heading'))
                    @php
                        $explicitDescription = View::hasSection('page-description')
                            ? trim(strip_tags(View::yieldContent('page-description')))
                            : '';
                        $resolvedDescription = $explicitDescription !== ''
                            ? $explicitDescription
                            : ($pageTitleIsSubtitle ? $pageTitleLabel : PageHeading::defaultDescription($mainHeadingLabel));
                    @endphp
                    <div class="mb-4">
                        <div class="flex items-center gap-3">
                            <x-nttu-page-heading-icon :label="$mainHeadingLabel" />
                            <div>
                                <h1 class="text-2xl font-bold tracking-tight text-gray-900 page-section-title">{{ $mainHeadingLabel }}</h1>
                                @if ($resolvedDescription !== '')
                                    <p class="mt-1 text-sm text-gray-500 i18n-auto">{{ $resolvedDescription }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @elseif ($pageTitleIsSubtitle)
                    <div class="mb-4 mt-0.5 text-sm text-gray-500 i18n-auto">{{ $pageTitleLabel }}</div>
                @endif

                @if (session('success'))

                    <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">

                        {{ session('success') }}

                    </div>

                @endif

                @if (session('error'))

                    <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">

                        {{ session('error') }}

                    </div>

                @endif

                @yield('content')

            </main>

            <footer class="flex h-[55px] shrink-0 items-center justify-center border-t bg-white px-4 text-center text-[10px] text-gray-500 md:text-xs">
                <span class="nttu-footer-text" data-i18n="Bản quyền © 2026 thuộc về Đại học Nguyễn Tất Thành - Phòng Kiểm tra Nội bộ. All rights reserved.">Bản quyền © 2026 thuộc về Đại học Nguyễn Tất Thành - Phòng Kiểm tra Nội bộ. All rights reserved.</span>
            </footer>

        </div>

    </div>

    @auth
    <x-schedule-reminder-popup />
    <script>
        (function () {
            const KEY = 'nttu_web_cron_last_ping';
            const INTERVAL = 5 * 60 * 1000;
            function pingWebCron() {
                if (document.visibilityState === 'hidden') return;
                const last = parseInt(localStorage.getItem(KEY) || '0', 10);
                const now = Date.now();
                if (now - last < INTERVAL) return;
                localStorage.setItem(KEY, String(now));
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                fetch('/automation/web-cron', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                }).catch(() => {});
            }
            setTimeout(pingWebCron, 6000);
            setInterval(pingWebCron, INTERVAL);
        })();

        // Heartbeat giữ trạng thái "Đang online" liên tục chừng nào chưa đăng xuất và chưa tắt trình duyệt
        // (vẫn chạy ngay cả khi chuyển sang tab khác hoặc thu nhỏ cửa sổ)
        (function () {
            const HB_KEY = 'nttu_presence_last_ping';
            const HB_INTERVAL = 2 * 60 * 1000;
            const HB_MIN_GAP = 90 * 1000;
            function sendPresenceHeartbeat(force = false) {
                const last = parseInt(localStorage.getItem(HB_KEY) || '0', 10);
                const now = Date.now();
                if (!force && now - last < HB_MIN_GAP) return;
                localStorage.setItem(HB_KEY, String(now));
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                fetch('/presence/heartbeat', {
                    method: 'POST',
                    credentials: 'same-origin',
                    keepalive: true,
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                }).catch(() => {});
            }
            setInterval(() => sendPresenceHeartbeat(false), HB_INTERVAL);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    sendPresenceHeartbeat(false);
                }
            });
            window.addEventListener('focus', () => sendPresenceHeartbeat(false));
        })();
    </script>
    @endauth

</body>

</html>

