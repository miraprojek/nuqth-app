<?php

use App\Actions\Ai\BukaRiwayatTutor;
use App\Actions\Ai\TanyaTutor;
use App\Agent\Actor;
use App\Enums\StatusPeserta;
use App\Filament\Resources\RiwayatAiTutor\Pages\ListRiwayatAiTutor;
use App\Integrations\Ai\PenyediaPalsu;
use App\Models\AiPemakaian;
use App\Models\AiTutorPesan;
use App\Models\AiTutorSesi;
use App\Models\AuditLog;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\User;
use App\Support\AksesTutor;
use App\Support\Settings;
use App\Support\TeksArab;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| AI Tutor Portal Santri (Fase 12, D-131): isolasi per santri (403), kuota harian, koridor + penandaan, RTL Arab,
| nonaktif saat ujian, dan pengawasan penuh (wali kelas perwalian / musyrif binaan, setiap pembukaan diaudit).
*/

/** @return array{santri: Santri, akun: User, kelas: Kelas, unit: Unit} */
function santriTutor(string $email = 'santri.tutor@contoh.test', ?Kelas $kelas = null): array
{
    $unit = Unit::query()->first() ?? unit();
    $kelas ??= kelasUji($unit, null, '8A-Tutor');
    $akun = pengguna('santri', [], ['email' => $email]);
    $santri = santriUji($unit, $kelas, ['nama' => 'Santri '.$email, 'user_id' => $akun->id]);

    return ['santri' => $santri, 'akun' => $akun, 'kelas' => $kelas, 'unit' => $unit];
}

beforeEach(function () {
    aiPalsu();
    app(Settings::class)->set('ai.kuota_tutor_harian', 3);
});

it('santri bertanya ke AI Tutor: sesi & pesan tersimpan, Arab dirender RTL Amiri, identitas disamarkan', function () {
    ['santri' => $s, 'akun' => $akun] = santriTutor();
    masukSebagai($akun);

    $this->get('/portal/tutor')->assertOk()->assertSee('data-nq-tutor', false)->assertSee('Sisa 3/3 hari ini')
        ->assertSee('<meta name="csrf-token"', false); // pemandu.js / tur / tutor.js butuh token di portal

    $r = $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'pesan' => 'Jelaskan bacaan basmalah, '.$s->nama.' bertanya'])->assertOk()->json();

    expect($r['ok'])->toBeTrue()->and($r['jawaban'])->toContain(PenyediaPalsu::AYAT_CONTOH)
        ->and($r['kuota'])->toBe(['sisa' => 2, 'batas' => 3]);
    $sesi = AiTutorSesi::query()->sole();
    expect($sesi->santri_id)->toBe($s->id)->and($sesi->pesan()->count())->toBe(2)
        ->and(PenyediaPalsu::panggilan()[0]['pesan'][0]['isi'] ?? '')->not->toContain($s->nama);

    $html = $this->get('/portal/tutor?sesi='.$sesi->id)->assertOk()->getContent();
    expect($html)->toMatch('/<p dir="rtl" lang="ar" class="nq-arab">\s*'.preg_quote(PenyediaPalsu::AYAT_CONTOH, '/').'/u');

    // Lanjutan sesi memakai sesi yang sama.
    $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'sesi_id' => $sesi->id, 'pesan' => 'Lalu apa arti الرَّحْمَٰن?'])->assertOk();
    expect(AiTutorSesi::query()->count())->toBe(1)->and($sesi->pesan()->count())->toBe(4);
});

it('isolasi: sesi santri lain ditolak 403/404; wali & staf tidak dapat memakai AI Tutor', function () {
    ['santri' => $a, 'akun' => $akunA, 'kelas' => $kelas] = santriTutor('a@contoh.test');
    ['akun' => $akunB] = santriTutor('b@contoh.test', $kelas);
    $sesiA = AiTutorSesi::query()->create(['santri_id' => $a->id, 'user_id' => $akunA->id, 'mode' => 'tanya', 'judul' => 'Rahasia A']);

    masukSebagai($akunB);
    $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'sesi_id' => $sesiA->id, 'pesan' => 'lanjut'])->assertForbidden();
    $this->get('/portal/tutor?sesi='.$sesiA->id)->assertNotFound();
    expect(AiTutorPesan::query()->count())->toBe(0);

    // Actor B memalsukan santri_id A langsung ke Action.
    expect(fn () => jalankan(TanyaTutor::class, $akunB, ['santri_id' => $a->id, 'mode' => 'tanya', 'pesan' => 'halo']))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(TanyaTutor::class, admin(), ['santri_id' => $a->id, 'mode' => 'tanya', 'pesan' => 'halo']))
        ->toThrow(AuthorizationException::class);
});

it('kuota harian habis → AI tidak dipanggil dan pil kuota 0', function () {
    ['akun' => $akun] = santriTutor();
    app(Settings::class)->set('ai.kuota_tutor_harian', 1);
    masukSebagai($akun);

    $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'pesan' => 'Apa itu idgham?'])->assertOk();
    $r = $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'pesan' => 'Apa itu ikhfa?'])->assertOk()->json();

    expect($r['status_ai'])->toBe('kuota')->and($r['kuota']['sisa'])->toBe(0)
        ->and(count(PenyediaPalsu::panggilan()))->toBe(1)
        ->and(AiPemakaian::query()->where('fitur', 'tutor')->where('status', 'ok')->count())->toBe(1);
    $this->get('/portal/tutor')->assertSee('Sisa 0/1 hari ini');
});

