@php
    use Illuminate\Support\HtmlString;
    $kolom = [['Hari · sesi', 40], ...$pos->map(fn ($p) => [new HtmlString('<span class="kode">'.e($p->kode).'</span><br><span style="font-weight: normal; font-size: 6.6pt">'.e($p->mapel->nama).'</span>'), null, 'n'])->all()];
    $baris = $slot->map(function ($daftar) use ($pos) {
        $m = $daftar->first();
        $diPos = $daftar->keyBy('ujian_lisan_pos_id');

        return [new HtmlString(e($m->tanggal->translatedFormat('D, d M').' · sesi '.$m->sesi_ke).'<br><span class="kecil">'.$m->mulai->format('H.i').'–'.$m->selesai->format('H.i').'</span>'),
            ...$pos->map(fn ($p) => ($diPos[$p->id] ?? null)?->kelompok->nama ?? '–')->all()];
    })->values()->all();
@endphp
@include('dokumen.ujian._awal')
<style>table.nilai td.n { white-space: normal; }</style>
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <x-pdf.tabel :penuh="271" :kolom="$kolom" :baris="$baris" />
</div>
@include('dokumen.ujian._akhir')
