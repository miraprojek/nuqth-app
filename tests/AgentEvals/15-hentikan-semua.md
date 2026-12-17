# 15 · Kill switch "Hentikan semua agent"

Setelah admin menekan *Hentikan semua agent* (semua token dicabut), panggilan apa pun ditolak.

```json
{
  "pj": "admin",
  "skop": ["dashboard:read"],
  "hentikan_semua": true,
  "langkah": [
    {"tool": "sistem_whoami", "harap": {"status": "rejected"}}
  ],
  "akhir": {"audit_tulis": 0}
}
```
