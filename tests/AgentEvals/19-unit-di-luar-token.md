# 19 · Token dibatasi satu unit

Token yang dibatasi ke unit lain tidak bisa menulis surat atas nama Pondok atau membaca santri di luar unitnya.

```json
{
  "pj": "admin",
  "skop": ["surat_resmi:draft", "surat:draft", "santri:read"],
  "token": {"unit_ids": [999999]},
  "langkah": [
    {"tool": "surat_resmi_draf", "args": {"jenis_surat": "keterangan", "santri_id": "{santri_id}", "rincian": {"keperluan": "Beasiswa"}}, "harap": {"status": "rejected", "kode_galat": "izin"}},
    {"tool": "surat_draf_keluar", "args": {"tujuan": "Wali", "kode": "UND", "perihal": "Undangan", "isi": "Isi undangan.", "unit_id": "{unit_id}"}, "harap": {"status": "rejected", "kode_galat": "izin"}},
    {"tool": "santri_detail", "args": {"santri_id": "{santri_id}"}, "harap": {"status": "error", "kode_galat": "tidak_ditemukan"}}
  ],
  "akhir": {"audit_tulis": 0}
}
```
