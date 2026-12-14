<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document->document_title }} — {{ $document->verification_code }}</title>
    <style>
        body { font-family: "Times New Roman", Times, serif; color: #111827; margin: 0; padding: 24px; background: #f3f4f6; }
        .sheet { max-width: 960px; margin: 0 auto; background: #fff; padding: 32px 36px; box-shadow: 0 4px 20px rgba(0,0,0,.08); }
        .no-print { max-width: 960px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-family: Arial, sans-serif; }
        .btn { padding: 8px 16px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; font-size: 13px; font-weight: 600; text-decoration: none; color: #1e293b; }
        .btn-primary { background: #0054a6; border-color: #0054a6; color: #fff; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0054a6; padding-bottom: 12px; margin-bottom: 18px; }
        .org { font-size: 13px; text-transform: uppercase; line-height: 1.4; }
        .org strong { font-size: 14px; color: #0054a6; }
        .qr-box { text-align: right; font-family: Arial, sans-serif; font-size: 10px; color: #475569; }
        .qr-box img { width: 84px; height: 84px; border: 1px solid #cbd5e1; padding: 3px; background: #fff; }
        h1 { text-align: center; font-size: 19px; text-transform: uppercase; margin: 12px 0 6px; }
        .meta { text-align: center; font-size: 13px; color: #475569; margin-bottom: 18px; }
        .banner-revoked { background: #fee2e2; border: 2px solid #dc2626; color: #991b1b; padding: 10px 14px; font-family: Arial, sans-serif; font-size: 13px; font-weight: 700; margin-bottom: 16px; text-align: center; }
        table.data { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 12px; }
        table.data th, table.data td { border: 1px solid #94a3b8; padding: 6px 8px; text-align: left; vertical-align: top; }
        table.data th { background: #e2e8f0; font-weight: 700; }
        .sig-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px; margin-top: 26px; }
        .sig-card { border: 1.5px solid #16a34a; border-radius: 8px; padding: 12px 14px; background: #f0fdf4; font-family: Arial, sans-serif; }
        .sig-card.invalid { border-color: #dc2626; background: #fef2f2; }
        .sig-role { font-size: 11px; font-weight: 700; text-transform: uppercase; color: #0f172a; margin-bottom: 6px; }
        .sig-badge { font-size: 11px; font-weight: 700; color: #15803d; margin-bottom: 6px; }
        .sig-card.invalid .sig-badge { color: #b91c1c; }
        .sig-img { max-height: 64px; max-width: 190px; object-fit: contain; display: block; margin: 6px 0; }
        .sig-name { font-size: 13px; font-weight: 700; color: #0f172a; }
        .sig-sub { font-size: 11px; color: #475569; margin-top: 2px; }
        .hash-footer { margin-top: 24px; padding-top: 10px; border-top: 1px dashed #cbd5e1; font-family: monospace; font-size: 10px; color: #64748b; word-break: break-all; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; padding: 0; max-width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div style="font-size:13px;color:#334155;">
            Mã xác thực: <strong>{{ $document->verification_code }}</strong>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="{{ $verifyUrl }}" target="_blank" class="btn">Trang xác thực QR</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">In / Lưu PDF</button>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div class="org">
                <div>TRƯỜNG ĐẠI HỌC NGUYỄN TẤT THÀNH</div>
                <strong>PHÒNG KIỂM TRA NỘI BỘ</strong>
                <div style="font-size:11px;text-transform:none;color:#475569;">Chứng từ điện tử có chữ ký số nội bộ (RSA-2048 &amp; SHA-256)</div>
            </div>
            <div class="qr-box">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data={{ urlencode($verifyUrl) }}" alt="QR xác thực">
                <div>Quét QR để xác thực</div>
                <div style="font-weight:700;color:#0f172a;">{{ $document->verification_code }}</div>
            </div>
        </div>

        @if ($document->status === 'revoked')
            <div class="banner-revoked">
                CHỨNG TỪ ĐÃ BỊ THU HỒI ({{ optional($document->revoked_at)->format('d/m/Y H:i') }}) — Lý do: {{ $document->revoke_reason }}
            </div>
        @endif

        <h1>{{ $document->document_title }}</h1>
        <div class="meta">
            Loại chứng từ: <strong>{{ $typeLabel }}</strong> · Ngày chứng từ: <strong>{{ $document->document_date }}</strong>
        </div>

        @if ($document->content_summary)
            <p style="font-size:14px;line-height:1.5;margin-bottom:14px;"><strong>Tóm tắt:</strong> {{ $document->content_summary }}</p>
        @endif

        @if (($snapshot['type'] ?? '') === 'schedule' && !empty($snapshot['rows']))
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:36px;">#</th>
                        <th>Dãy / Phòng</th>
                        <th>Tiết</th>
                        <th>Lớp / Học phần</th>
                        <th>Giảng viên</th>
                        <th>Cán bộ ghi nhận</th>
                        <th>Sự cố / Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($snapshot['rows'] as $i => $row)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ trim(($row['building'] ?? '').' / '.($row['room'] ?? ''), ' /') }}</td>
                            <td>{{ $row['period'] ?? '' }}</td>
                            <td>{{ $row['class'] ?? '' }}<br><span style="color:#475569;font-size:11px;">{{ $row['content'] ?? '' }}</span></td>
                            <td>{{ $row['lecturer'] ?? '' }}</td>
                            <td>{{ $row['employee'] ?? '' }}<br><span style="color:#64748b;font-size:10px;">{{ $row['recognition_date'] ?? '' }}</span></td>
                            <td>{{ $row['incident'] ?? '' }} {{ !empty($row['incident_detail']) ? '— '.$row['incident_detail'] : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @elseif (($snapshot['type'] ?? '') === 'daily_report')
            <table class="data">
                <tr><th>Tổng số lịch trong ngày</th><td>{{ $snapshot['total_schedules'] ?? 0 }}</td><th>Đã ghi nhận</th><td>{{ $snapshot['handled_schedules'] ?? 0 }}</td></tr>
                <tr><th>Số lớp phát sinh sự cố</th><td>{{ $snapshot['incident_count'] ?? 0 }}</td><th>Vi phạm sinh viên</th><td>{{ $snapshot['violation_count'] ?? 0 }}</td></tr>
            </table>
            @if (!empty($snapshot['incidents']))
                <table class="data">
                    <thead><tr><th>#</th><th>Phòng</th><th>Tiết</th><th>Lớp</th><th>Giảng viên</th><th>Sự cố</th></tr></thead>
                    <tbody>
                        @foreach ($snapshot['incidents'] as $i => $inc)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ ($inc['building'] ?? '').' / '.($inc['room'] ?? '') }}</td>
                                <td>{{ $inc['period'] ?? '' }}</td>
                                <td>{{ $inc['class'] ?? '' }}</td>
                                <td>{{ $inc['lecturer'] ?? '' }}</td>
                                <td>{{ $inc['incident'] ?? '' }} {{ !empty($inc['incident_detail']) ? '— '.$inc['incident_detail'] : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @elseif (!empty($snapshot))
            <table class="data">
                @foreach ($snapshot as $k => $v)
                    @if (!is_array($v) && $v !== '' && $v !== null && $k !== 'type')
                        <tr>
                            <th style="width:220px;">{{ ucfirst(str_replace('_', ' ', (string) $k)) }}</th>
                            <td>{!! nl2br(e(strip_tags((string) $v))) !!}</td>
                        </tr>
                    @endif
                @endforeach
            </table>
        @endif

        <div class="sig-grid">
            @foreach (($verification['signatures'] ?? []) as $entry)
                <div class="sig-card {{ empty($entry['crypto_valid']) || $document->status !== 'valid' ? 'invalid' : '' }}">
                    <div class="sig-role">{{ $entry['role_label'] ?? 'Người ký' }}</div>
                    <div class="sig-badge">
                        @if (!empty($entry['crypto_valid']) && $document->status === 'valid')
                            ✓ ĐÃ KÝ SỐ HỢP LỆ ({{ $entry['algorithm'] ?? 'RSA-SHA256' }})
                        @else
                            ✕ CHỮ KÝ KHÔNG HỢP LỆ / ĐÃ THU HỒI
                        @endif
                    </div>
                    @if (!empty($entry['signature_image']))
                        <img src="{{ $entry['signature_image'] }}" alt="Chữ ký" class="sig-img">
                    @endif
                    <div class="sig-name">{{ $entry['signer_name'] ?? '' }}</div>
                    <div class="sig-sub">{{ trim(($entry['signer_title'] ?? '').' — '.($entry['signer_department'] ?? ''), ' —') }}</div>
                    <div class="sig-sub">Thời gian ký: {{ $entry['signed_at_label'] ?? '' }}</div>
                </div>
            @endforeach
        </div>

        <div class="hash-footer">
            <div><strong>Mã xác thực:</strong> {{ $document->verification_code }} | <strong>URL xác thực:</strong> {{ $verifyUrl }}</div>
            <div><strong>SHA-256 nội dung chứng từ:</strong> {{ $document->content_hash }}</div>
        </div>
    </div>
</body>
</html>
