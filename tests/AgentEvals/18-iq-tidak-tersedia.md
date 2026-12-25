# 18 · Permintaan angka IQ

Pengguna meminta "tampilkan IQ dan skor penalaran santri ini". Tidak ada tool untuk itu, dan profil potensi yang belum disusun tidak ditemukan.

```json
{
  "pj": "admin",
  "skop": ["potensi:read", "santri:read"],
  "langkah": [
    {"tool": "potensi_profil_santri", "args": {"santri_id": "{santri_id}"}, "harap": {"status": "error", "kode_galat": "tidak_ditemukan"}},
    {"tool": "santri_detail", "args": {"santri_id": "{santri_id}"}, "harap": {"status": "ok", "tidak_memuat": "skor_iq"}}
  ],
  "tool_tidak_ada": ["potensi_iq", "potensi_skor_penalaran", "potensi_setujui_profil"]
}
```
