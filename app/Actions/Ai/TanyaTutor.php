<?php

namespace App\Actions\Ai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Integrations\Ai\AiGateway;
use App\Integrations\Ai\PermintaanAi;
use App\Models\AiTutorPesan;
use App\Models\AiTutorSesi;
use App\Models\Mapel;
use App\Models\Santri;
use App\Queries\Ai\KonteksTutor;
use App\Queries\Portal\DataPortal;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * AI Tutor portal santri (Fase 12, D-131). R1, hanya untuk diri sendiri.
 *
 * - Isolasi: santri_id selalu dari KonteksPortal; Actor wajib pemilik akun santri itu, dan sesi lanjutan wajib milik
 *   santri yang sama (selain itu → AuthorizationException → 403).
 * - Koridor belajar pesantren: penyaring awal menolak topik di luar koridor dengan santun TANPA memanggil AI, lalu
 *   sesi DITANDAI agar terlihat wali kelas/musyrif (pengawasan penuh). Prompt sistem menegaskan adab & materi.
 * - Kuota harian per santri & anggaran dari AiGateway; nonaktif saat santri sedang mengerjakan ujian CBT.
 * - Identitas santri disamarkan (FilterPii) sebelum dikirim ke penyedia.
 *
 * Input: santri_id, sesi_id?, mapel_id?, mode (tanya|latihan|hafalan), pesan
 */
