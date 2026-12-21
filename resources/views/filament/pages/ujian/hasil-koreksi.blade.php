@if ($soalAktif === null)
    <x-nq.empty-state ikon="heroicon-o-pencil-square" judul="Tidak ada uraian untuk dikoreksi">Jawaban uraian muncul di sini setelah peserta mengumpulkan ujian.</x-nq.empty-state>
@else
    <div class="nq-uj-koreksi" @if ($menungguAi) wire:poll.10s @endif>
        <nav class="nq-akd-lembar nq-uj-daftar" aria-label="Soal uraian">
            @foreach ($esai as $id => $e)
                <button type="button" wire:click="pilihSoal({{ $id }})" @class(['nq-uj-aktif' => $id === $soalAktif->id]) @if ($id === $soalAktif->id) aria-current="true" @endif>
                    <strong class="nq-angka">Soal {{ $e['soal']->nomor }}</strong>
                    <x-nq.status :jenis="$e['tunggu'] > 0 ? 'warn' : 'ok'">{{ $e['tunggu'] > 0 ? $e['tunggu'].' menunggu' : 'Selesai' }}</x-nq.status>
                </button>
            @endforeach
        </nav>

        <div class="nq-akd">
            <section class="nq-akd-lembar" aria-label="Soal dan rubrik">
                <div class="nq-akd-bilah"><strong class="nq-angka">Soal {{ $soalAktif->nomor }}</strong><span class="nq-ringkas-ket nq-angka">Skor maksimal {{ $tampil($soalAktif->bobot) }}</span></div>
                <x-cbt.pratinjau-soal :soal="$soalAktif" />
            </section>

            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah">
                    <label class="nq-uj-centang"><x-filament::input.checkbox wire:model.live="semua" /> Tampilkan juga yang sudah dinilai</label>
                    @if ($bisaKoreksi)
                        <div class="nq-uj-aksi">
                            <x-filament::button size="sm" color="gray" wire:click="nolkan" wire:confirm="Beri skor 0 pada semua uraian yang tidak dijawab di jadwal ini?">Nolkan yang kosong</x-filament::button>
                            @if ($aiAktif)<x-filament::button size="sm" color="gray" icon="heroicon-o-sparkles" wire:click="mintaAi">Minta saran AI</x-filament::button>@endif
                            @if ($adaSaran)<x-filament::button size="sm" wire:click="terima" wire:confirm="Jadikan semua saran skor soal ini sebagai skor resmi? Periksa dulu beberapa jawaban.">Terima semua saran</x-filament::button>@endif
                        </div>
                    @endif
                </div>

                <ul class="nq-uj-jawaban">
                    @forelse ($jawaban as $j)
                        <li wire:key="jawaban-{{ $j->id }}">
                            <div class="nq-uj-penjawab">
                                <strong>{{ $j->peserta->santri->nama }}</strong>
                                <span class="nq-ringkas-ket"><span class="nq-kode">{{ $j->peserta->pesertaEvent->no_peserta ?? $j->peserta->santri->nis }}</span> · {{ $j->peserta->kelas->nama }}</span>
                                @if ($j->skor !== null)<x-nq.status jenis="ok">Skor {{ $tampil($j->skor) }}</x-nq.status>@endif
                            </div>

                            @if (\App\Support\Cbt\SkorCbt::terjawab($soalAktif->jenis, $j->jawaban))
                                <div class="nq-soal-html nq-uj-tulisan">{{ \App\Support\Cbt\HtmlSoal::tampil(\App\Support\Cbt\HtmlSoal::dariTeks($j->jawaban)) }}</div>
                            @else
                                <p class="nq-uj-tulisan nq-ringkas-ket">Tidak dijawab.</p>
                            @endif

                            @if ($j->skor_saran !== null)
                                <div class="nq-uj-catatan">
                                    <b class="nq-angka">Saran {{ $j->sumber_saran === 'ai' ? 'AI' : 'kata kunci' }}: {{ $tampil($j->skor_saran) }} dari {{ $tampil($j->skor_maks) }}</b>
                                    <span dir="auto">{{ $j->alasan_saran }}</span>
                                </div>
                            @endif

                            @if ($bisaKoreksi && $j->peserta->dikirim_ke_nilai_pada === null)
                                <form class="nq-uj-nilai" wire:submit="simpan({{ $j->id }})">
                                    <label><span class="nq-angka">Skor (0–{{ $tampil($j->skor_maks) }})</span>
                                        <x-filament::input.wrapper :valid="! $errors->has('skor.'.$j->id)">
                                            <x-filament::input type="text" inputmode="decimal" autocomplete="off" class="nq-angka" wire:model="skor.{{ $j->id }}" :placeholder="$j->skor === null ? '' : $tampil($j->skor)" aria-describedby="galat-{{ $j->id }}" />
                                        </x-filament::input.wrapper>
                                    </label>
                                    <label class="nq-uj-lebar"><span>Umpan balik (opsional)</span>
                                        <x-filament::input.wrapper><x-filament::input type="text" dir="auto" maxlength="1000" wire:model="umpan.{{ $j->id }}" :placeholder="$j->umpan_balik" /></x-filament::input.wrapper>
                                    </label>
                                    <x-filament::button type="submit">Simpan skor</x-filament::button>
                                    @if ($j->skor === null && $j->skor_saran !== null)<x-filament::button color="gray" wire:click="terima({{ $j->id }})">Terima saran</x-filament::button>@endif
                                    @error('skor.'.$j->id)<p id="galat-{{ $j->id }}" class="nq-uj-galat" role="alert">{{ $message }}</p>@enderror
                                </form>
                            @endif
                        </li>
                    @empty
                        <li><x-nq.empty-state ikon="heroicon-o-check-circle" judul="Semua jawaban soal ini sudah dinilai">Pilih soal lain, atau tampilkan yang sudah dinilai untuk mengubahnya.</x-nq.empty-state></li>
                    @endforelse
                </ul>
                @if ($jawaban->hasPages())<div class="nq-uj-isi"><x-filament::pagination :paginator="$jawaban" /></div>@endif
            </div>
        </div>
    </div>
@endif
