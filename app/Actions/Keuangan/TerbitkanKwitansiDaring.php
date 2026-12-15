<?php

namespace App\Actions\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pembayaran;
use App\Models\User;
use App\Support\AksesUnit;
use App\Support\Keuangan\DokumenKeuangan;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * Simpan kwitansi PDF pembayaran daring ke disk privat dan beri tahu petugas keuangan lewat notifikasi panel
 * (D-083). Notifikasi WhatsApp ke wali menyusul di Fase 8 (outbox). R1.
 *
 * Input: pembayaran_id
 */
final class TerbitkanKwitansiDaring extends Action
{
    public const DISK = 'local';

    public function __construct(private readonly DokumenKeuangan $dokumen) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Terbitkan kwitansi pembayaran daring';
    }

    public function permission(): string
    {
        return 'pembayaran.terima';
    }

    public function rules(array $input): array
    {
        return ['pembayaran_id' => ['required', 'integer', 'exists:pembayaran,id']];
    }

    public static function path(Pembayaran $p): string
    {
        return 'kwitansi/'.Str::slug($p->nomor).'.pdf';
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = Pembayaran::query()->withoutGlobalScopes(['unit'])->with('santri')->findOrFail((int) $input['pembayaran_id']);
        $path = self::path($p);
        $pdf = $this->dokumen->kwitansi($p);
        $nomor = $p->nomor;
        $judul = 'Pembayaran daring diterima';
        $isi = "{$nomor} — ".($p->santri->nama ?? '-').' '.Rupiah::format($p->jumlah_diterima);
        $unitId = $p->unit_id;

        DB::afterCommit(function () use ($path, $pdf, $judul, $isi, $unitId): void {
            Storage::disk(self::DISK)->put($path, $pdf);

            if (! Permission::query()->where('name', 'pembayaran.terima')->exists()) {
                return;
            }

            $penerima = User::permission('pembayaran.terima')->get()
                ->filter(fn (User $u): bool => $u->isActive() && AksesUnit::boleh(Actor::fromUser($u), $unitId));

            if ($penerima->isNotEmpty()) {
                Notification::make()->title($judul)->body($isi)->success()->sendToDatabase($penerima);
            }
        });

        return ActionResult::ok(
            data: ['path' => $path],
            subject: $p,
            before: [],
            after: ['kwitansi' => $path],
            message: "Kwitansi {$nomor} disimpan.",
        );
    }
}
