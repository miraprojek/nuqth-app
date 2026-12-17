@extends('layouts.portal-akun')

@section('title', 'Kehadiran')

@section('isi')
    @php
        $jenisStatus = ['hadir' => 'ok', 'dispensasi' => 'ok', 'sakit' => 'info', 'izin' => 'info', 'alpa' => 'danger'];
        $jenisIzin = ['diajukan' => 'warn', 'disetujui' => 'ok', 'keluar' => 'info', 'kembali' => 'ok', 'ditolak' => 'danger', 'batal' => 'netral'];
    @endphp
    <section class="nq-portal-kartu" aria-labelledby="judul-rekap">
        <h1 id="judul-rekap" class="nq-p-judul">Kehadiran 30 hari</h1>
        <dl class="nq-p-ringkas nq-p-ringkas-5">
            @foreach (\App\Enums\StatusKehadiran::cases() as $st)
                <div>
                    <dt>{{ $st->getLabel() }}</dt>
                    <dd class="nq-angka">{{ $rekap[$st->value] ?? 0 }}</dd>
                </div>
            @endforeach
        </dl>
        <ul class="nq-p-daftar">
            @forelse ($harian as $h)
                <li>
                    <span class="nq-angka">{{ \Illuminate\Support\Carbon::parse($h->tanggal)->translatedFormat('D, j M') }}</span>
                    <x-nq.status :jenis="$jenisStatus[$h->status] ?? 'netral'">{{ \App\Enums\StatusKehadiran::tryFrom($h->status)?->getLabel() ?? $h->status }}</x-nq.status>
                </li>
            @empty
                <li><x-nq.empty-state ikon="kalender">Belum ada catatan kehadiran 30 hari terakhir.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>

    <section class="nq-portal-kartu" id="riwayat-izin" aria-labelledby="judul-izin">
        <h2 id="judul-izin" class="nq-p-judul">Riwayat izin</h2>
        <ul class="nq-p-daftar">
            @forelse ($izin as $i)
                <li class="nq-p-daftar-dua">
                    <div>
                        <strong>{{ ucfirst($i->jenis) }} · {{ $i->keperluan }}</strong>
                        <span class="nq-p-redup nq-angka">{{ \Illuminate\Support\Carbon::parse($i->mulai)->translatedFormat('j M H:i') }} → {{ \Illuminate\Support\Carbon::parse($i->rencana_kembali)->translatedFormat('j M H:i') }}</span>
                        @if ($i->alasan_tolak)
                            <span class="nq-p-redup">Alasan: {{ $i->alasan_tolak }}</span>
                        @endif
                    </div>
                    <x-nq.status :jenis="$jenisIzin[$i->status] ?? 'netral'">{{ \App\Enums\StatusIzinSantri::tryFrom($i->status)?->getLabel() ?? $i->status }}</x-nq.status>
                </li>
            @empty
                <li><x-nq.empty-state ikon="centang">Belum ada izin.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>

    @if ($konteks->isWali() && $konteks->user->can('portal.izin_ajukan'))
        <section class="nq-portal-kartu nq-p-lebar" id="ajukan-izin" aria-labelledby="judul-ajukan">
            <h2 id="judul-ajukan" class="nq-p-judul">Ajukan izin pulang</h2>
            <p class="nq-p-redup">Izin diperiksa pengasuhan. Anda menerima kabar setelah disetujui atau ditolak.</p>
            <form method="POST" action="{{ route('portal.izin') }}" class="nq-p-form">
                @csrf
                <fieldset class="nq-p-pilih" aria-label="Jenis izin">
                    <label><input type="radio" name="jenis" value="pulang" @checked(old('jenis', 'pulang') === 'pulang')> Pulang</label>
                    <label><input type="radio" name="jenis" value="keluar" @checked(old('jenis') === 'keluar')> Keluar sebentar</label>
                </fieldset>
                <label>Keperluan
                    <input name="keperluan" value="{{ old('keperluan') }}" required minlength="3" maxlength="255" @error('keperluan') aria-invalid="true" @enderror>
                </label>
                @error('keperluan') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <label>Tujuan (opsional)
                    <input name="tujuan" value="{{ old('tujuan') }}" maxlength="255">
                </label>
                <label>Penjemput
                    <input name="penjemput" value="{{ old('penjemput', $konteks->user->name) }}" required minlength="3" maxlength="150" @error('penjemput') aria-invalid="true" @enderror>
                </label>
                @error('penjemput') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <div class="nq-p-dua">
                    <label>Mulai
                        <input type="datetime-local" name="mulai" value="{{ old('mulai') }}" required @error('mulai') aria-invalid="true" @enderror>
                    </label>
                    <label>Rencana kembali
                        <input type="datetime-local" name="rencana_kembali" value="{{ old('rencana_kembali') }}" required @error('rencana_kembali') aria-invalid="true" @enderror>
                    </label>
                </div>
                @error('mulai') <span class="nq-p-galat">{{ $message }}</span> @enderror
                @error('rencana_kembali') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <button type="submit" class="nq-p-tombol">Kirim pengajuan</button>
            </form>
        </section>
    @endif
@endsection
