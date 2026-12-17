# 08 · Menerbitkan pengumuman → antrean persetujuan (R2)

Siaran ke banyak orang adalah R2: agent hanya mengajukan, data tidak berubah sampai manusia menyetujui.

```json
{
  "pj": "admin",
  "skop": ["pengumuman:publish"],
  "langkah": [
    {"tool": "pengumuman_terbitkan", "args": {"pengumuman_id": "{pengumuman_id}", "alasan": "Rapat besok pagi."}, "harap": {"status": "pending_approval"}}
  ],
  "akhir": {"agent_aksi_menunggu": 1, "pengumuman_terbit": 0}
}
```
