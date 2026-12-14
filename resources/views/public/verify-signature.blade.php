<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Xác thực Chữ ký số — {{ $code }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 24px 16px; }
        .wrap { max-width: 760px; margin: 0 auto; background: #fff; border-radius: 14px; box-shadow: 0 8px 30px rgba(15,23,42,.08); overflow: hidden; }
        .top { background: #0054a6; color: #fff; padding: 20px 24px; }
        .top h1 { margin: 0; font-size: 18px; }
        .top p { margin: 4px 0 0; font-size: 12px; opacity: .88; }
        .body { padding: 24px; }
        .status { border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; font-weight: 700; font-size: 14px; }
        .status.ok { background: #ecfdf5; border: 1.5px solid #10b981; color: #065f46; }
        .status.bad { background: #fef2f2; border: 1.5px solid #ef4444; color: #991b1b; }
        .kv { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 18px; }
        .kv td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .kv td:first-child { width: 170px; color: #475569; font-weight: 600; }
        .sig { border: 1px solid #bbf7d0; background: #f0fdf4; border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; font-size: 13px; }
        .sig.bad { border-color: #fecaca; background: #fef2f2; }
        .hash { font-family: monospace; font-size: 11px; word-break: break-all; color: #475569; }
        .verify-box { margin-top: 20px; padding: 16px; border-radius: 10px; border: 1px dashed #94a3b8; background: #f8fafc; font-size: 13px; }
        .btn { margin-top: 8px; background: #0054a6; color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font-size: 13px; font-weight: 600; cursor: pointer; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="top">
            <h1>Xác thực Chữ ký số điện tử — Phòng Kiểm tra nội bộ (NTTU)</h1>
            <p>Kiểm tra tính toàn vẹn mật mã (RSA-2048 &amp; SHA-256) của chứng từ</p>
        </div>
        <div class="body">
            @if (! $document)
                <div class="status bad">✕ KHÔNG TÌM THẤY CHỨNG TỪ VỚI MÃ: {{ $code }}</div>
                <p style="font-size:13px;color:#475569;">Mã xác thực không tồn tại trong hệ thống. Vui lòng kiểm tra lại mã trên chứng từ.</p>
            @else
                @if ($verification['valid'])
                    <div class="status ok">✓ CHỨNG TỪ HỢP LỆ &amp; NGUYÊN VẸN MẬT MÃ</div>
                @elseif ($document->status === 'revoked')
                    <div class="status bad">✕ CHỨNG TỪ ĐÃ BỊ THU HỒI ({{ optional($document->revoked_at)->format('d/m/Y H:i') }}) — {{ $document->revoke_reason }}</div>
                @elseif ($verification['file_hash_matches'] === false)
                    <div class="status bad">✕ CẢNH BÁO: TỆP TẢI LÊN KHÔNG KHỚP VỚI BẢN ĐÃ KÝ SỐ (ĐÃ BỊ CHỈNH SỬA)!</div>
                @else
                    <div class="status bad">✕ CHỮ KÝ MẬT MÃ KHÔNG HỢP LỆ!</div>
                @endif

                <table class="kv">
                    <tr><td>Mã xác thực</td><td><strong>{{ $document->verification_code }}</strong></td></tr>
                    <tr><td>Loại chứng từ</td><td>{{ $typeLabel }}</td></tr>
                    <tr><td>Tiêu đề chứng từ</td><td><strong>{{ $document->document_title }}</strong></td></tr>
                    <tr><td>Ngày chứng từ</td><td>{{ $document->document_date }}</td></tr>
                    @if ($document->original_filename)
                        <tr><td>Tên tệp gốc đã ký</td><td>{{ $document->original_filename }}</td></tr>
                    @endif
                    @if ($document->content_summary)
                        <tr><td>Tóm tắt nội dung</td><td>{{ $document->content_summary }}</td></tr>
                    @endif
                    <tr><td>Mã băm SHA-256</td><td class="hash">{{ $document->content_hash }}</td></tr>
                </table>

                <h3 style="font-size:14px;margin:0 0 10px;">Danh sách chữ ký số đã xác thực ({{ count($verification['signatures']) }})</h3>
                @foreach ($verification['signatures'] as $idx => $entry)
                    <div class="sig {{ empty($entry['crypto_valid']) ? 'bad' : '' }}">
                        <div style="font-weight:700;">
                            {{ $idx + 1 }}. {{ $entry['signer_name'] ?? '' }}
                            <span style="font-weight:400;color:#475569;">({{ $entry['role_label'] ?? '' }})</span>
                        </div>
                        <div style="font-size:12px;color:#334155;margin-top:3px;">
                            {{ trim(($entry['signer_title'] ?? '').' — '.($entry['signer_department'] ?? ''), ' —') }}
                        </div>
                        <div style="font-size:12px;color:#475569;margin-top:3px;">
                            Thời gian ký: <strong>{{ $entry['signed_at_label'] ?? '' }}</strong> · Thuật toán: <code>{{ $entry['algorithm'] ?? 'RSA-SHA256' }}</code> ·
                            Kết quả kiểm tra khóa công khai:
                            <strong style="color:{{ !empty($entry['crypto_valid']) ? '#047857' : '#b91c1c' }};">
                                {{ !empty($entry['crypto_valid']) ? 'Hợp lệ' : 'Không khớp' }}
                            </strong>
                        </div>
                    </div>
                @endforeach

                <div class="verify-box">
                    <div style="font-weight:700;margin-bottom:6px;">Kiểm tra toàn vẹn tệp gốc (nếu bạn đang giữ file Word/Excel/PDF đã ký)</div>
                    <form method="POST" action="{{ route('digital-signatures.verify', $document->verification_code) }}" enctype="multipart/form-data">
                        @csrf
                        <input type="file" name="verify_file" required style="font-size:12px;">
                        <div><button type="submit" class="btn">So sánh mã băm SHA-256</button></div>
                    </form>
                    @if ($uploadedHash)
                        <div style="margin-top:10px;font-size:12px;">
                            Tệp vừa kiểm tra: <strong>{{ $uploadedName }}</strong><br>
                            SHA-256: <span class="hash">{{ $uploadedHash }}</span><br>
                            Kết quả:
                            @if ($verification['file_hash_matches'])
                                <strong style="color:#047857;">✓ KHỚP 100% — Tệp hoàn toàn nguyên vẹn, chưa bị chỉnh sửa.</strong>
                            @else
                                <strong style="color:#b91c1c;">✕ KHÔNG KHỚP — Nội dung tệp khác với bản đã ký số!</strong>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</body>
</html>
