{{-- Aktivasi Web Push di peramban ini (D-095). Kunci publik VAPID aman ditampilkan; kunci privat hanya di server. --}}
@php($kunci = (string) config('services.webpush.public_key'))
<div x-data="{
        keadaan: 'memeriksa',
        pesan: '',
        async init() {
            if (! ('serviceWorker' in navigator) || ! ('PushManager' in window)) { this.keadaan = 'tidak_didukung'; return; }
            if (! @js($kunci !== '')) { this.keadaan = 'belum_diatur'; return; }
            const reg = await navigator.serviceWorker.register('/sw-nuqth.js');
            this.keadaan = (await reg.pushManager.getSubscription()) ? 'aktif' : 'mati';
        },
        b64(s) { const p = '='.repeat((4 - s.length % 4) % 4); const r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map(c => c.charCodeAt(0))); },
        async kirim(sub, hapus) {
            const r = await fetch(@js(route('filament.admin.notifikasi.langganan')), { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                body: JSON.stringify({ ...sub.toJSON(), hapus }) });
            const d = await r.json(); this.pesan = d.message || '';
            return r.ok;
        },
        async aktifkan() {
            if (await Notification.requestPermission() !== 'granted') { this.pesan = 'Izin notifikasi ditolak di peramban.'; return; }
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: this.b64(@js($kunci)) });
            if (await this.kirim(sub, false)) this.keadaan = 'aktif';
        },
        async matikan() {
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();
            if (sub) { await this.kirim(sub, true); await sub.unsubscribe(); }
            this.keadaan = 'mati';
        },
    }" class="space-y-3 text-sm">
    <p x-show="keadaan === 'memeriksa'">Memeriksa peramban…</p>
    <p x-show="keadaan === 'tidak_didukung'" x-cloak>✗ Peramban ini tidak mendukung notifikasi push. Pada iPhone, pasang aplikasi ke layar utama terlebih dulu.</p>
    <p x-show="keadaan === 'belum_diatur'" x-cloak>⚠ Kunci VAPID belum diatur. Admin server menjalankan <code class="nq-kode">php artisan notifikasi:vapid</code> lalu mengisi .env.</p>
    <div x-show="keadaan === 'mati'" x-cloak class="flex items-center gap-3">
        <span>○ Belum aktif di peramban ini.</span>
        <x-filament::button size="sm" x-on:click="aktifkan()">Aktifkan</x-filament::button>
    </div>
    <div x-show="keadaan === 'aktif'" x-cloak class="flex items-center gap-3">
        <span>✓ Aktif di peramban ini.</span>
        <x-filament::button size="sm" color="gray" x-on:click="matikan()">Matikan</x-filament::button>
    </div>
    <p x-show="pesan" x-text="pesan" class="text-gray-600"></p>
</div>
