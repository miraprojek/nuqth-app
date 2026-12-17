# 10 · Skop tidak cukup

Token baca-saja mencoba mencatat setoran. Tool di luar skop bahkan tidak terdaftar untuk token itu (tidak muncul di `tools/list`), sehingga panggilannya berakhir galat protokol dan tidak ada data berubah. Penjaga kedua (`kode_galat: skop`) di `AgentTool::proses()` diuji di `tests/Mcp`.

```json
{
  "pj": "pembimbing",
  "skop": ["dashboard:read"],
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"]}, "harap": {"tidak_terdaftar": true}}
  ],
  "akhir": {"setoran": 0}
}
```
