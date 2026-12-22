<?php

use App\Actions\Akademik\Nilai\CatatRemedial;
use App\Actions\Ujian\HitungAnalisisTulis;
use App\Actions\Ujian\ImporNilaiTulis;
use App\Actions\Ujian\KunciNilaiTulis;
use App\Actions\Ujian\SimpanNilaiTulis;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\Risk;
use App\Enums\KehadiranUjian;
use App\Filament\Resources\UjianEvent\Pages\NilaiEvent;
use App\Models\AuditLog;
use App\Models\UjianEventPeserta;
use App\Models\UjianNaskah;
use App\Models\UjianTulisHasil;
use App\Queries\Ujian\LegerTulis;
use App\Queries\Ujian\StatistikTulis;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/* Tahap 12C-2 (6/11): nilai ujian tulis, impor, kunci, statistik, analisis butir, leger. */

/** @return array{0: array, 1: list<UjianEventPeserta>} */
function nilaiUji(): array
{
    $s = eventSiapUji();

    return [$s, UjianEventPeserta::query()->where('ujian_event_id', $s['event']->id)->with('santri')->orderBy('no_peserta')->get()->all()];
}

/** @param  list<list<mixed>>  $baris */
function xlsxUji(array $baris): string
{
    $path = ImporNilaiTulis::SEMENTARA.'/uji-'.uniqid().'.xlsx';
    Storage::disk(ImporNilaiTulis::DISK)->makeDirectory(ImporNilaiTulis::SEMENTARA);
    $w = new Writer;
    $w->openToFile(Storage::disk(ImporNilaiTulis::DISK)->path($path));

    foreach ($baris as $b) {
        $w->addRow(Row::fromValues($b));
    }

    $w->close();

    return $path;
}

it('menyimpan nilai, menolak alpa tanpa susulan dan orang luar, lalu mengunci dan membuka kunci dengan alasan', function () {
    [$s, $p] = nilaiUji();
    $jadwal = $s['jadwal'];
    UjianTulisHasil::query()->create(['ujian_tulis_jadwal_id' => $jadwal->id, 'ujian_event_peserta_id' => $p[3]->id, 'kehadiran' => KehadiranUjian::Alpa]);
    $pengampu = Actor::fromUser($s['pengampu']->user, Channel::Web);
    $luar = Actor::fromUser(ustadzUji($s['j']['tmi'], 'Ustadz Lain')->user, Channel::Web);

    expect(fn () => jalankan(SimpanNilaiTulis::class, $luar, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => [['ujian_event_peserta_id' => $p[0]->id, 'nilai' => 80]]]))
        ->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(SimpanNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => [['ujian_event_peserta_id' => $p[3]->id, 'nilai' => 70]]]))
        ->toThrow(ValidationException::class, 'jadwalkan susulan');

    $r = jalankan(SimpanNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => [
        ['ujian_event_peserta_id' => $p[0]->id, 'nilai' => 85.5], ['ujian_event_peserta_id' => $p[1]->id, 'nilai' => '60'],
    ]]);
    expect($r->data)->toMatchArray(['diubah' => 2, 'dikoreksi' => 2])
        ->and(UjianTulisHasil::query()->where('ujian_event_peserta_id', $p[0]->id)->value('kehadiran'))->toBe(KehadiranUjian::Hadir)
        ->and($jadwal->refresh()->jumlah_dikoreksi)->toBe(2);

    // Peserta hadir tanpa nilai menahan kunci.
    UjianTulisHasil::query()->create(['ujian_tulis_jadwal_id' => $jadwal->id, 'ujian_event_peserta_id' => $p[2]->id, 'kehadiran' => KehadiranUjian::Hadir]);
    expect(fn () => jalankan(KunciNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id]))->toThrow(ValidationException::class, '1 peserta hadir belum bernilai');

    jalankan(SimpanNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => [['ujian_event_peserta_id' => $p[2]->id, 'nilai' => 90]]]);
    jalankan(KunciNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id]);
    expect($jadwal->refresh()->nilai_dikunci_pada)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'ujian.kunci_nilai_tulis')->value('risk'))->toBe(Risk::R2);
    expect(fn () => jalankan(SimpanNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => [['ujian_event_peserta_id' => $p[0]->id, 'nilai' => 99]]]))
        ->toThrow(ValidationException::class, 'sudah dikunci');

    // Buka kunci hanya panitia, wajib beralasan.
    expect(fn () => jalankan(KunciNilaiTulis::class, $pengampu, ['ujian_tulis_jadwal_id' => $jadwal->id, 'buka' => true, 'alasan' => 'salah ketik']))->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(KunciNilaiTulis::class, Actor::system(), ['ujian_tulis_jadwal_id' => $jadwal->id, 'buka' => true]))->toThrow(ValidationException::class);
    jalankan(KunciNilaiTulis::class, Actor::system(), ['ujian_tulis_jadwal_id' => $jadwal->id, 'buka' => true, 'alasan' => 'salah ketik']);
    expect($jadwal->refresh()->nilai_dikunci_pada)->toBeNull();
});

