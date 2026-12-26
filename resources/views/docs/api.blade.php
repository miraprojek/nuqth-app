@use('Illuminate\Support\Str')
@php
    $md = fn (?string $teks): string => $teks === null ? '' : Str::inlineMarkdown($teks, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    $json = fn (mixed $v): string => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $base = url('/api/v1');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Dokumentasi REST API v1 — {{ config('app.name') }}</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/app.css'])
    <style>
        .api { background: var(--nuqth-canvas); color: var(--nuqth-ink); font-family: var(--nuqth-font-sans); min-height: 100vh; }
        .api-shell { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap: 2rem; max-width: 1280px; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        .api-nav { position: sticky; top: 1.5rem; align-self: start; max-height: calc(100vh - 3rem); overflow: auto; font-size: var(--nq-teks-sm); }
        .api-nav a { display: block; padding: .3rem .6rem; border-radius: .5rem; color: var(--nuqth-ink-muted); text-decoration: none; }
        .api-nav a:hover, .api-nav a:focus-visible { background: var(--nuqth-primary-soft); color: var(--nuqth-primary); outline: none; }
        .api-nav h3 { margin: 1rem .6rem .35rem; font-size: var(--nq-teks-xs); letter-spacing: .06em; text-transform: uppercase; color: var(--nuqth-ink-muted); }
        .api-kartu { background: var(--nuqth-surface); border: 1px solid var(--nuqth-border); border-radius: 1rem; padding: 1.25rem 1.4rem; margin-bottom: 1rem; }
        .api h1 { font-size: 1.75rem; font-weight: 700; letter-spacing: -.01em; }
        .api h2 { font-size: 1.2rem; font-weight: 700; margin: 2rem 0 .75rem; scroll-margin-top: 1.5rem; }
        .api h4 { font-size: var(--nq-teks-xs); font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--nuqth-ink-muted); margin: 1rem 0 .4rem; }
        .api p, .api li { font-size: var(--nq-teks-base); line-height: 1.6; }
        .api ul { padding-left: 1.1rem; list-style: disc; }
        .api-kartu > :is(p, ul, pre, table) + :is(p, ul, pre, table) { margin-top: .65rem; }
        .api td:first-child code { white-space: nowrap; }
        .api code, .api pre, .api .mono { font-family: var(--nuqth-font-mono); font-size: .78rem; }
        .api :not(pre) > code { background: var(--nuqth-canvas); border: 1px solid var(--nuqth-border); border-radius: .35rem; padding: .05rem .3rem; overflow-wrap: anywhere; }
        .api pre { background: var(--nq-obsidian); color: var(--on-obsidian); border-radius: .75rem; padding: .9rem 1rem; overflow: auto; max-height: 26rem; line-height: 1.5; }
        .api table { width: 100%; border-collapse: collapse; font-size: var(--nq-teks-sm); }
        .api th { text-align: left; font-weight: 600; color: var(--nuqth-ink-muted); border-bottom: 1px solid var(--nuqth-border-strong); padding: .4rem .5rem; }
        .api td { border-bottom: 1px solid var(--nuqth-border); padding: .45rem .5rem; vertical-align: top; }
        .api .ep { scroll-margin-top: 1.5rem; }
        .api .ep-kepala { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; }
        .api .metode { display: inline-block; min-width: 3.6rem; text-align: center; font: 700 .72rem/1 var(--nuqth-font-mono); padding: .35rem .5rem; border-radius: .45rem; letter-spacing: .03em; }
        .api .metode-get { background: var(--nuqth-primary-soft); color: var(--nuqth-primary); }
        .api .metode-post { background: var(--status-info-bg); color: var(--status-info-ink); }
        .api .metode-patch { background: var(--status-warn-bg); color: var(--status-warn-ink); }
        .api .jalur { font: 600 .9rem var(--nuqth-font-mono); overflow-wrap: anywhere; }
        .api .pil { display: inline-flex; align-items: center; gap: .3rem; font-size: var(--nq-teks-xs); font-weight: 600; padding: .15rem .5rem; border-radius: 999px; border: 1px solid var(--nuqth-border-strong); color: var(--nuqth-ink-muted); background: var(--nuqth-surface); }
        .api .pil-sensitif { background: var(--nuqth-gold-soft); color: var(--nuqth-gold-ink); border-color: transparent; }
        .api .pil-wajib { background: var(--status-danger-bg); color: var(--status-danger-ink); border-color: transparent; }
        .api details > summary { cursor: pointer; font-size: var(--nq-teks-sm); font-weight: 600; color: var(--nuqth-primary); padding: .25rem 0; }
        .api details > summary:focus-visible { outline: 2px solid var(--nuqth-primary-bright); outline-offset: 2px; border-radius: .25rem; }
        .api .redup { color: var(--nuqth-ink-muted); }
        .api a.tautan { color: var(--nuqth-primary); text-decoration: underline; text-underline-offset: 2px; }
        @media (max-width: 960px) { .api-shell { grid-template-columns: minmax(0, 1fr); } .api-nav { position: static; max-height: 15rem; background: var(--nuqth-surface); border: 1px solid var(--nuqth-border); border-radius: 1rem; padding: .5rem; } }
        @media (prefers-reduced-motion: reduce) { .api * { scroll-behavior: auto !important; transition: none !important; } }
    </style>
</head>
<body class="api">
<div class="api-shell">
    <nav class="api-nav" aria-label="Daftar isi">
        <a href="#pengantar"><strong>{{ config('app.name') }} API v{{ $spek['info']['version'] }}</strong></a>
        <h3>Panduan</h3>
        <a href="#autentikasi">Autentikasi & skop</a>
        <a href="#kesalahan">Kesalahan (Problem Details)</a>
        <a href="#paginasi">Paginasi & filter</a>
        <a href="#idempotensi">Idempotensi & dry run</a>
        <a href="#polling">Polling notifikasi (n8n)</a>
        <a href="#webhook">Webhook keluar</a>
        @foreach ($grup as $nama => $daftar)
            <h3>{{ $nama }}</h3>
            @foreach ($daftar as $e)
                <a href="#{{ $e->operationId() }}"><span class="mono">{{ $e->metode }}</span> {{ $e->ringkasan }}</a>
            @endforeach
        @endforeach
    </nav>

    <main>
        <section id="pengantar" class="api-kartu">
            <h1>Dokumentasi REST API v1</h1>
            <p class="redup">{{ $spek['info']['description'] }}</p>
            <p>Alamat dasar: <code>{{ $base }}</code> · Format: JSON · Spesifikasi mesin: <a class="tautan" href="{{ route('docs.api.json') }}">openapi.json (OpenAPI 3.1)</a></p>
        </section>

        <h2 id="autentikasi">Autentikasi & skop</h2>
        <div class="api-kartu">
            <p>Kirim token di setiap permintaan: <code>Authorization: Bearer &lt;token&gt;</code>. Token dibuat admin di <em>Sistem › Token API</em>, berlaku maksimal {{ config('nuqth.api.token_maks_hari') }} hari, dan bisa dibatasi alamat IP.</p>
            <p>Izin efektif token = <strong>izin pemiliknya ∩ skop token</strong>: skop tidak pernah menambah hak di luar pemilik. Cakupan unit mengikuti pemilik. Batas laju: {{ config('nuqth.api.batas_per_menit') }} permintaan/menit per token.</p>
            <p>Respons tidak pernah memuat sandi, OTP, token, atau NIK lengkap (hanya <code>nik_akhir</code> 4 digit). Kontak wali dimasking kecuali token berskop <code>wali:read_contact</code>.</p>
            <h4>Daftar skop</h4>
            <table>
                <thead><tr><th>Skop</th><th>Keterangan</th><th>Grup</th></tr></thead>
                <tbody>
                @foreach ($skop as $kode => $s)
                    <tr>
                        <td><code>{{ $kode }}</code> @if ($s['sensitif'])<span class="pil pil-sensitif">Sensitif · diaudit</span>@endif</td>
                        <td>{{ $s['label'] }}</td>
                        <td class="redup">{{ $s['grup'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <h2 id="kesalahan">Kesalahan (RFC 9457 Problem Details)</h2>
        <div class="api-kartu">
            <p>Setiap kesalahan berjenis <code>application/problem+json</code> dengan kolom <code>type</code>, <code>title</code>, <code>status</code>, <code>detail</code>, <code>instance</code>, dan <code>kode</code>. Kesalahan validasi menambahkan <code>errors</code> per kolom.</p>
            <table>
                <thead><tr><th>kode</th><th>HTTP</th><th>Arti</th></tr></thead>
                <tbody>
                @foreach ($masalah as $kode => [$status, $judul])
                    <tr id="masalah-{{ $kode }}"><td><code>{{ $kode }}</code></td><td class="nq-angka">{{ $status }}</td><td>{{ $judul }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <h2 id="paginasi">Paginasi & filter</h2>
        <div class="api-kartu">
            <p>Daftar memakai <em>cursor pagination</em>: <code>?per_page=25</code> (1–{{ config('nuqth.api.per_halaman_maks') }}) lalu ikuti <code>links.next</code> atau kirim <code>?cursor=&lt;meta.next_cursor&gt;</code>. Filter memakai bentuk <code>?filter[kelas_id]=5&amp;search=ahmad</code>.</p>
            <pre>GET {{ $base }}/santri?filter[kelas_id]=5&amp;search=ahmad&amp;per_page=50</pre>
        </div>

        <h2 id="idempotensi">Idempotensi & dry run</h2>
        <div class="api-kartu">
            <p>Header <code>Idempotency-Key</code> <strong>wajib</strong> untuk POST yang membuat transaksi, perpindahan uang, atau notifikasi (bertanda <span class="pil pil-wajib">Idempotency-Key wajib</span>). Kunci disimpan {{ config('nuqth.api.idempotensi_jam') }} jam per token: permintaan identik diputar ulang dengan header <code>Idempotency-Replayed: true</code>; kunci sama dengan badan berbeda ditolak <code>kunci_dipakai_ulang</code>.</p>
            <p>Tambahkan <code>?dry_run=1</code> pada endpoint tulis untuk memvalidasi dan melihat pratinjau tanpa menyimpan apa pun.</p>
        </div>

        <h2 id="polling">Polling notifikasi (n8n)</h2>
        <div class="api-kartu">
            <p>Notifikasi berkanal <em>Integrasi API</em> tidak dikirim server, melainkan diambil integrasi:</p>
            <ul>
                <li><code>POST /notifikasi/ambil</code> menyewa hingga {{ config('nuqth.api.poll_maks') }} baris selama {{ config('nuqth.api.poll_sewa_menit') }} menit (pemanggil lain tidak mendapat baris yang sama).</li>
                <li>Kirim lewat kanal Anda, lalu laporkan <code>POST /notifikasi/{id}/hasil</code> dengan <code>status</code> <code>terkirim</code> atau <code>gagal</code> (+ <code>galat</code>). Gagal dicoba ulang dengan jeda bertingkat; sewa yang tidak dilaporkan kembali ke antrean.</li>
                <li><code>GET /notifikasi/log</code> untuk memantau (tujuan disamarkan).</li>
            </ul>
        </div>

        <h2 id="webhook">Webhook keluar</h2>
        <div class="api-kartu">
            <p>Atur di <em>Sistem › Webhook Keluar</em>. Setiap kiriman adalah <code>POST</code> JSON <code>{id, event, terjadi_pada, data}</code> dengan header <code>X-Nuqth-Event</code>, <code>X-Nuqth-Delivery</code> (uuid, pakai untuk menolak duplikat), dan <code>X-Nuqth-Signature: t=&lt;unix&gt;,v1=&lt;hex&gt;</code>. Respons 2xx dianggap berhasil; selain itu dicoba ulang hingga {{ count((array) config('nuqth_webhook.jeda_menit')) + 1 }} kali (jeda {{ implode(', ', (array) config('nuqth_webhook.jeda_menit')) }} menit). URL wajib https dan publik.</p>
            <h4>Event</h4>
            <table>
                <thead><tr><th>Event</th><th>Keterangan</th><th>Contoh <code>data</code></th></tr></thead>
                <tbody>
                @foreach ($event as $kode => $ev)
                    <tr><td><code>{{ $kode }}</code></td><td>{{ $ev['label'] }}</td><td><code>{{ json_encode($ev['contoh'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></td></tr>
                @endforeach
                </tbody>
            </table>
            <h4>Verifikasi tanda tangan (PHP)</h4>
<pre>[$t, $v1] = sscanf($_SERVER['HTTP_X_NUQTH_SIGNATURE'], 't=%d,v1=%s');
$badan = file_get_contents('php://input');
$sah = abs(time() - $t) &lt;= 300
    &amp;&amp; hash_equals(hash_hmac('sha256', $t.'.'.$badan, $rahasia), $v1);</pre>
            <h4>Verifikasi tanda tangan (Node.js / n8n Code)</h4>
<pre>const [, t, v1] = header.match(/^t=(\d+),v1=([a-f0-9]{64})$/);
const hitung = crypto.createHmac('sha256', rahasia).update(`${t}.${badanMentah}`).digest('hex');
const sah = Math.abs(Date.now() / 1000 - t) &lt;= 300
    &amp;&amp; crypto.timingSafeEqual(Buffer.from(hitung), Buffer.from(v1));</pre>
        </div>

        @foreach ($grup as $nama => $daftar)
            <h2 id="grup-{{ Str::slug($nama) }}">{{ $nama }}</h2>
            @foreach ($daftar as $e)
                @php
                    $op = $spek['paths']['/'.$e->jalur][strtolower($e->metode)];
                    $param = array_values(array_filter($op['parameters'] ?? [], fn (array $p): bool => $p['in'] !== 'header'));
                @endphp
                <article id="{{ $e->operationId() }}" class="api-kartu ep">
                    <div class="ep-kepala">
                        <span class="metode metode-{{ strtolower($e->metode) }}">{{ $e->metode }}</span>
                        <span class="jalur">/api/v1/{{ $e->jalur }}</span>
                    </div>
                    <p style="margin-top:.5rem"><strong>{{ $e->ringkasan }}</strong></p>
                    @if ($e->deskripsi)<p class="redup">{!! $md($e->deskripsi) !!}</p>@endif
                    <p style="display:flex; flex-wrap:wrap; gap:.4rem; margin-top:.4rem">
                        <span class="pil">Skop: {{ $e->skop ?? 'tanpa skop' }}</span>
                        @foreach ($e->skopOpsional as $so)<span class="pil pil-sensitif">Opsional: {{ $so }}</span>@endforeach
                        @if ($e->idempoten)<span class="pil pil-wajib">Idempotency-Key wajib</span>@endif
                        @if ($e->dryRun)<span class="pil">Mendukung dry_run</span>@endif
                        @if ($e->skema)<span class="pil">Respons: {{ $e->skema }}{{ $e->koleksi ? '[]' : '' }}</span>@endif
                    </p>
                    @if ($param !== [])
                        <h4>Parameter</h4>
                        <table>
                            <thead><tr><th>Nama</th><th>Letak</th><th>Keterangan</th></tr></thead>
                            <tbody>
                            @foreach ($param as $p)
                                <tr><td><code>{{ $p['name'] }}</code></td><td class="redup">{{ $p['in'] === 'path' ? 'jalur' : 'query' }}</td><td>{!! $md($p['description'] ?? '') !!}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                    @isset($op['requestBody'])
                        <details>
                            <summary>Badan permintaan (JSON Schema)</summary>
                            <pre>{{ $json($op['requestBody']['content']['application/json']['schema']) }}</pre>
                        </details>
                    @endisset
                    @if ($e->skema)
                        <details>
                            <summary>Skema {{ $e->skema }}</summary>
                            <pre>{{ $json($spek['components']['schemas'][$e->skema]) }}</pre>
                        </details>
                    @endif
                </article>
            @endforeach
        @endforeach
    </main>
</div>
</body>
</html>