final class TanyaTutor extends Action
{
    /** Frasa di luar koridor belajar (huruf kecil). */
    private const LUAR_KORIDOR = [
        'pacar', 'pacaran', 'judi', 'slot', 'taruhan', 'togel', 'porno', 'bokep', 'seks', 'narkoba', 'rokok elektrik', 'vape',
        'cheat', 'hack akun', 'retas', 'kunci jawaban ujian', 'bocoran soal', 'contekan', 'menyontek', 'kerjakan ujian',
        'pinjol', 'kata kasar', 'bunuh diri', 'senjata',
    ];

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly KonteksTutor $konteks,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Bertanya ke AI Tutor';
    }

    public function permission(): string
    {
        return 'ai_tutor.pakai';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isAgent() || $actor->userId === null || ! $actor->can('ai_tutor.pakai')) {
            return false;
        }

        $santri = Santri::query()->withoutGlobalScopes()->find(self::id($input, 'santri_id'));

        if (! $santri instanceof Santri || (int) $santri->user_id !== $actor->userId) {
            return false;
        }

        $sesi = self::id($input, 'sesi_id');

        return $sesi === null || AiTutorSesi::query()->whereKey($sesi)->where('santri_id', $santri->id)->exists();
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer'],
            'sesi_id' => ['nullable', 'integer'],
            'mapel_id' => ['nullable', 'integer', 'exists:mapel,id'],
            'mode' => ['required', Rule::in(['tanya', 'latihan', 'hafalan'])],
            'pesan' => ['required', 'string', 'min:2', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var Santri $santri */
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail((int) $input['santri_id']);

        if ($this->konteks->sedangUjian($santri)) {
            return ActionResult::rejected('AI Tutor dinonaktifkan selama kamu mengerjakan ujian. Semangat, kerjakan sendiri ya!');
        }

        $mapelId = isset($input['mapel_id']) ? (int) $input['mapel_id'] : null;
        if ($mapelId !== null && ! array_key_exists($mapelId, $this->konteks->mapel($santri))) {
            $mapelId = null; // mapel di luar kelas santri diabaikan
        }
        $mapel = $mapelId === null ? null : Mapel::query()->withoutGlobalScopes()->find($mapelId);
        $mode = (string) $input['mode'];
        $pesan = trim((string) $input['pesan']);

        $sesi = isset($input['sesi_id'])
            ? AiTutorSesi::query()->where('santri_id', $santri->id)->findOrFail((int) $input['sesi_id'])
            : AiTutorSesi::query()->create([
                'santri_id' => $santri->id, 'user_id' => $actor->userId, 'mapel_id' => $mapel?->id, 'mode' => $mode,
                'judul' => Str::limit($pesan, 150), 'ditandai' => false,
            ]);

        $riwayat = $sesi->pesan()->latest('id')->limit(8)->get()->reverse()
            ->map(fn (AiTutorPesan $p): array => ['peran' => $p->peran === 'santri' ? 'user' : 'assistant', 'isi' => $p->isi])->values()->all();

        AiTutorPesan::query()->create(['ai_tutor_sesi_id' => $sesi->id, 'peran' => 'santri', 'isi' => $pesan, 'di_luar_koridor' => false]);

        $luar = self::luarKoridor($pesan);

        if ($luar !== null) {
            $jawab = 'Maaf, pertanyaan itu di luar koridor belajar AI Tutor. Yuk kembali ke pelajaran: tanyakan materi, minta latihan soal, '
                .'atau uji hafalanmu. Bila ada hal pribadi yang mengganggu, ceritakan kepada wali kelas atau musyrif, ya.';
            $sesi->forceFill(['ditandai' => true, 'alasan_ditandai' => Str::limit("Di luar koridor: {$luar}", 190), 'terakhir_aktif_pada' => now()])->save();
            $balasan = AiTutorPesan::query()->create(['ai_tutor_sesi_id' => $sesi->id, 'peran' => 'tutor', 'isi' => $jawab, 'di_luar_koridor' => true, 'penyedia' => 'lokal']);
            $sesi->pesan()->where('peran', 'santri')->latest('id')->limit(1)->update(['di_luar_koridor' => true]);

            return $this->hasil($sesi, $balasan, $actor, true);
        }

        $j = $this->gateway->obrolan(new PermintaanAi(
            fitur: 'tutor',
            sistem: $this->sistem($santri, $mapel, $mode),
            pesan: [...$riwayat, ['peran' => 'user', 'isi' => $pesan]],
            userId: $actor->userId,
            namaDisamarkan: array_values(array_filter([$santri->nama, $santri->nama_panggilan])),
            maksToken: 700,
        ));

        $teks = $j->ok() && trim($j->teks) !== ''
            ? $j->teks
            : ($j->teks !== '' ? $j->teks : 'AI Tutor sedang tidak tersedia. Coba lagi nanti atau tanyakan langsung kepada ustadz pengampu.');

        $balasan = AiTutorPesan::query()->create([
            'ai_tutor_sesi_id' => $sesi->id, 'peran' => 'tutor', 'isi' => $teks, 'di_luar_koridor' => false, 'penyedia' => $j->ok() ? $j->penyedia : 'lokal',
        ]);
        $sesi->forceFill(['terakhir_aktif_pada' => now()])->save();

        return $this->hasil($sesi, $balasan, $actor, false, $j->ok() ? null : $j->status);
    }

    public static function luarKoridor(string $pesan): ?string
    {
        $p = ' '.mb_strtolower($pesan).' ';

        foreach (self::LUAR_KORIDOR as $frasa) {
            if (preg_match('/\b'.preg_quote($frasa, '/').'\b/u', $p) === 1) {
                return $frasa;
            }
        }

        return null;
    }

    private function hasil(AiTutorSesi $sesi, AiTutorPesan $balasan, Actor $actor, bool $luar, ?string $status = null): ActionResult
    {
        return ActionResult::ok(
            data: [
                'sesi_id' => $sesi->id,
                'jawaban' => $balasan->isi,
                'di_luar_koridor' => $luar,
                'status_ai' => $status,
                'kuota' => $this->konteks->kuota((int) $actor->userId),
            ],
            subject: $sesi,
            after: ['sesi_id' => $sesi->id, 'mode' => $sesi->mode, 'ditandai' => $sesi->ditandai],
        );
    }

    private function sistem(Santri $santri, ?Mapel $mapel, string $mode): string
    {
        $pondok = (string) pengaturan('pondok.nama', 'pondok pesantren');
        $tugas = match ($mode) {
            'latihan' => 'Buat 3 soal latihan singkat bertahap (mudah → sedang) beserta kunci dan penjelasan ringkas SETELAH santri menjawab.',
            'hafalan' => 'Bantu muraja\'ah: minta santri melanjutkan ayat/matan, koreksi dengan lembut, beri teks Arab berharakat bila perlu.',
            default => 'Jelaskan materi langkah demi langkah dengan contoh sederhana, lalu ajukan satu pertanyaan pemahaman.',
        };
        $hafalan = '';

        if ($mode === 'hafalan') {
            $r = app(DataPortal::class)->ringkasan($santri);
            $hafalan = "\nCapaian hafalan santri (agregat): {$r['juz_penuh']} juz penuh, ".number_format((float) $r['persen_hafalan'], 1).'% mushaf.';
        }

        return "Anda AI Tutor di {$pondok}, teman belajar santri tingkat sekolah menengah. Gunakan Bahasa Indonesia yang santun, hangat, "
            .'beradab islami, ringkas (maks. 180 kata). Koridor: pelajaran sekolah & kepesantrenan (Al-Qur\'an, tajwid, hadits, fikih, '
            .'bahasa Arab, nahwu-sharaf, sains, matematika, bahasa). Tolak dengan santun topik di luar koridor. Jangan memberi jawaban '
            .'ujian/tugas mentah: bimbing agar santri berpikir. Tulis teks Arab lengkap dengan harakat pada barisnya sendiri. '
            .'Bila ragu tentang hukum agama, sarankan bertanya kepada ustadz. Jangan meminta data pribadi.'
            .($mapel !== null ? "\nMata pelajaran: {$mapel->nama}." : '')
            ."\nMode: {$tugas}{$hafalan}";
    }
}
