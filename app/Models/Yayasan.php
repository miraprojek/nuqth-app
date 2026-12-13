<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;

/**
 * Badan hukum penyelenggara (SPEC §7.1, satu baris). Ubah lewat Action Organisasi\UbahYayasan.
 *
 * @property int $id
 * @property string|null $nama
 * @property string|null $npwp
 * @property string|null $nomor_sk
 * @property string|null $alamat
 * @property string|null $telepon
 * @property string|null $email
 * @property string|null $logo
 * @property array<string, mixed>|null $pengaturan
 */
class Yayasan extends Model
{
    use HasPembuat;

    protected $table = 'yayasan';

    protected $fillable = ['nama', 'npwp', 'nomor_sk', 'alamat', 'telepon', 'email', 'logo', 'pengaturan'];

    /** Kolom identitas yang dapat diubah dari Pengaturan Pondok. */
    public const KOLOM_IDENTITAS = ['nama', 'npwp', 'nomor_sk', 'alamat', 'telepon', 'email', 'logo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pengaturan' => 'array',
        ];
    }

    /** Satu-satunya baris yayasan (dibuat bila belum ada). */
    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? self::query()->create([]);
    }
}
