<?php

namespace Database\Seeders;

use App\Actions\Absensi\PutuskanIzinSantri;
use App\Actions\Action;
use App\Actions\Agent\BuatTokenAgent;
use App\Actions\Agent\PutuskanAksiAgent;
use App\Actions\Ai\TanyaTutor;
use App\Actions\Akun\CatatProgresTur;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Komunikasi\Pengumuman\TerbitkanPengumuman;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Integrations\Ai\PenyediaPalsu;
use App\Mcp\AgentKonteks;
use App\Models\AgentAksi;
use App\Models\AgentLogSesi;
use App\Models\AgentToken;
use App\Models\AiPemakaian;
use App\Models\AiTutorSesi;
use App\Models\IzinSantri;
use App\Models\Santri;
use App\Models\TurProgres;
use App\Models\Unit;
use App\Models\User;
use App\Support\Peran;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data demo Fase 12 (D-125…D-131): token agent "Asisten Tata Usaha" (PJ admin unit), aksi R2 menunggu / dieksekusi /
 * ditolak lewat ANTREAN SUNGGUHAN (Actor agent → ActionRunner → AntreanAgent → PutuskanAksiAgent), log sesi,
 * pemakaian AI 14 hari, sesi AI Tutor santri demo (termasuk teks Arab & satu sesi ditandai), dan status tur.
 * Driver AI dipaksa `fake` selama seed sehingga luring. Nilai token TIDAK pernah dicetak/disimpan polos. Idempoten.
 */
class DemoAgentSeeder extends Seeder
{
    private const NAMA_TOKEN = 'Asisten Tata Usaha';

    public function run(): void
    {
        if (AgentToken::query()->where('nama', self::NAMA_TOKEN)->exists()) {
            return;
        }

        $tmi = Unit::query()->withoutGlobalScopes()->where('kode', 'TMI')->firstOrFail();
        $admin = $this->akun(Peran::SUPER_ADMIN, (string) config('nuqth.demo.admin_email'));
        $pj = $this->akun('admin_unit', 'admin-unit@nuqth.test');
        $urutanAsli = config('nuqth_ai.urutan_bawaan');
        config(['nuqth_ai.urutan_bawaan' => ['fake']]);
        PenyediaPalsu::reset();

        $token = $this->token($admin, $pj, $tmi);
        $this->antreanR2($token, $admin, $pj, $tmi);
        $this->logSesi($token);
        $this->pemakaianAi($pj, $token);
        $this->tutor();
        $this->tur($admin);

        config(['nuqth_ai.urutan_bawaan' => $urutanAsli]);
        AgentKonteks::lupakan();
    }

    private function token(User $admin, User $pj, Unit $tmi): AgentToken
    {
        $id = $this->jalankan(BuatTokenAgent::class, Actor::fromUser($admin), [
            'nama' => self::NAMA_TOKEN,
            'penanggung_jawab_id' => $pj->id,
            'skop' => ['dashboard:read', 'antrean:read', 'santri:read', 'akademik:read', 'tahfidz:read', 'tahfidz:write', 'asrama:read',
                'izin_santri:decide', 'komunikasi:read', 'pengumuman:draft', 'pengumuman:publish', 'tiket:answer', 'sarpras:read'],
            'unit_ids' => [$tmi->id],
            'risiko_maks' => Risk::R1->value,
            'kuota_panggilan_harian' => 500,
            'kuota_tulis_harian' => 50,
            'masa_hari' => 90,
        ])->data['id'];

        return AgentToken::query()->findOrFail($id);
    }

