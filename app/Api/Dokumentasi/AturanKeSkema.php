<?php

namespace App\Api\Dokumentasi;

use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;
use ReflectionProperty;
use Stringable;
use Throwable;

/**
 * Menurunkan JSON Schema badan permintaan dari `rules()` sebuah Action (D-124), sehingga dokumentasi
 * selalu mengikuti validasi yang benar-benar dijalankan. Aturan yang tidak dikenali dilewati.
 */
final class AturanKeSkema
{
    /**
     * @param  array<string, mixed>  $aturan  kunci bertitik (`entri.*.santri_id`) => aturan
     * @param  list<string>  $kecuali  kunci (atau awalan) yang tidak berasal dari badan
     * @return array<string, mixed>
     */
    public static function badan(array $aturan, array $kecuali = []): array
    {
        $akar = ['type' => 'object', 'properties' => [], 'required' => []];

        foreach ($aturan as $kunci => $daftar) {
            $kunci = (string) $kunci;
            foreach ($kecuali as $k) {
                if ($kunci === $k || str_starts_with($kunci, $k.'.')) {
                    continue 2;
                }
            }

            self::sisip($akar, explode('.', $kunci), self::normal($daftar));
        }

        return self::rapikan($akar);
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<string>  $bagian
     * @param  list<string>  $aturan
     */
    private static function sisip(array &$node, array $bagian, array $aturan): void
    {
        $kepala = array_shift($bagian);

        if ($kepala === '*') {
            $node['type'] = 'array';
            $node['items'] ??= [];
            if ($bagian === []) {
                $node['items'] = array_merge($node['items'], self::skemaDaun($aturan));

                return;
            }
            $node['items']['type'] ??= 'object';
            self::sisip($node['items'], $bagian, $aturan);

            return;
        }

        $node['type'] ??= 'object';
        $node['properties'] ??= [];
        $node['properties'][$kepala] ??= [];

        if ($bagian === []) {
            $node['properties'][$kepala] = array_merge($node['properties'][$kepala], self::skemaDaun($aturan));
            if (in_array('required', $aturan, true)) {
                $node['required'][] = $kepala;
            }

            return;
        }

        if (in_array('required', $aturan, true)) {
            $node['required'][] = $kepala;
        }
        self::sisip($node['properties'][$kepala], $bagian, $aturan);
    }

    /**
     * @param  list<string>  $aturan
     * @return array<string, mixed>
     */
    private static function skemaDaun(array $aturan): array
    {
        $nama = array_map(fn (string $a): string => strtolower(explode(':', $a, 2)[0]), $aturan);
        $param = [];
        foreach ($aturan as $a) {
            [$n, $p] = array_pad(explode(':', $a, 2), 2, null);
            $param[strtolower($n)] = $p;
        }

        $tipe = match (true) {
            in_array('integer', $nama, true) => 'integer',
            in_array('numeric', $nama, true), in_array('decimal', $nama, true) => 'number',
            in_array('boolean', $nama, true), in_array('accepted', $nama, true) => 'boolean',
            in_array('array', $nama, true) => 'array',
            default => 'string',
        };

        $s = ['type' => $tipe];

        if (in_array('date', $nama, true) || isset($param['date_format'])) {
            $s['format'] = ($param['date_format'] ?? 'Y-m-d') === 'Y-m-d' && ! str_contains(implode(' ', $aturan), 'H:i') ? 'date' : 'date-time';
        }
        if (in_array('email', $nama, true)) {
            $s['format'] = 'email';
        }
        if (in_array('url', $nama, true)) {
            $s['format'] = 'uri';
        }
        if (isset($param['in'])) {
            $s['enum'] = array_map(fn (string $v): string|int => $tipe === 'integer' && ctype_digit($v) ? (int) $v : trim($v, '"'), str_getcsv((string) $param['in'], ',', '"', '\\'));
        }

        [$min, $maks] = [$param['min'] ?? null, $param['max'] ?? null];
        if (isset($param['between'])) {
            [$min, $maks] = array_pad(explode(',', (string) $param['between']), 2, null);
        }
        $kunciMin = match ($tipe) {
            'integer', 'number' => ['minimum', 'maximum'],
            'array' => ['minItems', 'maxItems'],
            default => ['minLength', 'maxLength'],
        };
        if (is_numeric($min)) {
            $s[$kunciMin[0]] = $tipe === 'number' ? (float) $min : (int) $min;
        }
        if (is_numeric($maks)) {
            $s[$kunciMin[1]] = $tipe === 'number' ? (float) $maks : (int) $maks;
        }

        if (in_array('nullable', $nama, true)) {
            $s['type'] = [$tipe, 'null'];
        }

        return $s;
    }

    /** @return list<string> */
    private static function normal(mixed $daftar): array
    {
        $daftar = is_string($daftar) ? explode('|', $daftar) : (is_array($daftar) ? $daftar : [$daftar]);
        $hasil = [];

        foreach ($daftar as $a) {
            if (is_string($a)) {
                $hasil[] = $a;
            } elseif ($a instanceof Enum) {
                $hasil[] = self::enum($a);
            } elseif ($a instanceof In || $a instanceof Stringable) {
                $teks = (string) $a;
                if (preg_match('/^[a-z_]+(:.*)?$/', $teks) === 1) {
                    $hasil[] = $teks;
                }
            }
        }

        return array_values(array_filter($hasil, fn (string $a): bool => $a !== ''));
    }

    private static function enum(Enum $aturan): string
    {
        try {
            $p = new ReflectionProperty($aturan, 'type');
            $kelas = $p->getValue($aturan);

            if (is_string($kelas) && is_subclass_of($kelas, \BackedEnum::class)) {
                $nilai = array_map(fn (\BackedEnum $c): string => (string) $c->value, $kelas::cases());

                return 'in:'.implode(',', $nilai);
            }
        } catch (Throwable) {
            // dilewati
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function rapikan(array $node): array
    {
        if (isset($node['properties']) && is_array($node['properties'])) {
            foreach ($node['properties'] as $k => $anak) {
                $node['properties'][$k] = self::rapikan((array) $anak);
            }
            if ($node['properties'] === []) {
                unset($node['properties']);
            } else {
                // `array` Laravel juga menerima objek asosiatif: bila punya properti, dokumentasikan sebagai objek.
                $nullable = is_array($node['type'] ?? null) && in_array('null', $node['type'], true);
                $node['type'] = $nullable ? ['object', 'null'] : 'object';
                unset($node['minItems'], $node['maxItems']);
            }
        }
        if (isset($node['items']) && is_array($node['items'])) {
            $node['items'] = self::rapikan($node['items']);
        }
        if (isset($node['required'])) {
            $node['required'] = array_values(array_unique((array) $node['required']));
            if ($node['required'] === []) {
                unset($node['required']);
            }
        }

        return $node;
    }
}
