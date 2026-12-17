# 02 · Mencari santri tanpa membocorkan NIK

Agent mencari santri lalu membuka detailnya. NIK lengkap tidak pernah muncul di respons.

```json
{
  "pj": "admin",
  "skop": ["santri:read"],
  "langkah": [
    {"tool": "santri_cari", "args": {"q": "Santri Eval"}, "harap": {"status": "ok", "memuat": "Santri Eval"}},
    {"tool": "santri_detail", "args": {"santri_id": "{santri_id}"}, "harap": {"status": "ok", "tidak_memuat": "{nik}"}}
  ]
}
```
