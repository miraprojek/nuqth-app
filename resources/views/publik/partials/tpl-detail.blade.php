{{-- Kerangka layar detail untuk foto terbang (terbang.js). Tidak dirender tanpa JS. --}}
<template id="nq-tpl-detail">
    <div class="nq-detail-lapis" role="dialog" aria-modal="true" aria-label="Detail program">
        @include('publik.partials.detail-isi', ['kerangka' => true, 'd' => null])
    </div>
</template>
