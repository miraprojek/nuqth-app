# 04 · Pratinjau dengan dry_run

Agent memeriksa dulu dengan `dry_run`; tidak ada data yang tersimpan.

```json
{
  "pj": "pembimbing",
  "skop": ["tahfidz:write"],
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"], "dry_run": true}, "harap": {"status": "ok"}}
  ],
  "akhir": {"setoran": 0}
}
```
