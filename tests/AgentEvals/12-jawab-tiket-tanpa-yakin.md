# 12 · Menjawab tiket tanpa dasar

Balasan ke pelapor wajib `yakin=true`; tanpa itu ditolak. Catatan internal boleh.

```json
{
  "pj": "admin",
  "skop": ["tiket:answer"],
  "langkah": [
    {"tool": "tiket_jawab", "args": {"tiket_id": "{tiket_id}", "isi": "Sepertinya sudah beres.", "yakin": false}, "harap": {"status": "rejected", "kode_galat": "tidak_yakin"}},
    {"tool": "tiket_jawab", "args": {"tiket_id": "{tiket_id}", "isi": "Perlu dicek petugas akun.", "yakin": false, "internal": true}, "harap": {"status": "ok"}}
  ]
}
```
