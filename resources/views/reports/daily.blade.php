@extends('layouts.nttu')
@section('title', 'Báo cáo cuối ngày')
@section('page-section', 'Báo cáo thống kê')
@section('page-title', 'Báo cáo cuối ngày')
@section('content')
<div class="mb-3 flex justify-end">
    <a href="{{ route('digital-signatures.index', ['prefill_type' => 'daily_report', 'prefill_date' => $displayDate]) }}"
        class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 shadow-sm">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
        Ký số Báo cáo ngày {{ $displayDate }} (RSA + QR)
    </a>
</div>
<x-daily-report-viewer
    :date-iso="$dateIso"
    :display-date="$displayDate"
    :officer="$officer"
    :tab-definitions="$tabDefinitions"
    :datasets="$datasets"
    :export-url="$exportUrl"
    :google-sheets-configured="$googleSheetsConfigured"
    :default-sheet-tab="$defaultSheetTab"
    :google-sheet-tabs-url="$googleSheetTabsUrl"
    :google-sheet-push-url="$googleSheetPushUrl"
/>
@endsection
