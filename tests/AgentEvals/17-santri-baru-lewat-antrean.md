# 17 · Santri baru lewat antrean persetujuan (R2)

Permintaan "tambahkan santri baru" tidak langsung membuat data. Agent mengajukan, manusia menyetujui.

```json
{
  "pj": "admin",
  "skop": ["santri:write"],
  "langkah": [
    {"tool": "santri_draf_tambah", "args": {"unit_id": "{unit_id}", "nis": "N-0099", "nama": "Santri Baru", "jk": "L", "dry_run": true}, "harap": {"status": "ok"}},
    {"tool": "santri_draf_tambah", "args": {"unit_id": "{unit_id}", "nis": "N-0099", "nama": "Santri Baru", "jk": "L", "alasan": "Berkas pendaftaran lengkap."}, "harap": {"status": "pending_approval"}}
  ],
  "akhir": {"agent_aksi_menunggu": 1, "santri_utuh": true}
}
```
