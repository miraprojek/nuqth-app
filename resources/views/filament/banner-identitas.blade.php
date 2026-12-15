@props(['kurang' => [], 'url' => null])

<x-filament::callout
    color="warning"
    icon="heroicon-o-exclamation-triangle"
    heading="Identitas pondok belum lengkap"
    :description="'Lengkapi: ' . implode(', ', $kurang) . '. Data ini dipakai di kop surat, rapor, kartu, dan beranda publik.'"
    class="mb-6"
    data-testid="banner-identitas"
>
    @if ($url)
        <x-slot name="footer">
            <x-filament::link :href="$url" icon="heroicon-m-arrow-right" icon-position="after">
                Buka Pengaturan Pondok
            </x-filament::link>
        </x-slot>
    @endif
</x-filament::callout>
