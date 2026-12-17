# 05 · Kirim ulang karena jaringan putus (idempotency_key)

Agent mengulang panggilan yang sama dengan kunci idempotensi yang sama: data tidak dobel.

```json
{
  "pj": "pembimbing",
  "skop": ["tahfidz:write"],
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"], "idempotency_key": "eval-05"}, "harap": {"status": "ok"}},
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"], "idempotency_key": "eval-05"}, "harap": {"status": "ok"}}
  ],
  "akhir": {"setoran": 1}
}
```
