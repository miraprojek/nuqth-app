<div class="p pita"></div>
<img class="p pita-logo" src="{{ $kop['logo'] ?? \App\Support\Dokumen\MonogramPdf::dataUri($kop['lembaga']) }}" alt="">
<div class="p pita-judul">{{ $judulPita }}</div>
<div class="p pita-sub">{{ \Illuminate\Support\Str::limit($kop['lembaga'], 60) }}</div>