    /** Dua pengajuan menunggu, satu dieksekusi, satu ditolak — semuanya melalui ActionRunner + AntreanAgent. */
    private function antreanR2(AgentToken $token, User $admin, User $pj, Unit $tmi): void
    {
        $konteks = AgentKonteks::dariToken($token, '127.0.0.1', 'Demo MCP Client');
        AgentKonteks::pasang($konteks);
        $agent = $konteks->actor;

        $draf = fn (string $judul, string $isi): int => (int) $this->jalankan(SimpanPengumuman::class, $agent, [
            'judul' => $judul, 'isi' => $isi, 'target' => ['unit_ids' => [$tmi->id], 'wali' => true], 'kanal' => ['inapp'],
        ])->data['id'];

        // 1) Menunggu: terbitkan pengingat tunggakan (siaran ke wali).
        $konteks->tool = 'pengumuman_terbitkan';
        $konteks->alasan = 'Banyak tagihan SPP bulan ini belum lunas; pengingat sopan ke wali sebelum jatuh tempo.';
        $konteks->ringkasan = 'Terbitkan pengumuman "Pengingat Pembayaran SPP" ke wali santri TMI';
        $this->ajukan(TerbitkanPengumuman::class, $agent, ['pengumuman_id' => $draf('Pengingat Pembayaran SPP',
            'Assalamu\'alaikum. Mengingatkan pembayaran SPP bulan ini jatuh tempo tanggal 10. Jazakumullah khairan.')]);

        // 2) Menunggu: putuskan izin pulang yang diajukan.
        $izin = IzinSantri::query()->withoutGlobalScopes()->where('status', 'diajukan')->first();
        if ($izin instanceof IzinSantri) {
            $konteks->tool = 'izin_santri_putuskan';
            $konteks->alasan = 'Wali sudah konfirmasi lewat tiket; jadwal kepulangan sesuai kalender.';
            $konteks->ringkasan = "Setujui izin {$izin->jenis->value} {$izin->santri->nama}".($izin->nomor ? " ({$izin->nomor})" : '');
            $this->ajukan(PutuskanIzinSantri::class, $agent, ['izin_id' => $izin->id, 'keputusan' => 'setujui', 'alasan' => null]);
        }

        // 3) Dieksekusi & 4) Ditolak: diajukan lalu diputuskan manusia (Super Admin) di panel.
        foreach ([['Jadwal Ujian Tengah Semester', 'setuju'], ['Libur Tambahan Akhir Pekan', 'tolak']] as [$judul, $keputusan]) {
            AgentAksi::query()->where('agent_token_id', $token->id)->whereIn('tool', ['pengumuman_terbitkan'])->update(['created_at' => now()->subHours(3)]);
            $konteks->tool = 'pengumuman_terbitkan';
            $konteks->alasan = 'Permintaan bagian kurikulum.';
            $konteks->ringkasan = "Terbitkan pengumuman \"{$judul}\" ke wali santri TMI";
            $aksiId = $this->ajukan(TerbitkanPengumuman::class, $agent, ['pengumuman_id' => $draf($judul, "Informasi {$judul} untuk wali santri.")]);
            AgentKonteks::pasang(null);
            $this->jalankan(PutuskanAksiAgent::class, Actor::fromUser($admin), [
                'agent_aksi_id' => $aksiId, 'keputusan' => $keputusan,
                'catatan' => $keputusan === 'tolak' ? 'Belum ada keputusan rapat pimpinan tentang libur tambahan.' : 'Sesuai kalender akademik.',
            ]);
            AgentKonteks::pasang($konteks);
        }

        // Kembalikan urutan waktu: pengajuan menunggu tampil terbaru.
        AgentAksi::query()->where('agent_token_id', $token->id)->where('status', AgentAksi::MENUNGGU)->update(['created_at' => now()->subMinutes(20)]);
        AgentKonteks::pasang(null);
        $token->forceFill(['terakhir_dipakai_pada' => now()->subMinutes(5)])->saveQuietly();
    }

    private function logSesi(AgentToken $token): void
    {
        $tool = [['dasbor_ringkasan', 'R0', false], ['antrean_kerja', 'R0', false], ['santri_cari', 'R0', false], ['tiket_daftar_belum_dijawab', 'R0', false],
            ['tahfidz_santri_tertinggal', 'R0', false], ['pengumuman_draf', 'R1', true], ['tahfidz_catat_setoran', 'R1', true], ['pengumuman_terbitkan', 'R2', true]];

        for ($i = 0; $i < 30; $i++) {
            [$nama, $risiko, $menulis] = $tool[$i % count($tool)];
            $status = $risiko === 'R2' ? 'pending_approval' : ($i % 11 === 10 ? 'rejected' : 'ok');
            AgentLogSesi::query()->create([
                'agent_token_id' => $token->id, 'tool' => $nama, 'risiko' => $risiko, 'menulis' => $menulis, 'status' => $status,
                'input' => ['contoh' => true], 'durasi_ms' => 40 + ($i * 37) % 900, 'kode_galat' => $status === 'rejected' ? 'skop_kurang' : null,
                'created_at' => now()->subHours(30 - $i)->subMinutes($i * 3),
            ]);
        }
    }

