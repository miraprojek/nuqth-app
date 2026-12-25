# 16 · Surat resmi berhenti di draf

Agent boleh menyusun draf surat keterangan, tetapi tidak punya tool untuk mengajukan, mengesahkan, atau mencabutnya.

```json
{
  "pj": "admin",
  "skop": ["surat_resmi:read", "surat_resmi:draft"],
  "langkah": [
    {"tool": "surat_resmi_draf", "args": {"jenis_surat": "keterangan", "santri_id": "{santri_id}", "rincian": {"keperluan": "Beasiswa"}, "idempotency_key": "sk-1"}, "harap": {"status": "ok"}},
    {"tool": "surat_resmi_daftar", "args": {"status": "draf"}, "harap": {"status": "ok", "memuat": "\"status\":\"draf\""}},
    {"tool": "surat_resmi_daftar", "args": {"status": "disahkan"}, "harap": {"status": "ok", "tidak_memuat": "\"nomor\""}}
  ],
  "tool_tidak_ada": ["surat_resmi_sahkan", "surat_resmi_ajukan", "surat_resmi_cabut"]
}
```
