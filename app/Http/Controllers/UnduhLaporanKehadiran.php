<?php

namespace App\Http\Controllers;

use App\Support\Laporan\LaporanKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Unduh laporan kehadiran (Excel/PDF). Baca saja (R0); cakupan unit/kelas lewat global scope. */
class UnduhLaporanKehadiran extends Controller
{
    public function __invoke(Request $request, LaporanKehadiran $laporan, string $format): Response
    {
        abort_unless($request->user()?->can('absensi.view'), 403);
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);

        $valid = $request->validate([
            'kelas' => ['nullable', 'integer'],
            'dari' => ['required', 'date_format:Y-m-d'],
            'sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ]);

        $dari = CarbonImmutable::parse($valid['dari']);
        $sampai = CarbonImmutable::parse($valid['sampai']);
        abort_if($dari->diffInDays($sampai) > 370, 422, 'Rentang laporan maksimal satu tahun.');

        $data = $laporan->data(isset($valid['kelas']) ? (int) $valid['kelas'] : null, $dari, $sampai);
        $nama = Str::slug($data['judul']).'-'.$dari->format('Ymd').'-'.$sampai->format('Ymd');

        return $format === 'xlsx'
            ? response($laporan->xlsx($data), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$nama.'.xlsx"',
                'Cache-Control' => 'private, no-store',
            ])
            : response($laporan->pdf($data), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$nama.'.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
    }
}
