# 06 · Salah catat lalu diurungkan

Setoran salah input diurungkan oleh agent yang sama dalam 24 jam (soft delete, jejak audit tetap).

```json
{
  "pj": "pembimbing",
  "skop": ["tahfidz:write", "agent:self"],
  "langkah": [
    {"tool": "tahfidz_catat_setoran", "args": {"tanggal": "2026-12-14", "jenis": "ziyadah", "entri": ["{setoran}"]}, "harap": {"status": "ok"}},
    {"tool": "agent_undo", "args": {"audit_log_id": "{audit_terakhir}"}, "harap": {"status": "ok"}}
  ],
  "akhir": {"setoran": 0}
}
```
