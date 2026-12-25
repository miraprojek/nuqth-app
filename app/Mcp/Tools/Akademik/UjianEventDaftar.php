<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Enums\StatusEvent;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\UjianEvent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class UjianEventDaftar extends AgentTool
{
    protected string $name = 'ujian_event_daftar';

    protected string $scope = 'ujian:read';

    /** @var list<string> */
    protected array $izin = ['ujian_event.view'];

    protected string $description = 'Daftar event ujian (tulis, lisan, CBT): jenis, moda, jalur, tanggal, status, dan jumlah peserta. Terbaru dulu.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['status' => $schema->string()->enum(array_column(StatusEvent::cases(), 'value')), 'limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $event = UjianEvent::query()->with('unit')->withCount('peserta')->when($request->get('status'), fn ($q, $s) => $q->where('status', (string) $s))
            ->latest('tanggal_mulai')->latest('id')->limit($this->batas($request))->get();

        return HasilTool::ok($event->map(fn (UjianEvent $e): array => ['id' => $e->id, 'nama' => $e->nama, 'unit' => Format::rujukan($e->unit), 'jenis' => $e->jenis_ujian, 'moda' => $e->moda_utama->value, 'jalur' => $e->jalur->value,
            'semester' => $e->semester->value, 'mulai' => $e->tanggal_mulai->toDateString(), 'selesai' => $e->tanggal_selesai->toDateString(), 'status' => $e->status->value, 'peserta' => (int) $e->getAttribute('peserta_count')])->all(),
            nextSteps: ['Periksa kesiapannya dengan ujian_kesiapan.']);
    }
}
