<?php

namespace App\Mcp\Tools\Santri;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\TahfidzCapaian;
use App\Queries\Dasbor\RingkasanSantri;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SantriRingkasan360 extends AgentTool
{
    protected string $name = 'santri_ringkasan_360';

    protected string $scope = 'santri:read';

    /** @var list<string> */
    protected array $izin = ['santri.view', 'santri.view_kelas'];

    protected string $description = 'Ringkasan 360° satu santri (30 hari): kehadiran, nilai rata-rata, capaian hafalan, izin aktif; tagihan bila token punya keuangan:read; poin disiplin bila punya bk:read. Tanpa NIK, catatan kesehatan, atau isi kasus.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['santri_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $s = SantriTerjangkau::temukan($konteks, (int) $request->get('santri_id'));
        $r = app(RingkasanSantri::class)->untuk($s);
        $a = $konteks->actor;
        $disembunyikan = [];

        if (! ($konteks->punyaSkop('keuangan:read') && $a->can('tagihan.view'))) {
            unset($r['tagihan_belum'], $r['sisa_tagihan']);
            $disembunyikan[] = 'tagihan';
        }

        if (! ($konteks->punyaSkop('bk:read') && $a->can('bk.view'))) {
            unset($r['poin_pelanggaran']);
            $disembunyikan[] = 'poin disiplin';
        }

        if ($konteks->punyaSkop('tahfidz:read') && $a->can('tahfidz.view')) {
            $c = TahfidzCapaian::query()->where('santri_id', $s->id)->first();
            $r['hafalan'] = ['ayat_hafal' => $c->ayat_hafal ?? 0, 'juz_penuh' => $c->juz_penuh ?? 0, 'setoran_terakhir' => $c?->setoran_terakhir?->toDateString()];
        }

        return HasilTool::ok($r, warnings: $disembunyikan === [] ? [] : ['Tidak ditampilkan karena skop token: '.implode(', ', $disembunyikan).'.']);
    }
}
