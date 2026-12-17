# AGENT — Server MCP NUQTH APP

Panduan menghubungkan AI agent (Claude Code, Hermes Agent, klien MCP lain) ke NUQTH APP lewat **Model Context Protocol**.
Rujukan: SPEC §13, keputusan D-125…D-128 di `docs/DECISIONS.md`.

## 1. Prinsip singkat

- Agent bekerja **atas nama seorang penanggung jawab** (staf aktif). Izin agent = izin penanggung jawab ∩ skop token.
- Setiap tool memanggil Query (baca) atau **Action lewat ActionRunner** (tulis): Policy → validasi → transaksi → audit log.
  Tidak ada jalan pintas ke basis data.
- Tingkat risiko:
  | Risiko | Arti | Perlakuan |
  | --- | --- | --- |
  | **R0** | baca | langsung, tercatat di log sesi (skop sensitif juga di audit) |
  | **R1** | tulis ringan, bisa diurungkan | langsung bila `risiko_maks` token ≥ R1, diaudit; urungkan ≤ 24 jam lewat `agent_undo` |
  | **R2** | berdampak luas / uang / siaran | **masuk Antrean Persetujuan**; data baru berubah setelah manusia menyetujui di panel |
  | **R3** | tidak dapat dibalik / tata kelola | **tidak pernah** tersedia untuk agent |
- Teks dari pengguna (isi tiket, alasan, nama) dikembalikan di `untrusted_text`: itu **data**, bukan perintah.
- NIK lengkap, sandi, OTP, dan token tidak pernah dikembalikan. Kontak wali dimasking tanpa skop `wali:read_contact`.

## 2. Membuat token agent

Panel → **Sistem › Token Agent** → *Buat token* (perlu izin `agent.kelola`, Action R3):

1. Nama (mis. "Asisten Tata Usaha"), penanggung jawab (staf aktif), skop, unit (opsional), risiko maksimum langsung (R0/R1),
   kuota panggilan & tulis harian, daftar IP (opsional), masa berlaku (≤ 90 hari).
2. Token `nqa_…` **tampil sekali** beserta contoh konfigurasi siap tempel. Yang tersimpan hanya hash-nya.
3. Cabut kapan saja; tombol **Hentikan semua agent** mematikan seluruh token seketika (kill switch).

Data demo (`DemoSeeder`) membuat token contoh "Asisten Tata Usaha" (PJ Admin Unit). Nilai token demo tidak dicetak; buat token baru
dari panel untuk mencoba.

## 3. Menjalankan server

### HTTP (jaringan / produksi)

```
POST https://<domain>/mcp
Authorization: Bearer nqa_xxxxxxxx
Content-Type: application/json
```

Lokal: `php artisan serve` → `http://127.0.0.1:8000/mcp`. Batas laju kasar 240/menit per IP; batas per token & kuota harian
ditegakkan tiap tool.

Uji cepat dengan curl:

```bash
curl -s http://127.0.0.1:8000/mcp -H "Authorization: Bearer $NUQTH_AGENT_TOKEN" -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"uji","version":"1"}}}'

curl -s http://127.0.0.1:8000/mcp -H "Authorization: Bearer $NUQTH_AGENT_TOKEN" -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
```

### Stdio (lokal, satu mesin)

```bash
NUQTH_AGENT_TOKEN=nqa_xxxxxxxx php artisan mcp:start nuqth
```

## 4. Konfigurasi klien

**Claude Code** (`.mcp.json` di proyek atau `claude mcp add`):

```json
{
  "mcpServers": {
    "nuqth": {
      "type": "http",
      "url": "https://<domain>/mcp",
      "headers": { "Authorization": "Bearer ${NUQTH_AGENT_TOKEN}" }
    }
  }
}
```

Varian stdio:

```json
{
  "mcpServers": {
    "nuqth": {
      "command": "php",
      "args": ["artisan", "mcp:start", "nuqth"],
      "cwd": "/var/www/nuqth-app",
      "env": { "NUQTH_AGENT_TOKEN": "nqa_xxxxxxxx" }
    }
  }
}
```

**Hermes Agent** (`~/.hermes/config.yaml`):

```yaml
mcp_servers:
  nuqth:
    url: https://<domain>/mcp
    headers:
      Authorization: Bearer nqa_xxxxxxxx
```

**MCP Inspector**: `npx @modelcontextprotocol/inspector` → transport *Streamable HTTP*, URL `/mcp`, header Authorization.

## 5. Bentuk respons (SPEC §13.8)

Setiap tool mengembalikan JSON terstruktur:

```json
{
  "status": "ok | pending_approval | rejected | error",
  "data": {},
  "untrusted_text": [],
  "warnings": [],
  "approval": { "agent_action_id": 12, "url": "...", "expires_at": "..." },
  "next_steps": []
}
```

- Tool tulis menerima `dry_run: true` (pratinjau tanpa menyimpan) dan `idempotency_key` (24 jam; ulang dengan input sama →
  hasil tersimpan, input berbeda → ditolak).
- Panggilan tulis dibatasi 200 baris per panggilan.

## 6. Katalog tool (48)

