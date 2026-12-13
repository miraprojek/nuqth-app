@props(['nama', 'asal'])

<x-filament::callout
    color="danger"
    icon="heroicon-o-eye"
    heading="Anda sedang masuk sebagai {{ $nama }}"
    description="Semua tindakan tercatat atas nama akun ini. Akun asal: {{ $asal }}."
    class="mb-6"
    data-testid="banner-masuk-sebagai"
>
    <x-slot name="footer">
        <form method="POST" action="{{ route('masuk-sebagai.kembali') }}">
            @csrf
            <x-filament::button type="submit" color="danger" size="sm" icon="heroicon-m-arrow-uturn-left">
                Kembali ke akun saya
            </x-filament::button>
        </form>
    </x-slot>
</x-filament::callout>
