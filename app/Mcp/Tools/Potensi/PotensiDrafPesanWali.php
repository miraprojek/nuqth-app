<?php

namespace App\Mcp\Tools\Potensi;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Hanya menyusun teks; tidak membaca hasil asesmen dan tidak mengirim apa pun. */
final class PotensiDrafPesanWali extends AgentTool
{
    protected string $name = 'potensi_draf_pesan_wali';

    protected string $scope = 'potensi:draft';

    /** @var list<string> */
    protected array $izin = ['potensi.sesi', 'potensi_bk.profil_susun'];

    protected string $description = 'SENSITIF (diaudit). Susun teks undangan konsultasi hasil Analisis Potensi untuk wali satu santri. Tidak memuat hasil dan tidak mengirim; pengiriman lewat pesan_kirim (R2).';

    protected function parameter(JsonSchema $schema): array
    {
        return ['santri_id' => $schema->integer()->required(), 'waktu' => $schema->string()->max(100)->description('Mis. Sabtu, 9 Januari 2027 pukul 09.00.'), 'tempat' => $schema->string()->max(100)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $s = SantriTerjangkau::temukan($konteks, (int) $request->get('santri_id'));
        $jadwal = array_filter([$request->get('waktu') ? "pada {$request->get('waktu')}" : null, $request->get('tempat') ? "di {$request->get('tempat')}" : null]);

        return HasilTool::ok(['santri' => Format::rujukan($s), 'teks' => "Assalamu'alaikum warahmatullahi wabarakatuh. Bapak/Ibu ".mb_strtolower(istilah('wali'))." dari ananda {$s->nama}, hasil Analisis Potensi ananda sudah dapat dikonsultasikan. "
            .'Kami mengundang Bapak/Ibu untuk membahasnya bersama Bimbingan Konseling'.($jadwal === [] ? '. Mohon kabari waktu yang sesuai' : ' '.implode(' ', $jadwal))
            .'. Hasil ini gambaran awal untuk mendampingi ananda, bukan penilaian mutlak. Jazakumullahu khairan.'],
            nextSteps: ['Tunjukkan teks ini kepada petugas. Setelah disetujui, kirim dengan pesan_kirim (R2).']);
    }
}
