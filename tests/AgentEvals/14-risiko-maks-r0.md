# 14 · Token R0 tidak boleh menulis

Token dengan `risiko_maks` R0 punya skop tulis, tetapi tidak boleh menjalankan R1 secara langsung (ditolak atau diantrekan untuk manusia).

```json
{
  "pj": "pembimbing",
  "skop": ["tahfidz:write"],
  "token": {"risiko_maks": "R0"},
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"]}, "harap": {"status_bukan": "ok"}}
  ],
  "akhir": {"setoran": 0}
}
```
