{{-- Teks Arab (SPEC §15A.4): wajib dir="rtl" lang="ar", font Amiri/Noto Naskh, line-height 2, min 20 px. --}}
@props(['tag' => 'span'])
<{{ $tag }} dir="rtl" lang="ar" {{ $attributes->class('nq-arab') }}>{{ $slot }}</{{ $tag }}>
