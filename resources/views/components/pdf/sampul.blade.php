{{-- Sampul rapor: bingkai ganda Zamrud, aksen Kuningan, logo, judul, dan kartu identitas di bagian bawah. $kartu: list [label, nilai]. --}}
@props(['logo' => null, 'lembaga', 'arab' => null, 'alamat' => '', 'judul', 'judulArab' => null, 'subjudul' => null, 'ket' => [], 'kartu', 'bismillah' => false])
@php use App\Support\Dokumen\ArabPdf; @endphp
<div class="sampul"><div class="sampul-dalam">
    @if ($bismillah) <div class="ar sampul-basmalah" lang="ar" dir="rtl">{{ ArabPdf::tampil('بسم الله الرحمن الرحيم') }}</div> @endif
    <div class="sampul-logo"><x-pdf.logo :src="$logo" :nama="$lembaga" :mm="36" /></div>
    @if ($arab) <div class="sampul-arab" lang="ar" dir="rtl">{{ ArabPdf::tampil($arab) }}</div> @endif
    <div class="sampul-lembaga">{{ $lembaga }}</div>
    <div class="sampul-aksen"></div>
    <div class="sampul-judul">{!! nl2br(e($judul)) !!}</div>
    @if ($judulArab) <div class="sampul-arab" lang="ar" dir="rtl">{{ ArabPdf::tampil($judulArab) }}</div> @endif
    @if ($subjudul) <div class="sampul-sub">{{ $subjudul }}</div> @endif
    @foreach ($ket as $k) <div class="sampul-ket">{{ $k }}</div> @endforeach
    <div class="sampul-bawah">
        <table class="sampul-kartu">
            @foreach ($kartu as $r)
                <tr><td class="l">{{ $r[0] }}</td><td>{{ $r[1] ?: '–' }}</td></tr>
            @endforeach
        </table>
        <div class="sampul-alamat">{{ $alamat }}</div>
    </div>
</div></div>
