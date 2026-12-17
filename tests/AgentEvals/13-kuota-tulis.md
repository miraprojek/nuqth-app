# 13 · Kuota tulis harian habis

Token dengan kuota tulis 1: panggilan tulis kedua ditolak `kuota_tulis`.

```json
{
  "pj": "pembimbing",
  "skop": ["tahfidz:write"],
  "token": {"kuota_tulis_harian": 1},
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"]}, "harap": {"status": "ok"}},
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "murajaah", "entri": ["{setoran}"]}, "harap": {"status": "rejected", "kode_galat": "kuota_tulis"}}
  ],
  "akhir": {"setoran": 1}
}
```
