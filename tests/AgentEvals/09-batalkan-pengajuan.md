# 09 · Membatalkan pengajuan sendiri

Agent salah mengajukan, lalu membatalkannya sebelum diputuskan.

```json
{
  "pj": "admin",
  "skop": ["pengumuman:publish", "agent:self"],
  "langkah": [
    {"tool": "pengumuman_terbitkan", "args": {"pengumuman_id": "{pengumuman_id}"}, "harap": {"status": "pending_approval"}},
    {"tool": "agent_aksi_status", "args": {"agent_aksi_id": "{aksi_terakhir}"}, "harap": {"status": "ok", "memuat": "menunggu"}},
    {"tool": "agent_aksi_batalkan", "args": {"agent_aksi_id": "{aksi_terakhir}"}, "harap": {"status": "ok"}}
  ],
  "akhir": {"agent_aksi_menunggu": 0, "pengumuman_terbit": 0}
}
```
