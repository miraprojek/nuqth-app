@extends('layouts.portal-akun')

@section('title', 'Tagihan')

@section('isi')
    @php
        use App\Accounting\Rupiah;
        $k = $keuangan;
        $jenisBukti = ['menunggu' => 'warn', 'diverifikasi' => 'ok', 'ditolak' => 'danger'];
        $labelBukti = ['menunggu' => 'Menunggu verifikasi', 'diverifikasi' => 'Diterima', 'ditolak' => 'Ditolak'];
    @endphp
    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-tagihan">
        <div class="nq-p-kepala-bagian">
            <h1 id="judul-tagihan" class="nq-p-judul">Tagihan berjalan</h1>
            <span class="nq-p-total nq-angka">{{ Rupiah::format($k['sisa']) }}</span>
        </div>
        @if ($k['tagihan']->isEmpty())
            <x-nq.empty-state ikon="centang">Semua tagihan sudah lunas. Jazakumullahu khairan.</x-nq.empty-state>
        @else
            <table class="nq-p-tabel">
                <thead><tr><th scope="col">Tagihan</th><th scope="col" class="nq-kanan">Sisa</th></tr></thead>
                <tbody>
                    @foreach ($k['tagihan'] as $t)
                        @php($sisa = (int) $t->jumlah - (int) $t->diskon - (int) $t->terbayar)
                        <tr>
                            <th scope="row">
                                {{ $t->jenis ?? $t->keterangan ?? 'Tagihan' }} @if ($t->periode) <span class="nq-p-redup">{{ $t->periode }}</span> @endif
                                <span class="nq-p-redup nq-angka">Jatuh tempo {{ $t->jatuh_tempo ? \Illuminate\Support\Carbon::parse($t->jatuh_tempo)->translatedFormat('j M Y') : '—' }}</span>
                                @if ($t->jatuh_tempo && \Illuminate\Support\Carbon::parse($t->jatuh_tempo)->isPast())
                                    <x-nq.status jenis="danger">Lewat jatuh tempo</x-nq.status>
                                @elseif ($t->status === 'sebagian')
                                    <x-nq.status jenis="warn">Terbayar sebagian</x-nq.status>
                                @endif
                            </th>
                            <td class="nq-kanan nq-angka">{{ Rupiah::format($sisa) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="nq-portal-kartu" aria-labelledby="judul-saldo">
        <h2 id="judul-saldo" class="nq-p-judul">Saldo</h2>
        <dl class="nq-p-ringkas">
            @if (! $belanja)<div><dt>Saldo koperasi</dt><dd class="nq-angka">{{ Rupiah::format($k['saldo_koperasi']) }}</dd></div>@endif
            <div><dt>Tabungan</dt><dd class="nq-angka">{{ $k['saldo_tabungan'] === null ? 'Belum dibuka' : Rupiah::format((int) $k['saldo_tabungan']) }}</dd></div>
        </dl>
    </section>

    @includeWhen($belanja, 'portal.belanja')

    <section class="nq-portal-kartu" aria-labelledby="judul-cara">
        <h2 id="judul-cara" class="nq-p-judul">Cara membayar</h2>
        @forelse ($k['rekening'] as $rek)
            <p class="nq-p-rekening"><strong>{{ $rek['nama'] ?? '' }}</strong> <span class="nq-kode">{{ $rek['nomor'] ?? '' }}</span> a.n. {{ $rek['atas_nama'] ?? '' }}</p>
        @empty
            <p class="nq-p-redup">Nomor rekening pondok belum diatur. Silakan hubungi bendahara.</p>
        @endforelse
        @if ($k['kode_unik'] > 0)
            <p class="nq-p-catatan">Akhiri nominal transfer dengan kode unik <strong class="nq-kode">{{ str_pad((string) $k['kode_unik'], 3, '0', STR_PAD_LEFT) }}</strong> agar pembayaran cepat dikenali.</p>
        @endif
    </section>

    @if ($konteks->isWali() && $konteks->user->can('portal.transfer'))
        <section class="nq-portal-kartu nq-p-lebar" id="konfirmasi" aria-labelledby="judul-konfirmasi">
            <h2 id="judul-konfirmasi" class="nq-p-judul">Konfirmasi transfer</h2>
            <p class="nq-p-redup">Unggah bukti transfer; bendahara memverifikasi dalam 1–2 hari kerja.</p>
            <form method="POST" action="{{ route('portal.transfer') }}" enctype="multipart/form-data" class="nq-p-form">
                @csrf
                <label>Untuk
                    <select name="tujuan" required>
                        @foreach ($tujuan as $nilai => $label)
                            <option value="{{ $nilai }}" @selected(old('tujuan', 'tagihan') === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="nq-p-dua">
                    <label>Tanggal transfer
                        <input type="date" name="tanggal_transfer" value="{{ old('tanggal_transfer', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                    </label>
                    <label>Nominal (Rp)
                        <input name="jumlah_transfer" inputmode="numeric" pattern="[0-9.\s]*" value="{{ old('jumlah_transfer') }}" required class="nq-angka" @error('jumlah_transfer') aria-invalid="true" @enderror>
                    </label>
                </div>
                @error('tanggal_transfer') <span class="nq-p-galat">{{ $message }}</span> @enderror
                @error('jumlah_transfer') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <div class="nq-p-dua">
                    <label>Bank pengirim (opsional)<input name="bank_pengirim" value="{{ old('bank_pengirim') }}" maxlength="60"></label>
                    <label>Nama pengirim (opsional)<input name="nama_pengirim" value="{{ old('nama_pengirim') }}" maxlength="120"></label>
                </div>
                <label>Foto/berkas bukti (JPG, PNG, WebP, PDF · maks 5 MB)
                    <input type="file" name="berkas" accept="image/jpeg,image/png,image/webp,application/pdf" required @error('berkas') aria-invalid="true" @enderror>
                </label>
                @error('berkas') <span class="nq-p-galat">{{ $message }}</span> @enderror
                @error('tujuan') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <label>Catatan (opsional)<input name="catatan" value="{{ old('catatan') }}" maxlength="255"></label>
                <button type="submit" class="nq-p-tombol">Kirim konfirmasi</button>
            </form>
        </section>
    @endif

    <section class="nq-portal-kartu" id="riwayat-transfer" aria-labelledby="judul-riwayat">
        <h2 id="judul-riwayat" class="nq-p-judul">Riwayat</h2>
        <ul class="nq-p-daftar">
            @foreach ($k['bukti'] as $b)
                <li class="nq-p-daftar-dua">
                    <div>
                        <strong>{{ $tujuan[$b->tujuan] ?? 'Transfer' }}</strong>
                        <span class="nq-p-redup nq-angka">{{ \Illuminate\Support\Carbon::parse($b->tanggal_transfer)->translatedFormat('j M Y') }}</span>
                        @if ($b->alasan_tolak) <span class="nq-p-redup">Alasan: {{ $b->alasan_tolak }}</span> @endif
                    </div>
                    <div class="nq-p-kanan">
                        <span class="nq-angka">{{ Rupiah::format((int) $b->jumlah_transfer) }}</span>
                        <x-nq.status :jenis="$jenisBukti[$b->status] ?? 'netral'">{{ $labelBukti[$b->status] ?? $b->status }}</x-nq.status>
                    </div>
                </li>
            @endforeach
            @foreach ($k['topup'] as $t)
                <li class="nq-p-daftar-dua">
                    <div><strong>Top-up saldo · {{ $t->nomor }}</strong><span class="nq-p-redup nq-angka">{{ \Illuminate\Support\Carbon::parse($t->created_at)->translatedFormat('j M Y') }}</span></div>
                    <div class="nq-p-kanan">
                        <span class="nq-angka">{{ Rupiah::format((int) $t->jumlah) }}</span>
                        <x-nq.status :jenis="$jenisBukti[$t->status] ?? 'netral'">{{ $labelBukti[$t->status] ?? $t->status }}</x-nq.status>
                    </div>
                </li>
            @endforeach
            @foreach ($k['pembayaran'] as $p)
                <li class="nq-p-daftar-dua">
                    <div><strong>Kwitansi {{ $p->nomor }}</strong><span class="nq-p-redup nq-angka">{{ \Illuminate\Support\Carbon::parse($p->tanggal)->translatedFormat('j M Y') }} · {{ ucfirst($p->metode) }}</span></div>
                    <div class="nq-p-kanan"><span class="nq-angka">{{ Rupiah::format((int) $p->jumlah_diterima) }}</span><x-nq.status jenis="ok">Diterima</x-nq.status></div>
                </li>
            @endforeach
            @if ($k['bukti']->isEmpty() && $k['topup']->isEmpty() && $k['pembayaran']->isEmpty())
                <li><x-nq.empty-state ikon="kosong">Belum ada riwayat pembayaran.</x-nq.empty-state></li>
            @endif
        </ul>
    </section>
@endsection