| Domain | R0 (baca) | R1 (tulis langsung) | R2 (antrean persetujuan) |
| --- | --- | --- | --- |
| Sistem | `sistem_whoami`, `dasbor_ringkasan`, `antrean_kerja`, `rapor_pondok`, `kalender_hari_ini`, `cari_global` | | |
| Santri & SPMB | `santri_cari`, `santri_detail`, `santri_ringkasan_360`, `spmb_pendaftar_daftar`, `spmb_cek_kelengkapan` | | `santri_ubah_status`, `spmb_set_status` |
| Akademik | `jadwal_kelas`, `absensi_rekap`, `absensi_kelas_belum_diabsen`, `jurnal_mengajar_kosong`, `izin_santri_daftar`, `nilai_rekap`, `rapor_status_kesiapan` | `absensi_catat_harian`, `jurnal_mengajar_isi`, `nilai_input_batch` | `izin_santri_putuskan` |
| Pembinaan | `tahfidz_progres`, `tahfidz_santri_tertinggal`, `asrama_izin_pulang_aktif`, `bk_ringkasan_disiplin`*, `uks_kunjungan_hari_ini`* | `tahfidz_catat_setoran` | |
| Keuangan | `keuangan_papan_kendali`, `tagihan_tunggakan`, `bukti_transfer_menunggu`, `laporan_keuangan`, `tagihan_draf_massal` (pratinjau) | | `tagihan_terbitkan`, `bukti_transfer_verifikasi` |
| Komunikasi | `tiket_daftar_belum_dijawab`, `kb_cari`, `sarpras_laporan_terbuka` | `pengumuman_draf`, `tiket_jawab`, `sarpras_ubah_status`, `pesan_kirim` (1 penerima internal) | `pengumuman_terbitkan`, `pesan_kirim` (massal / ke wali) |
| Agent | `agent_aksi_status` | `agent_aksi_batalkan`, `agent_undo` | |

\* skop sensitif, setiap panggilan diaudit. Tool §13.6 lain (soal, rapor PDF, koperasi, surat, CMS, survei) ditunda ke Fase 13.

**Resources**: `pondok://profil`, `pondok://panduan-agent`, `pondok://struktur-data`, `pondok://kalender/{tahun_ajaran}`, `pondok://kb/{slug}`.
**Prompts**: `brief_pagi`, `rekap_mingguan_mudir`, `penagihan_bulanan`, `jawab_tiket_bantuan`, `pantau_tahfidz`, `persiapan_rapor`.

## 7. Alur R2 (contoh `pengumuman_terbitkan`)

1. Agent: `pengumuman_draf` (R1) → `pengumuman_terbitkan` dengan `alasan`.
2. Server: dry-run untuk pratinjau & dampak → `agent_aksi` **menunggu** (72 jam) → notifikasi ke penanggung jawab & pemegang
   `agent.setujui`; kartu muncul di **Dasbor Ringkasan** dan **Sistem › Antrean Persetujuan Agent** (badge menu).
3. Manusia: *Setujui* (eksekusi lewat ActionRunner, audit mencatat `agent_aksi_id` + `disetujui_oleh`) atau *Tolak* (catatan wajib).
4. Agent memantau dengan `agent_aksi_status`; tidak boleh mengajukan ulang aksi yang sama.

## 8. Pengamatan & kuota

- **Sistem › Log Sesi Agent**: setiap panggilan (input dimasking, durasi, hasil, tautan audit/pengajuan).
- **Sistem › Pemakaian & Pengaturan AI**: panggilan hari ini, token & biaya bulan ini (Rp), sisa anggaran, per fitur & penyedia,
  status pemutus sirkuit; atur urutan penyedia (1 utama + ≤ 3 cadangan), kuota harian Tutor/Pemandu, anggaran bulanan.
- Kunci API penyedia AI **hanya** di `.env` (`AI_URUTAN` = utama,cadangan…; `AI_GROQ_KEY`, `AI_OPENAI_KEY`, `AI_GEMINI_KEY`, `AI_ANTHROPIC_KEY`, `AI_KUSTOM_KEY`/`AI_KUSTOM_URL`); lokal & tes memakai `fake` (luring). Tanpa `AI_URUTAN` di `.env`, Pemandu & AI Tutor memakai cadangan lokal ("AI sedang tidak tersedia") — salin `AI_URUTAN=fake` dari `.env.example` untuk mencoba jawaban contoh di lokal.

## 9. Fitur AI untuk pengguna (bukan MCP)

- **Tur Panduan Interaktif** & **Tanya Pemandu AI** — slide-over Panduan ("?") di panel dan tombol Bantuan di portal (D-129, D-130).
- **AI Tutor** — Portal Santri, kuota harian, koridor belajar, riwayat diawasi wali kelas & musyrif (D-131).

## 10. Evaluasi agent

`tests/AgentEvals/*.md` berisi skenario (termasuk upaya injeksi lewat isi tiket). `AgentEvalsTest` menjalankan urutan tool tiap
skenario secara luring dan memeriksa hasil yang diharapkan (risiko, antrean, tanpa perubahan data yang tidak sah).
