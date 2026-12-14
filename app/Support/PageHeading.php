<?php

namespace App\Support;

class PageHeading
{
    /** @return array{icon: string, tone: string} */
    public static function icon(?string $label): array
    {
        $label = trim(strip_tags((string) $label));
        $icons = config('nttu.page_heading_icons', []);
        $default = $icons['_default'] ?? ['icon' => 'layout', 'tone' => 'primary'];

        if ($label === '') {
            return $default;
        }

        if (isset($icons[$label])) {
            return $icons[$label];
        }

        foreach ($icons as $key => $meta) {
            if ($key === '_default') {
                continue;
            }

            $isPrefixKey = str_ends_with($key, ':') || str_ends_with($key, ' ');
            if (! $isPrefixKey) {
                continue;
            }

            if (str_starts_with($label, $key)) {
                return $meta;
            }
        }

        return $default;
    }

    public static function isSubtitle(?string $label): bool
    {
        $label = trim(strip_tags((string) $label));

        if ($label === '') {
            return false;
        }

        return str_contains($label, 'Chào mừng')
            || str_contains($label, 'Quản lý thông tin định danh')
            || mb_strlen($label) > 72;
    }

    public static function defaultDescription(?string $label): string
    {
        $label = trim(strip_tags((string) $label));
        if ($label === '') {
            return '';
        }

        $map = [
            // Báo cáo thống kê
            'Thống kê việc KPH' => 'Tổng hợp, lọc và xuất báo cáo các việc không phù hợp phát sinh theo thời gian và đơn vị.',
            'Báo cáo cuối ngày' => 'Tổng hợp nhanh kết quả giám sát trong ngày, xuất Excel, đẩy Google Sheet và ký số báo cáo.',
            'Người tốt việc tốt' => 'Thống kê gương người tốt việc tốt, nhặt được của rơi trả người đánh mất và xuất thư cảm ơn.',
            'Thống kê biên bản' => 'Tổng hợp và tra cứu số liệu các biên bản ghi nhận sự việc đã lập.',
            'Báo cáo Tiếp nhận đơn thư' => 'Thống kê tình hình tiếp nhận, phân loại và xử lý đơn kiến nghị, phản ánh.',
            'Báo cáo Tiếp nhận yêu cầu' => 'Thống kê tiến độ tiếp nhận và giải quyết các yêu cầu dịch vụ của sinh viên, giảng viên.',
            'Báo cáo Sinh viên vi phạm' => 'Thống kê số lượt vi phạm nội quy của sinh viên theo khoa, lớp, khu vực và loại vi phạm.',
            // Giám sát & Công vụ
            'Lớp học trực tiếp' => 'Theo dõi, ghi nhận tình hình giảng dạy trực tiếp tại phòng học và tra cứu phòng trống.',
            'Lớp học trực tuyến' => 'Theo dõi lớp học trực tuyến, lấy link Google Meet và đồng bộ chấm công SVTX.',
            'Lịch thi' => 'Giám sát phòng thi, cán bộ coi thi và ghi nhận phát sinh trong kỳ thi.',
            'Lịch thực hành ngoài' => 'Theo dõi lịch thực hành ngoài trường và ghi nhận kiểm tra thực tế.',
            'Lịch sinh hoạt chủ nhiệm' => 'Theo dõi lịch sinh hoạt chủ nhiệm, lấy link Meet và ghi nhận tham gia.',
            'Vi phạm sinh viên' => 'Lập biên bản, quét thẻ sinh viên/CCCD và quản lý hồ sơ vi phạm nội quy.',
            'Biên bản sự việc' => 'Lập, lưu trữ và in biên bản ghi nhận sự việc phát sinh trong quá trình kiểm tra.',
            'Xem Biên bản sự việc' => 'Xem chi tiết nội dung, chữ ký và minh chứng đính kèm của biên bản sự việc.',
            'Nhận - Trả tài sản' => 'Quản lý tiếp nhận, lưu giữ và bàn giao tài sản thất lạc, nhặt được.',
            'Tiếp nhận yêu cầu' => 'Tiếp nhận, phân công và theo dõi tiến độ giải quyết yêu cầu dịch vụ.',
            'Tiếp nhận đơn thư' => 'Tiếp nhận, phân loại và theo dõi kết quả xử lý đơn thư, kiến nghị.',
            'Quản lý hồ sơ văn bản' => 'Lưu trữ, phân loại và tra cứu các hồ sơ văn bản công vụ.',
            'Kho minh chứng' => 'Quản lý hình ảnh, tài liệu minh chứng thu thập trong quá trình kiểm tra giám sát.',
            'Duyệt check-in TH ngoài' => 'Kiểm tra và duyệt minh chứng check-in của các lớp thực hành ngoài trường.',
            // Danh mục & Nhân sự
            'Nhân viên' => 'Quản lý danh sách cán bộ, nhân viên và thông tin tài khoản hệ thống.',
            'Thêm nhân viên' => 'Tạo mới hồ sơ cán bộ, nhân viên trong hệ thống.',
            'Sửa nhân viên' => 'Cập nhật thông tin hồ sơ cán bộ, nhân viên.',
            'Giảng viên' => 'Quản lý danh mục giảng viên phục vụ tra cứu và giám sát lịch giảng dạy.',
            'Sinh viên' => 'Quản lý danh sách sinh viên phục vụ tra cứu nhanh và ghi nhận vi phạm.',
            'Đơn vị' => 'Quản lý danh mục các khoa, phòng, trung tâm trực thuộc trường.',
            'Chức vụ' => 'Quản lý danh mục chức vụ của cán bộ, nhân viên.',
            'Vai trò' => 'Quản lý các nhóm vai trò người dùng trong hệ thống.',
            'Dãy nhà' => 'Quản lý danh mục cơ sở và dãy nhà phục vụ xếp lịch, giám sát phòng học.',
            'Phòng học' => 'Quản lý danh mục phòng học, phòng chức năng và sức chứa theo dãy nhà.',
            'Quà tặng' => 'Quản lý danh mục quà tặng tuyên dương người tốt việc tốt.',
            'Việc ghi nhận' => 'Quản lý danh mục các nội dung ghi nhận trong quá trình kiểm tra.',
            'Việc phát sinh' => 'Quản lý phân loại các việc phát sinh, sự cố cần theo dõi và thống kê.',
            'Loại văn bản' => 'Quản lý phân loại các nhóm văn bản, hồ sơ lưu trữ.',
            // Thiết lập & Công cụ
            'Thông báo nội bộ' => 'Soạn thảo, chỉnh sửa và đăng tải thông báo chung đến toàn bộ cán bộ.',
            'Nhật ký truy cập' => 'Theo dõi lịch sử đăng nhập và các thao tác thay đổi dữ liệu trên hệ thống.',
            'Phân quyền truy cập' => 'Thiết lập quyền xem, thêm, sửa, xóa, nhập/xuất theo từng vai trò người dùng.',
            'Quản lý file mã nguồn (project)' => 'Duyệt, quản lý và phân quyền truy cập các tệp dự án trên máy chủ.',
            'Hướng dẫn sử dụng - Hệ thống KTNB NTTU' => 'Tài liệu và video hướng dẫn chi tiết cách sử dụng từng chức năng của ứng dụng.',
        ];

        if (isset($map[$label])) {
            return $map[$label];
        }

        if (str_starts_with($label, 'Thêm ') || str_starts_with($label, 'Sửa ') || str_starts_with($label, 'Cập nhật ')) {
            return 'Nhập và lưu thông tin chi tiết vào hệ thống.';
        }

        return 'Quản lý và theo dõi thông tin chi tiết trên hệ thống Kiểm tra nội bộ.';
    }

    /** @return array{icon: string, tone: string} */
    public static function catalogIcon(string $storageKey, string $fallbackIcon = 'briefcase'): array
    {
        $icons = config('nttu.catalog_entity_icons', []);

        return $icons[$storageKey] ?? ['icon' => $fallbackIcon, 'tone' => 'primary'];
    }
}
