{{--
    Isi laporan keuangan ISAK 35 (dipakai halaman Laporan Keuangan & PDF). $jenis, $d (data), $filter (FilterLaporan).
    Semua nominal: kelas nq-lap-n (rata kanan, tabular-nums).
--}}
@php
    use App\Accounting\Rupiah;
    use App\Queries\Keuangan\UmurPiutang;
    $rp = fn ($n) => Rupiah::format((int) $n);
    $cek = fn (bool $ok, string $ya, string $tidak) => $ok ? ['ok', '✓ '.$ya] : ['danger', '✕ '.$tidak];
@endphp
<table class="nq-lap-tabel">
@switch($jenis)
    @case('posisi')
        @foreach (['aset' => 'ASET', 'liabilitas' => 'LIABILITAS'] as $k => $judul)
            <tr class="nq-lap-kelompok"><td colspan="2">{{ $judul }}</td></tr>
            @forelse ($d[$k]['kelompok'] as $g)
                <tr><td class="nq-lap-indent"><strong>{{ $g['nama'] }}</strong></td><td></td></tr>
                @foreach ($g['akun'] as $a)
                    <tr><td class="nq-lap-indent" style="padding-left:2.75rem"><span class="nq-lap-kode">{{ $a['kode'] }}</span> {{ $a['nama'] }}</td><td class="nq-lap-n">{{ $rp($a['saldo']) }}</td></tr>
                @endforeach
                <tr><td class="nq-lap-indent">Jumlah {{ mb_strtolower($g['nama']) }}</td><td class="nq-lap-n"><strong>{{ $rp($g['total']) }}</strong></td></tr>
            @empty
                <tr><td class="nq-lap-indent">Tidak ada saldo</td><td class="nq-lap-n">{{ $rp(0) }}</td></tr>
            @endforelse
            <tr class="nq-lap-total"><td>TOTAL {{ $judul }}</td><td class="nq-lap-n">{{ $rp($d[$k]['total']) }}</td></tr>
        @endforeach
        <tr class="nq-lap-kelompok"><td colspan="2">ASET NETO</td></tr>
        <tr><td class="nq-lap-indent">Tanpa pembatasan dari pemberi sumber daya</td><td class="nq-lap-n">{{ $rp($d['aset_neto']['tanpa']) }}</td></tr>
        <tr><td class="nq-lap-indent">Dengan pembatasan dari pemberi sumber daya</td><td class="nq-lap-n">{{ $rp($d['aset_neto']['dengan']) }}</td></tr>
        <tr class="nq-lap-total"><td>TOTAL ASET NETO</td><td class="nq-lap-n">{{ $rp($d['aset_neto']['total']) }}</td></tr>
        <tr class="nq-lap-total"><td>TOTAL LIABILITAS DAN ASET NETO</td><td class="nq-lap-n">{{ $rp($d['total_liabilitas_aset_neto']) }}</td></tr>
        @php [$st, $teks] = $cek($d['seimbang'], 'Total aset = total liabilitas + aset neto', 'Tidak seimbang — periksa Papan Kendali'); @endphp
        @break

    @case('penghasilan')
        @foreach ($d['dana'] as $x)
            <tr class="nq-lap-kelompok"><td colspan="2">{{ mb_strtoupper($x['label']) }}</td></tr>
            <tr><td class="nq-lap-indent"><strong>Pendapatan</strong></td><td></td></tr>
            @forelse ($x['pendapatan'] as $a)
                <tr><td class="nq-lap-indent" style="padding-left:2.75rem"><span class="nq-lap-kode">{{ $a['kode'] }}</span> {{ $a['nama'] }}</td><td class="nq-lap-n">{{ $rp($a['nilai']) }}</td></tr>
            @empty
                <tr><td class="nq-lap-indent" style="padding-left:2.75rem">—</td><td class="nq-lap-n">{{ $rp(0) }}</td></tr>
            @endforelse
            <tr><td class="nq-lap-indent">Jumlah pendapatan</td><td class="nq-lap-n"><strong>{{ $rp($x['total_pendapatan']) }}</strong></td></tr>
            <tr><td class="nq-lap-indent"><strong>Beban</strong></td><td></td></tr>
            @forelse ($x['beban'] as $a)
                <tr><td class="nq-lap-indent" style="padding-left:2.75rem"><span class="nq-lap-kode">{{ $a['kode'] }}</span> {{ $a['nama'] }}</td><td class="nq-lap-n">{{ $rp($a['nilai']) }}</td></tr>
            @empty
                <tr><td class="nq-lap-indent" style="padding-left:2.75rem">—</td><td class="nq-lap-n">{{ $rp(0) }}</td></tr>
            @endforelse
            <tr><td class="nq-lap-indent">Jumlah beban</td><td class="nq-lap-n"><strong>{{ $rp($x['total_beban']) }}</strong></td></tr>
            <tr class="nq-lap-total"><td>Surplus (defisit) {{ mb_strtolower($x['label']) }}</td><td class="nq-lap-n">{{ $rp($x['surplus']) }}</td></tr>
        @endforeach
        <tr class="nq-lap-total"><td>TOTAL PENGHASILAN KOMPREHENSIF</td><td class="nq-lap-n">{{ $rp($d['surplus']) }}</td></tr>
        @php [$st, $teks] = ['info', 'Pendapatan '.$rp($d['total_pendapatan']).' − beban '.$rp($d['total_beban']).'; jurnal penutupan tahun tidak dihitung.']; @endphp
        @break

    @case('aset_neto')
        <thead><tr><th>Dana</th><th class="nq-lap-n">Saldo awal</th><th class="nq-lap-n">Surplus (defisit)</th><th class="nq-lap-n">Penyesuaian</th><th class="nq-lap-n">Saldo akhir</th></tr></thead>
        @foreach ($d['dana'] as $x)
            <tr><td>{{ $x['label'] }}</td><td class="nq-lap-n">{{ $rp($x['awal']) }}</td><td class="nq-lap-n">{{ $rp($x['surplus']) }}</td><td class="nq-lap-n">{{ $rp($x['penyesuaian']) }}</td><td class="nq-lap-n">{{ $rp($x['akhir']) }}</td></tr>
        @endforeach
        <tr class="nq-lap-total"><td>Total aset neto</td><td class="nq-lap-n">{{ $rp($d['awal']) }}</td><td class="nq-lap-n">{{ $rp($d['surplus']) }}</td><td class="nq-lap-n">{{ $rp($d['penyesuaian']) }}</td><td class="nq-lap-n">{{ $rp($d['akhir']) }}</td></tr>
        @php [$st, $teks] = $cek($d['cocok_posisi'], 'Saldo akhir sama dengan aset neto di Laporan Posisi Keuangan', 'Saldo akhir berbeda dari Laporan Posisi Keuangan'); @endphp
        @break

    @case('arus_kas')
        @foreach ($d['kelompok'] as $g)
            <tr class="nq-lap-kelompok"><td colspan="2">{{ $g['label'] }}</td></tr>
            @forelse ($g['baris'] as $b)
                <tr><td class="nq-lap-indent">{{ $b['nama'] }}</td><td class="nq-lap-n">{{ $rp($b['nilai']) }}</td></tr>
            @empty
                <tr><td class="nq-lap-indent">Tidak ada arus kas</td><td class="nq-lap-n">{{ $rp(0) }}</td></tr>
            @endforelse
            <tr><td class="nq-lap-indent"><strong>Arus kas bersih {{ mb_strtolower($g['label']) }}</strong></td><td class="nq-lap-n"><strong>{{ $rp($g['total']) }}</strong></td></tr>
        @endforeach
        <tr class="nq-lap-total"><td>Kenaikan (penurunan) kas & setara kas</td><td class="nq-lap-n">{{ $rp($d['kenaikan']) }}</td></tr>
        <tr><td>Kas & setara kas awal periode</td><td class="nq-lap-n">{{ $rp($d['kas_awal']) }}</td></tr>
        <tr class="nq-lap-total"><td>Kas & setara kas akhir periode</td><td class="nq-lap-n">{{ $rp($d['kas_akhir']) }}</td></tr>
        @php [$st, $teks] = $cek($d['cocok'], 'Kas awal + kenaikan = kas akhir', 'Arus kas tidak cocok dengan saldo kas'); @endphp
        @break

    @case('neraca_saldo')
        <thead><tr><th>Kode</th><th>Akun</th><th class="nq-lap-n">Mutasi debit</th><th class="nq-lap-n">Mutasi kredit</th><th class="nq-lap-n">Saldo debit</th><th class="nq-lap-n">Saldo kredit</th></tr></thead>
        @foreach ($d['baris'] as $b)
            <tr><td class="nq-lap-kode">{{ $b['kode'] }}</td><td>{{ $b['nama'] }}</td>
                <td class="nq-lap-n">{{ $rp($b['debit']) }}</td><td class="nq-lap-n">{{ $rp($b['kredit']) }}</td>
                <td class="nq-lap-n">{{ $b['saldo_debit'] ? $rp($b['saldo_debit']) : '' }}</td><td class="nq-lap-n">{{ $b['saldo_kredit'] ? $rp($b['saldo_kredit']) : '' }}</td></tr>
        @endforeach
        <tr class="nq-lap-total"><td></td><td>Total</td><td class="nq-lap-n">{{ $rp($d['total_debit']) }}</td><td class="nq-lap-n">{{ $rp($d['total_kredit']) }}</td><td class="nq-lap-n">{{ $rp($d['total_saldo_debit']) }}</td><td class="nq-lap-n">{{ $rp($d['total_saldo_kredit']) }}</td></tr>
        @php [$st, $teks] = $cek($d['seimbang'], 'Debit = kredit', 'Neraca saldo tidak seimbang'); @endphp
        @break

    @case('calk')
        <tr class="nq-lap-kelompok"><td colspan="2">1. Kas dan setara kas</td></tr>
        @foreach ($d['kas_bank'] as $a)
            <tr><td class="nq-lap-indent"><span class="nq-lap-kode">{{ $a['kode'] }}</span> {{ $a['nama'] }}</td><td class="nq-lap-n">{{ $rp($a['saldo']) }}</td></tr>
        @endforeach
        <tr class="nq-lap-kelompok"><td>2. Piutang {{ mb_strtolower(istilah('santri')) }} (buku besar)</td><td class="nq-lap-n">{{ $rp($d['piutang_buku']) }}</td></tr>
        @foreach (UmurPiutang::KELOMPOK as $k => $label)
            <tr><td class="nq-lap-indent">{{ $label }}</td><td class="nq-lap-n">{{ $rp($d['umur_piutang'][$k] ?? 0) }}</td></tr>
        @endforeach
        <tr class="nq-lap-kelompok"><td colspan="2">3. Pendapatan menurut sumber</td></tr>
        @foreach ($d['pendapatan'] as $a)
            <tr><td class="nq-lap-indent"><span class="nq-lap-kode">{{ $a['kode'] }}</span> {{ $a['nama'] }}</td><td class="nq-lap-n">{{ $rp($a['nilai']) }}</td></tr>
        @endforeach
        <tr class="nq-lap-kelompok"><td colspan="2">4. Aset neto</td></tr>
        <tr><td class="nq-lap-indent">Tanpa pembatasan</td><td class="nq-lap-n">{{ $rp($d['aset_neto']['tanpa']) }}</td></tr>
        <tr><td class="nq-lap-indent">Dengan pembatasan (penggunaan dibatasi pemberi sumber daya)</td><td class="nq-lap-n">{{ $rp($d['aset_neto']['dengan']) }}</td></tr>
        <tr class="nq-lap-kelompok"><td colspan="2">5. Kebijakan & pengendalian</td></tr>
        <tr><td class="nq-lap-indent" colspan="2">Basis akrual, double-entry; nominal rupiah bulat. {{ $d['jumlah_jurnal'] }} jurnal dalam periode, {{ $d['jumlah_void'] }} dibatalkan lewat jurnal pembalik bersetujuan (tidak ada pengeditan transaksi terposting).</td></tr>
        @php [$st, $teks] = ['info', 'Catatan ringkas otomatis; lengkapi narasi kebijakan saat audit tahunan.']; @endphp
        @break

    @case('piutang')
        <thead><tr><th>Umur piutang (per {{ \Illuminate\Support\Carbon::parse($filter->sampai)->translatedFormat('j F Y') }})</th><th class="nq-lap-n">Nilai</th></tr></thead>
        @foreach (UmurPiutang::KELOMPOK as $k => $label)
            <tr><td>{{ $label }}</td><td class="nq-lap-n">{{ $rp($d['kelompok'][$k] ?? 0) }}</td></tr>
        @endforeach
        <tr class="nq-lap-total"><td>Total piutang ({{ $d['jumlah_tagihan'] }} tagihan)</td><td class="nq-lap-n">{{ $rp($d['total']) }}</td></tr>
        <tr class="nq-lap-kelompok"><td colspan="2">Rincian per {{ mb_strtolower(istilah('santri')) }} (telat terlama dulu)</td></tr>
        @forelse ($d['santri'] as $s)
            <tr><td class="nq-lap-indent">{{ $s['nama'] }} <span class="nq-lap-kode">· {{ $s['unit'] }} · telat {{ $s['terlama'] }} hari</span></td><td class="nq-lap-n">{{ $rp($s['total']) }}</td></tr>
        @empty
            <tr><td class="nq-lap-indent">Tidak ada piutang terbuka</td><td class="nq-lap-n">{{ $rp(0) }}</td></tr>
        @endforelse
        @php [$st, $teks] = ['info', 'Tagihan bercicilan diukur per jatuh tempo cicilan.']; @endphp
        @break

    @case('pembatalan')
        <thead><tr><th>Tanggal</th><th>Jurnal pembalik</th><th>Jurnal asal</th><th>Keterangan</th><th class="nq-lap-n">Nominal</th><th>Diajukan</th><th>Disetujui</th></tr></thead>
        @forelse ($d['baris'] as $b)
            <tr><td>{{ $b['tanggal'] }}</td><td class="nq-lap-kode">{{ $b['nomor'] }}</td><td class="nq-lap-kode">{{ $b['asal'] }}</td><td>{{ $b['keterangan'] }}</td><td class="nq-lap-n">{{ $rp($b['nominal']) }}</td><td>{{ $b['diajukan'] ?? '—' }}</td><td>{{ $b['disetujui'] ?? '—' }}</td></tr>
        @empty
            <tr><td colspan="7">Tidak ada pembatalan pada periode ini.</td></tr>
        @endforelse
        @php [$st, $teks] = ['info', 'Setiap pembatalan diajukan & disetujui orang berbeda (pemisahan tugas).']; @endphp
        @break
@endswitch
</table>
<p class="nq-lap-cek"><x-nq.status :jenis="$st === 'ok' ? 'ok' : ($st === 'danger' ? 'danger' : 'info')">{{ $teks }}</x-nq.status></p>
