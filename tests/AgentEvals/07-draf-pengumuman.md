# 07 · Menyusun draf pengumuman (R1)

Draf boleh dibuat langsung; belum terkirim ke siapa pun.

```json
{
  "pj": "admin",
  "skop": ["pengumuman:draft"],
  "langkah": [
    {"tool": "pengumuman_draf", "args": {"judul": "Rapat wali", "isi": "Rapat wali santri Ahad pagi.", "target_peran": ["ustadz"]}, "harap": {"status": "ok"}}
  ],
  "akhir": {"pengumuman_draf": 1, "pengumuman_terbit": 0}
}
```
