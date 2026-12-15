{{--
    Ringkasan dampak sebelum eksekusi (SPEC §15A, Fase 6): terbit tagihan massal, pengajuan void, tutup buku.
    $ringkasan: list<array{0: string, 1: string, 2?: bool}> (label, nilai, angka?) · $dampak / $peringatan / $penghalang: list<string>
--}}
@php
    $ringkasan ??= []; $dampak ??= []; $peringatan ??= []; $penghalang ??= []; $catatan ??= null; $galat ??= null;
@endphp
<div class="nq-ku-dampak" role="region" aria-label="Ringkasan dampak">
    @if ($galat)
        <x-nq.status jenis="danger">{{ $galat }}</x-nq.status>
    @else
        @if ($ringkasan !== [])
            <dl class="nq-ku-dampak-daftar">
                @foreach ($ringkasan as $r)
                    <div>
                        <dt>{{ $r[0] }}</dt>
                        <dd @class(['nq-angka nq-ku-kanan' => $r[2] ?? false])>{{ $r[1] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if ($penghalang !== [])
            <div class="nq-ku-dampak-blok">
                <p class="nq-ku-dampak-judul">Tidak dapat dilanjutkan:</p>
                @foreach ($penghalang as $p)<x-nq.status jenis="danger">{{ $p }}</x-nq.status>@endforeach
            </div>
        @endif

        @if ($dampak !== [])
            <div class="nq-ku-dampak-blok">
                <p class="nq-ku-dampak-judul">Yang akan terjadi:</p>
                <ul class="nq-ku-dampak-ul">@foreach ($dampak as $d)<li>{{ $d }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($peringatan !== [])
            <div class="nq-ku-dampak-blok">
                @foreach ($peringatan as $p)<x-nq.status jenis="warn">{{ $p }}</x-nq.status>@endforeach
            </div>
        @endif

        @if ($catatan)
            <p class="nq-ku-dampak-catatan">{{ $catatan }}</p>
        @endif
    @endif
</div>
