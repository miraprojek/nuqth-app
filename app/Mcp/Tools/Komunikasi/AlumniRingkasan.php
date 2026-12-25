<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Alumni;
use App\Queries\Alumni\RingkasanAlumni;
use App\Support\AksesUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AlumniRingkasan extends AgentTool
{
    protected string $name = 'alumni_ringkasan';

    protected string $scope = 'alumni:read';

    protected ?string $fitur = 'alumni';

    /** @var list<string> */
    protected array $izin = ['alumni.view'];

    protected string $description = 'Angka alumni: total, akun portal aktif, pengisi tracer, dan sebaran per angkatan, kegiatan, serta kota. Tanpa nama dan kontak.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['unit_id' => $schema->integer(), 'kelompok' => $schema->string()->enum(['angkatan', 'angkatan_ke'])->description('angkatan = tahun lulus (bawaan); angkatan_ke = nomor angkatan.')];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $unit = AksesUnit::ids($konteks->actor);

        return HasilTool::ok(app(RingkasanAlumni::class)->hitung(
            Alumni::query()->when($unit !== null, fn ($q) => $q->whereIn('unit_id', (array) $unit))->when($request->get('unit_id'), fn ($q, $id) => $q->where('unit_id', (int) $id)),
            $request->get('kelompok') === 'angkatan_ke' ? 'angkatan_ke' : 'angkatan',
        ));
    }
}