it('mengimpor nilai & jawaban dari xlsx, lalu menghitung analisis butir, statistik, dan leger', function () {
    [$s, $p] = nilaiUji();
    $jadwal = $s['jadwal'];
    $sistem = Actor::system();

    $salah = xlsxUji([['No Peserta', 'Nilai'], ['XX-999', 80]]);
    expect(fn () => jalankan(ImporNilaiTulis::class, $sistem, ['ujian_tulis_jadwal_id' => $jadwal->id, 'berkas' => $salah]))->toThrow(ValidationException::class, 'tidak dikenal');
    expect(fn () => jalankan(ImporNilaiTulis::class, $sistem, ['ujian_tulis_jadwal_id' => $jadwal->id, 'berkas' => xlsxUji([['Nama', 'Skor'], ['a', 1]])]))
        ->toThrow(ValidationException::class, 'No Peserta');

    $berkas = xlsxUji([
        ['No Peserta', 'Nama', 'Nilai', 'Jawaban'],
        [$p[0]->no_peserta, 'A', 100, 'ABCD'],
        [$p[1]->no_peserta, 'B', '75,5', '1A 2B 3D 4D'],
        [$p[2]->no_peserta, 'C', 50, 'ACDA'],
        [$p[3]->no_peserta, 'D', 25, 'BADC'],
    ]);
    $r = jalankan(ImporNilaiTulis::class, $sistem, ['ujian_tulis_jadwal_id' => $jadwal->id, 'berkas' => $berkas]);
    expect($r->data['baris'])->toBe(4)
        ->and((float) UjianTulisHasil::query()->where('ujian_event_peserta_id', $p[1]->id)->value('nilai'))->toBe(75.5)
        ->and(UjianTulisHasil::query()->where('ujian_event_peserta_id', $p[1]->id)->first()->jawaban_json)->toBe([1 => 'A', 2 => 'B', 3 => 'D', 4 => 'D']);

    expect(fn () => jalankan(HitungAnalisisTulis::class, $sistem, ['ujian_tulis_jadwal_id' => $jadwal->id]))->toThrow(ValidationException::class, 'Kunci PG');
    UjianNaskah::query()->create(['ujian_tulis_jadwal_id' => $jadwal->id, 'kunci_pg' => [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D']]);
    $a = jalankan(HitungAnalisisTulis::class, $sistem, ['ujian_tulis_jadwal_id' => $jadwal->id]);
    $butir = collect($jadwal->refresh()->analisis_json['butir'])->keyBy('nomor');
    expect($a->data['butir'])->toBe(4)
        ->and($butir[1]['p'])->toBe(0.75)
        ->and($butir[4]['pengecoh'])->toHaveCount(5)
        ->and($jadwal->analisis_json['reliabilitas'])->toBeFloat();

    $st = StatistikTulis::untuk($jadwal->load('mapel'));
    expect($st)->toMatchArray(['n' => 4, 'min' => 25.0, 'max' => 100.0, 'kkm' => $jadwal->mapel->kkm])
        ->and(array_sum($st['histogram']))->toBe(4)
        ->and(count($st['remedial']) + count($st['pengayaan']))->toBe(4)
        ->and($st['insight'])->not->toBeEmpty();

    $leger = LegerTulis::untuk($s['event'], $s['j']['biasa']->id);
    expect($leger['mapel'])->toHaveCount(1)
        ->and(collect($leger['baris'])->firstWhere('no', $p[0]->no_peserta)['peringkat'])->toBe(1);
});

it('mengurai jawaban PG berurutan maupun bernomor', function () {
    expect(SimpanNilaiTulis::urai('ab-d'))->toBe([1 => 'A', 2 => 'B', 4 => 'D'])
        ->and(SimpanNilaiTulis::urai('3:c, 1A 2.b'))->toBe([1 => 'A', 2 => 'B', 3 => 'C'])
        ->and(SimpanNilaiTulis::urai('  '))->toBeNull();
});

it('menampilkan halaman nilai, menyimpan sel grid, dan meneruskan remedial ke nilai rapor', function () {
    [$s, $p] = nilaiUji();
    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id]));
    $lw = Livewire::test(NilaiEvent::class, ['record' => $s['event']->id])->assertOk()->assertSee('FQH');

    expect($lw->instance()->simpan([['santri_id' => $p[0]->id, 'komponen_nilai_id' => 'n', 'angka' => '40'], ['santri_id' => $p[1]->id, 'angka' => '88,5']]))->toMatchArray(['ok' => true])
        ->and((float) UjianTulisHasil::query()->where('ujian_event_peserta_id', $p[1]->id)->value('nilai'))->toBe(88.5);
    $buruk = $lw->instance()->simpan([['santri_id' => 999999, 'angka' => '50']]);
    expect($buruk['ok'])->toBeFalse()->and($buruk['galat'])->toHaveKey('999999:n');

    $lw->set('tab', 'statistik')->assertSee('Remedial (di bawah KKM)')->assertSee($p[0]->santri->nama);
    $lw->set('tab', 'analisis')->assertSee('Belum dianalisis');
    $lw->set('tab', 'leger')->assertSee('Peringkat');

    // Pengampu (bukan panitia) melihat jadwalnya dan bisa meneruskan remedial.
    masukSebagai($s['pengampu']->user);
    Livewire::test(NilaiEvent::class, ['record' => $s['event']->id])->assertOk()->assertSee('FQH')->assertDontSee('Leger rombel')
        ->set('tab', 'statistik')
        // Diteruskan ke CatatRemedial; lembar nilai rapor uji belum berisi nilai akhir, jadi ditolak dengan pesannya.
        ->callAction('remedial', ['nilai_remedial' => 80, 'tanggal' => '2026-12-20'], ['id' => $p[0]->id])
        ->assertNotified('Tindakan tidak dijalankan');
});
