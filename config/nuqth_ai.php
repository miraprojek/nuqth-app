<?php

/*
|--------------------------------------------------------------------------
| AiGateway — penyedia, tarif, dan batas pemakaian (SPEC §6.5, §10.4, D-128)
|--------------------------------------------------------------------------
|
| Kunci API HANYA dari .env (config/services.php → services.ai.penyedia.*). Urutan penyedia
| (1 utama + maks. 3 cadangan) dibaca dari pengaturan `ai.urutan_penyedia`; bila kosong dipakai
| `urutan_bawaan` di bawah. Penyedia tanpa kunci dilewati, kecuali `fake` (luring, untuk lokal & tes).
|
*/

return [
    'penyedia' => [
        'fake' => ['label' => 'Palsu (luring, untuk lokal & tes)', 'model' => 'nuqth-palsu-1'],
        'groq' => ['label' => 'Groq', 'model' => 'llama-3.3-70b-versatile', 'base_url' => 'https://api.groq.com/openai/v1'],
        'openai' => ['label' => 'OpenAI', 'model' => 'gpt-4o-mini', 'base_url' => 'https://api.openai.com/v1'],
        'gemini' => ['label' => 'Google Gemini', 'model' => 'gemini-2.0-flash', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta'],
        'anthropic' => ['label' => 'Anthropic Claude', 'model' => 'claude-haiku-5-5', 'base_url' => 'https://api.anthropic.com'],
        'kustom' => ['label' => 'Kustom (kompatibel OpenAI)', 'model' => '', 'base_url' => ''],
    ],

    // Dipakai bila pengaturan `ai.urutan_penyedia` kosong. Driver lama `AI_DRIVER` (Fase 8) tetap dihormati.
    'urutan_bawaan' => array_values(array_filter(explode(',', (string) env('AI_URUTAN', (string) env('AI_DRIVER', ''))), fn (string $d): bool => $d !== '' && $d !== 'kb')),

    // Tarif estimasi, rupiah per 1 juta token [masuk, keluar]. Hanya untuk perkiraan biaya & anggaran.
    'tarif' => [
        'fake' => [0, 0],
        'groq' => [9_500, 12_500],
        'openai' => [2_400, 9_600],
        'gemini' => [1_600, 6_400],
        'anthropic' => [16_000, 80_000],
        'kustom' => [0, 0],
    ],

    // Pemutus sirkuit per penyedia (SPEC §10.4).
    'istirahat' => [
        'rate_limit_detik' => 180,
        'kuota_habis_detik' => 3600,
        'gagal_beruntun' => 3,
        'gagal_detik' => 300,
    ],

    'batas_serentak' => 4,
    'maks_token_keluar' => 700,
];
