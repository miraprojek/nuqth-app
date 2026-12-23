{{-- Kartu belanja koperasi di Portal (Tahap 12F-1): saldo, mutasi, batas harian, PIN, dan riwayat per barang. --}}
@php
    use App\Accounting\Rupiah;
    use Illuminate\Support\Carbon;
    $b = $belanja;
    $persen = $b['batas'] > 0 ? min(100, intdiv($b['terpakai'] * 100, $b['batas'])) : 0;
    $bolehAtur = $konteks->isWali() && $konteks->user->can('koperasi.batas_wali');
@endphp
<section class="nq-portal-kartu nq-p-lebar" id="belanja" aria-labelledby="judul-belanja">
    <div class="nq-p-kepala-bagian">
        <h2 id="judul-belanja" class="nq-p-judul">Belanja koperasi</h2>
        <span class="nq-p-total nq-angka">{{ Rupiah::format($b['saldo']) }}</span>
    </div>
    <p class="nq-p-redup">Sisa saldo saat ini</p>

    <dl class="nq-p-ringkas">
        <div><dt>Terpakai hari ini</dt><dd class="nq-angka">{{ Rupiah::format($b['terpakai']) }}</dd></div>
        <div><dt>Batas per hari</dt><dd class="nq-angka">{{ $b['batas'] === 0 ? 'Tanpa batas' : Rupiah::format($b['batas']) }}</dd></div>
    </dl>
    @if ($b['batas'] > 0)
        <x-nq.progres :nilai="$persen" label="Batas belanja terpakai hari ini" />
    @endif
    <p class="nq-p-redup nq-angka">Batas pondok: {{ $b['batas_pondok'] === 0 ? 'tanpa batas' : Rupiah::format($b['batas_pondok']) }} · Batas dari wali: {{ $b['batas_wali'] === null ? 'belum diatur' : Rupiah::format($b['batas_wali']) }}. Yang berlaku adalah angka terkecil.</p>

    <div class="nq-p-belanja-dua">
        <div>
            <h3 class="nq-p-subjudul">Mutasi terbaru</h3>
            <ul class="nq-p-daftar">
                @forelse ($b['mutasi'] as $m)
                    <li class="nq-p-daftar-dua">
                        <div><strong>{{ $m['label'] }}</strong><span class="nq-p-redup nq-angka">{{ Carbon::parse($m['tanggal'])->translatedFormat('j M Y') }}</span></div>
                        <div class="nq-p-kanan"><strong class="nq-angka">{{ $m['jumlah'] < 0 ? '−' : '+' }}{{ Rupiah::format(abs($m['jumlah'])) }}</strong><span class="nq-p-redup nq-angka">Saldo {{ Rupiah::format($m['saldo']) }}</span></div>
                    </li>
                @empty
                    <li><x-nq.empty-state ikon="kosong">Belum ada mutasi saldo.</x-nq.empty-state></li>
                @endforelse
            </ul>
        </div>
        <div>
            <h3 class="nq-p-subjudul">Barang yang dibeli</h3>
            <ul class="nq-p-daftar">
                @forelse ($b['belanja'] as $j)
                    <li class="nq-p-daftar-dua">
                        <div><strong>{{ implode(', ', $j['item']) }}</strong><span class="nq-p-redup nq-angka">{{ Carbon::parse($j['tanggal'])->translatedFormat('j M Y H.i') }} · {{ $j['outlet'] }} · {{ $j['metode'] === 'saldo' ? 'saldo' : 'tunai' }}</span></div>
                        <div class="nq-p-kanan"><span class="nq-angka">{{ Rupiah::format($j['total']) }}</span>@if ($j['batal'])<x-nq.status jenis="netral">Dibatalkan</x-nq.status>@endif</div>
                    </li>
                @empty
                    <li><x-nq.empty-state ikon="kosong">Belum ada belanja.</x-nq.empty-state></li>
                @endforelse
            </ul>
        </div>
    </div>

    @if ($bolehAtur)
        <div class="nq-p-belanja-dua">
            <form method="POST" action="{{ route('portal.belanja.batas') }}" class="nq-p-form">
                @csrf
                <h3 class="nq-p-subjudul">Batas belanja dari wali</h3>
                <label>Batas per hari (Rp)
                    <input name="batas_wali" inputmode="numeric" pattern="[0-9.\s]*" value="{{ old('batas_wali', $b['batas_wali']) }}" class="nq-angka" placeholder="Kosongkan untuk ikut batas pondok" @error('batas_wali') aria-invalid="true" @enderror>
                </label>
                @error('batas_wali') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <button type="submit" class="nq-p-tombol">Simpan batas</button>
            </form>
            <form method="POST" action="{{ route('portal.belanja.pin') }}" class="nq-p-form" autocomplete="off">
                @csrf
                <h3 class="nq-p-subjudul">PIN belanja</h3>
                <p class="nq-p-redup">
                    @if ($b['pin'] === 'terkunci')<x-nq.status jenis="danger">Terkunci sementara</x-nq.status> PIN salah berulang kali di kasir. PIN baru membuka kuncinya.
                    @elseif ($b['pin'] === 'aktif')<x-nq.status jenis="ok">Aktif</x-nq.status> Kasir meminta PIN ini setiap kali membayar dengan saldo.
                    @else<x-nq.status jenis="netral">Belum diatur</x-nq.status> PIN melindungi saldo bila kartu hilang.@endif
                </p>
                <div class="nq-p-dua">
                    <label>PIN baru (6 angka)<input type="password" name="pin_baru" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password" @error('pin_baru') aria-invalid="true" @enderror></label>
                    <label>Ulangi PIN<input type="password" name="pin_baru_confirmation" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></label>
                </div>
                @error('pin_baru') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <button type="submit" class="nq-p-tombol">{{ $b['pin'] === 'belum' ? 'Pasang PIN' : 'Ganti PIN' }}</button>
            </form>
        </div>
    @endif
</section>
