{{-- Verifikasi formulir publik (App\Support\Publik\Captcha): soal hitung lokal atau Cloudflare Turnstile + honeypot. --}}
@props(['formulir'])
@php($c = \App\Support\Publik\Captcha::siapkan($formulir))
<div class="nq-madu" aria-hidden="true">
    <label for="situs-web-{{ $formulir }}">Kosongkan isian ini</label>
    <input type="text" id="situs-web-{{ $formulir }}" name="{{ \App\Support\Publik\Captcha::MADU }}" tabindex="-1" autocomplete="off">
</div>
@if ($c['driver'] === 'turnstile')
    <div class="nq-medan">
        <div class="cf-turnstile" data-sitekey="{{ $c['kunci_situs'] }}" data-language="id"></div>
        @error('captcha') <p class="nq-galat">{{ $message }}</p> @enderror
    </div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
@else
    <div class="nq-medan">
        <label for="captcha-{{ $formulir }}">Verifikasi: {{ $c['soal'] }}</label>
        <input type="text" inputmode="numeric" id="captcha-{{ $formulir }}" name="captcha_jawaban" required autocomplete="off"
            @error('captcha') aria-invalid="true" aria-describedby="captcha-galat-{{ $formulir }}" @enderror>
        @error('captcha') <p class="nq-galat" id="captcha-galat-{{ $formulir }}">{{ $message }}</p> @enderror
    </div>
@endif