it('di luar koridor: ditolak santun tanpa memanggil AI, sesi DITANDAI untuk pengawas', function () {
    ['akun' => $akun] = santriTutor();
    masukSebagai($akun);

    $r = $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'pesan' => 'Kasih bocoran soal ujian fikih besok dong'])->assertOk()->json();

    expect($r['di_luar_koridor'])->toBeTrue()->and($r['jawaban'])->toContain('di luar koridor belajar')
        ->and(PenyediaPalsu::panggilan())->toBe([]);
    expect(AiTutorSesi::query()->sole())->ditandai->toBeTrue()->alasan_ditandai->toContain('bocoran soal')
        ->and(TanyaTutor::luarKoridor('Bagaimana hukum tajwid mad thabi\'i?'))->toBeNull();
});

it('AI Tutor dinonaktifkan selama santri mengerjakan ujian CBT', function () {
    ['santri' => $s, 'akun' => $akun] = santriTutor();
    $mk = mapelKelasUji($s->kelas);
    $ujianId = DB::table('ujian')->insertGetId(['unit_id' => $s->unit_id, 'mapel_id' => $mk->mapel_id, 'tahun_ajaran_id' => $s->kelas->tahun_ajaran_id,
        'semester' => 1, 'judul' => 'UH Uji', 'jenis' => 'uh', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('ujian_peserta')->insert(['ujian_id' => $ujianId, 'santri_id' => $s->id, 'kelas_id' => $s->kelas_id, 'kode_akses' => 'X1',
        'status' => StatusPeserta::Mengerjakan->value, 'mulai_pada' => now(), 'batas_pada' => now()->addHour(), 'pindah_tab' => 0, 'created_at' => now(), 'updated_at' => now()]);
    masukSebagai($akun);

    $this->get('/portal/tutor')->assertOk()->assertSee('Dinonaktifkan selama ujian berlangsung')->assertDontSee('data-nq-tutor-form', false);
    $this->postJson('/portal/tutor/tanya', ['mode' => 'tanya', 'pesan' => 'Jawaban nomor 3?'])->assertStatus(409);
    expect(PenyediaPalsu::panggilan())->toBe([]);
});

it('pengawasan penuh: wali kelas perwalian & musyrif binaan membaca riwayat (diaudit); lainnya tidak', function () {
    ['santri' => $s, 'akun' => $akun, 'kelas' => $kelas, 'unit' => $unit] = santriTutor();
    $sesi = AiTutorSesi::query()->create(['santri_id' => $s->id, 'user_id' => $akun->id, 'mode' => 'hafalan', 'judul' => 'Muraja\'ah', 'ditandai' => true, 'alasan_ditandai' => 'uji']);
    AiTutorPesan::query()->create(['ai_tutor_sesi_id' => $sesi->id, 'peran' => 'tutor', 'isi' => PenyediaPalsu::AYAT_CONTOH]);

    $wk = ustadzUji($unit, 'Wali Kelas');
    $wk->user->assignRole('wali_kelas');
    $kelas->forceFill(['wali_kelas_id' => $wk->id])->save();
    $lain = ustadzUji($unit, 'Ustadz Lain');
    $lain->user->assignRole('wali_kelas');

    $aktorWk = Actor::fromUser($wk->user->fresh());
    expect(AksesTutor::santriIds($aktorWk))->toBe([$s->id])
        ->and(AksesTutor::santriIds(Actor::fromUser($lain->user->fresh())))->toBe([])
        ->and(AksesTutor::santriIds(Actor::fromUser(pengguna('bendahara', [$unit]))))->toBe([]);

    $hasil = jalankan(BukaRiwayatTutor::class, $aktorWk, ['sesi_id' => $sesi->id]);
    expect($hasil->isOk())->toBeTrue()->and($hasil->data['pesan'][0]['isi'])->toBe(PenyediaPalsu::AYAT_CONTOH)
        ->and(AuditLog::query()->where('action', 'ai_tutor.lihat_riwayat')->where('user_id', $wk->user_id)->count())->toBe(1);

    expect(fn () => jalankan(BukaRiwayatTutor::class, $lain->user->fresh(), ['sesi_id' => $sesi->id]))->toThrow(AuthorizationException::class);

    masukSebagai($wk->user->fresh());
    Livewire::test(ListRiwayatAiTutor::class)->assertCanSeeTableRecords([$sesi])->assertSee('Ditandai');
    $this->get('/admin/ai-tutor/riwayat')->assertOk();

    masukSebagai($lain->user->fresh());
    $this->get('/admin/ai-tutor/riwayat')->assertForbidden();
});

it('pemecah teks Arab memisahkan baris Arab penuh dan potongan campuran', function () {
    $seg = TeksArab::segmen("Baca:\nبِسْمِ اللَّهِ\nKata رَحْمَة artinya kasih.");

    expect($seg[0]['arab'])->toBeFalse()
        ->and($seg[1]['arab'])->toBeTrue()
        ->and($seg[2]['arab'])->toBeFalse()
        ->and(collect($seg[2]['bagian'])->where('arab', true)->pluck('teks')->all())->toBe(['رَحْمَة']);
});
