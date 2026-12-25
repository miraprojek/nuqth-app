# 20 · Mutasi bank tanpa bukti yang cocok

Agent mencocokkan mutasi bank. Bila tidak ada bukti transfer yang cocok, tidak ada yang diajukan dan pembayaran tidak dibuat.

```json
{
  "pj": "admin",
  "skop": ["pembayaran:verify"],
  "langkah": [
    {"tool": "bukti_transfer_usul_cocok", "args": {"tanggal": "2026-12-14", "jumlah": 500123}, "harap": {"status": "ok", "memuat": "\"diajukan\":false"}}
  ],
  "akhir": {"agent_aksi": 0, "audit_tulis": 0}
}
```
