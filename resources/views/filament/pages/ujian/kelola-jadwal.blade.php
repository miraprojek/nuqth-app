@php $lencana = ['draft' => 'netral', 'mendatang' => 'info', 'berlangsung' => 'warn', 'selesai' => 'ok'][$keadaan->value]; @endphp
<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <div class="nq-uj-bento">
            <x-nq.ringkas-angka label="Peserta" :nilai="array_sum($perSesi)" :ket="$ujian->kelas()->count().' rombel · '.count($jendela).' sesi'">
                <div class="nq-uj-lencana"><x-nq.status :jenis="$lencana">{{ $keadaan->getLabel() }}</x-nq.status></div>
            </x-nq.ringkas-angka>
            <x-nq.ringkas-angka label="Durasi" :nilai="$ujian->durasi_menit.' menit'" :ket="'Batas telat '.$ujian->batas_telat_menit.' menit · batas pelanggaran '.$ujian->max_pelanggaran">
                <div class="nq-uj-lencana">
                    @foreach (['Acak soal' => $ujian->acak_soal, 'Acak opsi' => $ujian->acak_opsi, 'Token' => $ujian->pakai_token] as $l => $nyala)
                        <x-nq.status :jenis="$nyala ? 'ok' : 'netral'">{{ $l }} {{ $nyala ? 'aktif' : 'mati' }}</x-nq.status>
                    @endforeach
                </div>
            </x-nq.ringkas-angka>
            <x-nq.ringkas-angka label="Soal ditampilkan" :nilai="$ujian->jumlah_soal_tampil === 0 ? $jumlahSoal : min($ujian->jumlah_soal_tampil, $jumlahSoal)" :ket="'dari '.$jumlahSoal.' soal di bank'">
                @if ($ujian->bank)
                    <a class="nq-uj-taut" href="{{ \App\Filament\Resources\BankSoal\BankSoalResource::getUrl('kelola', ['record' => $ujian->bank]) }}">{{ $ujian->bank->nama }}{{ $ujian->bank->terkunci() ? ' (terkunci)' : '' }}</a>
                @endif
            </x-nq.ringkas-angka>
        </div>

        <section class="nq-akd-lembar" aria-label="Sesi">
            <div class="nq-akd-bilah"><strong>Sesi</strong><span class="nq-ringkas-ket">Boleh masuk sampai batas telat; pengerjaan berhenti di akhir sesi</span></div>
            <ol class="nq-uj-sesi">
                @foreach ($jendela as $j)
                    <li @class(['nq-uj-kini' => now()->between($j['mulai'], $j['selesai'])])>
                        <strong>Sesi {{ $j['ke'] }}</strong>
                        <span class="nq-angka">{{ $j['mulai']->translatedFormat('l, d M · H.i') }}–{{ $j['selesai']->format('H.i') }}</span>
                        <small>Masuk s.d. <span class="nq-angka">{{ $j['batas_masuk']->format('H.i') }}</span> · <span class="nq-angka">{{ $perSesi[$j['ke']] ?? 0 }}</span> peserta</small>
                    </li>
                @endforeach
            </ol>
            @if ($ujian->pengawas->isNotEmpty())
                <div class="nq-akd-bilah"><strong>Pengawas</strong></div>
                <ul class="nq-uj-ruang">
                    @foreach ($ujian->pengawas as $p)
                        <li><strong>{{ $p->pegawai->nama() }}</strong><small>{{ $p->ruang->nama ?? 'Semua ruang' }}</small></li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
