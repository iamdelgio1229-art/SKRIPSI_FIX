<?php
// Konfigurasi dasar aplikasi
return [
  'db' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'saw_app',
    'user' => 'root',
    'pass' => '',
    'charset' => 'utf8mb4',
  ],
  // WhatsApp Gateway (Fonnte)
  'foonte' => [
    'enabled' => true,
    // PERBAIKAN: domain Fonnte pakai dua 'n'
    'base_url' => 'https://api.fonnte.com/send',
    // CATATAN KEAMANAN: Pertimbangkan rotasi API key jika pernah terpublikasi
    'api_key' => 'N1aTY755p9XfJdmXYz9i',
    // Fonnte tidak memerlukan 'sender' di payload; token sudah terkait device
    // Biarkan nilai ini untuk kompatibilitas fungsi generik, tapi tidak dipakai saat mode Fonnte
    'sender' => '6289694801197',

    // NEW: kontrol granular untuk mengirim notifikasi saat approve/reject.
    // Jika false, persetujuan tidak akan memanggil fungsi pengirim WA.
    // Default: false (aman)
    'notify_on_approval' => true,
  ],
  'app' => [
    'base_url' => 'public',
    'session_name' => 'SAWAPPSESS',
    'timezone' => 'Asia/Jakarta'
  ],
  // AI / LLM provider configuration
  'ai' => [
    // Global enable switch for AI features
    'enabled' => true,
    // Default provider identifier to use for all clients
    // Use value 'claude_haiku_4_5' to enable Claude Haiku 4.5
    'provider' => 'claude_haiku_4_5',
    // Optional per-provider config (API keys, endpoints)
    'providers' => [
      'claude_haiku_4_5' => [
        'enabled' => true,
        'api_key' => '',
        'base_url' => '',
      ]
    ]
  ]
];
