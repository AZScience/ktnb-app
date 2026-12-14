@extends('layouts.nttu')
@section('title', 'Thống kê biên bản')
@section('page-title', 'Thống kê biên bản')
@section('content')
<x-interactive-report :config="$reportConfig" />
@endsection
