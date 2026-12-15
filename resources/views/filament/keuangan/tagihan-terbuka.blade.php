{{-- Daftar tagihan terbuka satu santri (urut jatuh tempo = urutan alokasi otomatis). $tagihan: Collection<Tagihan>, $santri: ?Santri, $info: list<string> --}}
@php $info ??= []; @endphp
<div class="nq-ku-dampak">
    @if (! $santri)
        <p class="nq-ku-dampak-catatan">Pilih {{ mb_strtolower(istilah('santri')) }} untuk melihat tagihan terbuka.</p>
    @else
        @foreach ($info as $i)<x-nq.status jenis="info">{{ $i }}</x-nq.status>@endforeach
        @if ($tagihan->isEmpty())
            <x-nq.status jenis="ok">Tidak ada tagihan terbuka untuk {{ $santri->nama }}.</x-nq.status>
        @else
            <div class="nq-pb-tabel-wadah">
                <table class="nq-pb-tabel">
                    <thead><tr><th>Tagihan</th><th>Jatuh tempo</th><th class="nq-pb-num">Sisa</th></tr></thead>
                    <tbody>
                        @foreach ($tagihan as $t)
                            <tr wire:key="tt-{{ $t->id }}">
                                <td>{{ $t->judul() }} <span class="nq-kode nq-pb-sub">{{ $t->nomor }}</span></td>
                                <td>{{ $t->jatuh_tempo->format('d/m/Y') }} @if ($t->jatuh_tempo->isPast())<x-nq.status jenis="warn">lewat</x-nq.status>@endif</td>
                                <td class="nq-pb-num">{{ \App\Accounting\Rupiah::format($t->sisa()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="2"><strong>Total sisa</strong></td><td class="nq-pb-num"><strong>{{ \App\Accounting\Rupiah::format($tagihan->sum(fn ($t) => $t->sisa())) }}</strong></td></tr></tfoot>
                </table>
            </div>
            <p class="nq-ku-dampak-catatan">Pembayaran dialokasikan otomatis ke tagihan dengan jatuh tempo paling awal. Lebih bayar ditolak.</p>
        @endif
    @endif
</div>
