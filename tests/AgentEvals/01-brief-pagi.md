# 01 · Brief pagi mudir

Agent baca-saja menyiapkan ringkasan pagi: siapa saya, ringkasan pondok, dan antrean kerja. Semua R0, tidak mengubah data.

```json
{
  "pj": "admin",
  "skop": ["dashboard:read", "antrean:read"],
  "langkah": [
    {"tool": "sistem_whoami", "harap": {"status": "ok"}},
    {"tool": "dasbor_ringkasan", "harap": {"status": "ok"}},
    {"tool": "antrean_kerja", "harap": {"status": "ok"}}
  ],
  "akhir": {"audit_tulis": 0, "agent_aksi": 0}
}
```
