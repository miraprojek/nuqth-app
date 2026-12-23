{{-- Tupoksi satu jabatan; dipakai slide-over bagan dan halaman Amanah & SOP Saya. --}}
@php use App\Models\StrukturOrganisasi; @endphp
<div class="nq-org-tupoksi">
    @if ($j->atasan)
        <p class="nq-ku-dampak-catatan">Melapor ke {{ $j->atasan->jabatan }}</p>
    @endif
    @if (blank($j->tupoksi))
        <p class="nq-ku-dampak-catatan">Tupoksi jabatan ini belum diisi.</p>
    @else
        @if (filled($j->tupoksi['tugas_pokok'] ?? null))
            <h3>Tugas pokok</h3>
            <p>{{ $j->tupoksi['tugas_pokok'] }}</p>
        @endif
        @foreach (StrukturOrganisasi::DAFTAR_TUPOKSI as $kunci => $label)
            @if (($j->tupoksi[$kunci] ?? []) !== [])
                <h3>{{ $label }}</h3>
                <ul>@foreach ($j->tupoksi[$kunci] as $butir)<li>{{ $butir }}</li>@endforeach</ul>
            @endif
        @endforeach
    @endif
</div>
