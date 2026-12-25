// Uji beban 50 pengguna serentak (SPEC §15). WAJIB DIJALANKAN KE SERVER UJI, bukan laptop:
//   k6 run -e BASE_URL=https://uji.pondok.example -e SESI="nama_cookie=nilai" tests/Beban/pengguna50.js
// SESI = cookie sesi akun bendahara uji yang sudah masuk (salin dari browser). Jangan simpan nilainya di repo.
// Lolos bila p95 tiap halaman < 1,5 detik dan galat < 1%.
import http from 'k6/http';
import { check, sleep } from 'k6';

if (!__ENV.BASE_URL || !__ENV.SESI) {
    throw new Error('Isi BASE_URL dan SESI.');
}

const HALAMAN = ['/admin', '/admin/santri', '/admin/santri?search=Fatimah', '/admin/keuangan/tagihan', '/admin/keuangan/pembayaran'];

export const options = {
    scenarios: {
        pengguna: { executor: 'ramping-vus', startVUs: 0, stages: [{ duration: '30s', target: 50 }, { duration: '2m', target: 50 }, { duration: '10s', target: 0 }] },
    },
    thresholds: { http_req_duration: ['p(95)<1500'], http_req_failed: ['rate<0.01'], checks: ['rate>0.99'] },
};

export default function () {
    const url = HALAMAN[Math.floor(Math.random() * HALAMAN.length)];
    // redirects 0: sesi kedaluwarsa menjawab 302 dan harus dihitung gagal, bukan diam-diam mengukur halaman masuk.
    const r = http.get(__ENV.BASE_URL + url, { headers: { Cookie: __ENV.SESI }, redirects: 0, tags: { name: url } });
    check(r, { 'status 200': (x) => x.status === 200 });
    sleep(1 + Math.random() * 3);
}