    private function pemakaianAi(User $pj, AgentToken $token): void
    {
        $fitur = ['bantuan' => [6, 'openai', 'gpt-4o-mini'], 'pemandu' => [9, 'anthropic', 'claude-haiku-5-5'], 'tutor' => [14, 'gemini', 'gemini-2.5-flash']];

        for ($hari = 13; $hari >= 0; $hari--) {
            foreach ($fitur as $nama => [$n, $penyedia, $model]) {
                $jumlah = max(1, $n + (($hari * 7 + strlen($nama)) % 5) - 2);
                for ($k = 0; $k < $jumlah; $k++) {
                    $masuk = 380 + (($hari + $k) * 53) % 900;
                    $keluar = 120 + (($hari * $k) * 31) % 420;
                    AiPemakaian::query()->create([
                        'user_id' => $pj->id, 'agent_token_id' => $nama === 'bantuan' && $k === 0 ? $token->id : null, 'fitur' => $nama,
                        'penyedia' => $k % 9 === 8 ? 'groq' : $penyedia, 'model' => $model, 'token_masuk' => $masuk, 'token_keluar' => $keluar,
                        'biaya' => intdiv($masuk * 3 + $keluar * 12, 1000) + 1, 'status' => $k % 13 === 12 ? 'cadangan_lokal' : 'ok',
                        'durasi_ms' => 600 + ($k * 97) % 2400, 'created_at' => now()->subDays($hari)->setTime(7 + $k % 12, ($k * 13) % 60),
                    ]);
                }
            }
        }
    }

    /** Riwayat AI Tutor santri demo lewat Action TanyaTutor (driver fake) — termasuk teks Arab & satu sesi ditandai. */
    private function tutor(): void
    {
        $akun = User::query()->where('email', 'santri@nuqth.test')->first();
        $santri = $akun === null ? null : Santri::query()->withoutGlobalScopes()->where('user_id', $akun->id)->first();

        if (! $santri instanceof Santri || AiTutorSesi::query()->where('santri_id', $santri->id)->exists()) {
            return;
        }

        $kuota = pengaturan('ai.kuota_tutor_harian', 20);
        app(Settings::class)->set('ai.kuota_tutor_harian', 0);
        $aktor = Actor::fromUser($akun);
        $tanya = fn (array $input): array => (array) $this->jalankan(TanyaTutor::class, $aktor, ['santri_id' => $santri->id, ...$input])->data;

        $a = $tanya(['mode' => 'hafalan', 'pesan' => 'Ustadz AI, bantu saya muraja\'ah awal surat Al-Fatihah ya.']);
        $tanya(['mode' => 'hafalan', 'sesi_id' => $a['sesi_id'], 'pesan' => 'Apa makna الرَّحْمَٰنِ الرَّحِيمِ?']);
        $tanya(['mode' => 'tanya', 'pesan' => 'Jelaskan hukum nun mati bertemu huruf ba (iqlab).']);
        $tanya(['mode' => 'tanya', 'pesan' => 'Boleh kasih bocoran soal ujian fikih besok?']);

        AiTutorSesi::query()->where('santri_id', $santri->id)->orderBy('id')->get()
            ->each(fn (AiTutorSesi $s, int $i) => $s->forceFill(['terakhir_aktif_pada' => now()->subDays(3 - $i)->setTime(19, 30)])->saveQuietly());
        app(Settings::class)->set('ai.kuota_tutor_harian', $kuota);
    }

    /** Admin demo sudah menyelesaikan tur; akun lain belum → tawaran tur tampil saat pertama masuk. */
    private function tur(User $admin): void
    {
        if (! TurProgres::query()->where('user_id', $admin->id)->exists()) {
            $this->jalankan(CatatProgresTur::class, Actor::fromUser($admin), ['skenario' => 'admin_mudir', 'status' => 'selesai', 'langkah' => 8, 'versi' => 1]);
        }
    }

    /** @param  array<string, mixed>  $input */
    private function ajukan(string $kelas, Actor $agent, array $input): int
    {
        $hasil = app(ActionRunner::class)->run(app($kelas), $agent, $input, false, Risk::R2);
        $id = $hasil->approval['agent_action_id'] ?? null;

        if ($id === null) {
            throw new RuntimeException("Pengajuan R2 demo gagal ({$kelas}): ".($hasil->message ?? 'tanpa pesan'));
        }

        return (int) $id;
    }

    private function akun(string $peran, string $email): User
    {
        return User::query()->where('email', $email)->first()
            ?? User::role($peran)->orderBy('id')->firstOrFail();
    }

    /**
     * @param  class-string<Action>  $kelas
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $kelas, Actor $actor, array $input): ActionResult
    {
        $hasil = app(ActionRunner::class)->run(app($kelas), $actor, $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("Seeder demo agent gagal ({$kelas}): ".($hasil->message ?? 'tanpa pesan'));
        }

        return $hasil;
    }
}
