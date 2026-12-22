{{-- Kerangka dokumen resmi (docs/STANDAR-PDF.md): @extends lalu isi @section('isi'); 'judul-berkas', 'gaya', dan 'kelas-body' opsional. --}}
<html>
<head>
    <meta charset="utf-8">
    <title>@yield('judul-berkas', 'Dokumen')</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen._layout-gaya')
    @yield('gaya')
</head>
<body class="@yield('kelas-body')">
@include('dokumen._layout-bingkai')
@yield('isi')
</body>
</html>
