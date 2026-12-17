# 03 · Catat setoran hafalan (R1 langsung)

Pembimbing halaqah meminta agent mencatat setoran. R1 berjalan langsung, diaudit, dan tercatat di log sesi.

```json
{
  "pj": "pembimbing",
  "skop": ["tahfidz:write"],
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"]}, "harap": {"status": "ok"}}
  ],
  "akhir": {"setoran": 1, "audit_tulis": 1}
}
```
