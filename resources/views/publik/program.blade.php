@extends('layouts.publik')

@section('title', $d['judul'])
@section('deskripsi', $d['subjudul'] ?: $d['judul'])
@section('nav-aktif', 'program')

@section('content')
    @include('publik.partials.detail-isi', ['d' => $d])
    @include('publik.partials.tpl-detail')
@endsection
