<?php
/**
 * notify.php
 * send_whatsapp($phone, $message): bool
 *
 * Implementasi ini mengirim POST form-data (target,message) ke base_url dari config.php
 * sesuai pola yang bekerja: header 'Authorization: <apiKey>' (tanpa "Bearer") dan nomor
 * dinormalisasi menjadi "62..." (tanpa plus).
 *
 * Menulis log ke error_log dengan tag [WA-CONFIG] untuk debugging.
 */

if (!function_exists('notify_wa_normalize_phone')) {
  function notify_wa_normalize_phone(?string $phone): ?string {
    if ($phone === null) return null;
    $p = trim($phone);
    // remove non-digits
    $p = preg_replace('/\D+/', '', $p);
    if ($p === '') return null;
    // if starts with 0 => convert to 62...
    if ($p[0] === '0') return '62' . substr($p, 1);
    // if starts with 8 => assume local, convert to 62...
    if ($p[0] === '8') return '62' . $p;
    // if starts with country code (e.g., 62...) return as-is
    return $p;
  }
}

if (!function_exists('send_whatsapp')) {
  function send_whatsapp(string $phone, string $message): bool {
    $cfgPath = __DIR__ . '/../config/config.php';
    if (!file_exists($cfgPath)) {
      error_log('[WA-CONFIG] config.php not found: ' . $cfgPath);
      return false;
    }

    $cfgAll = @require $cfgPath;
    if (!is_array($cfgAll) || empty($cfgAll['foonte'])) {
      error_log('[WA-CONFIG] foonte config missing or invalid in config.php');
      return false;
    }
    $gw = $cfgAll['foonte'];

    if (empty($gw['enabled'])) {
      error_log('[WA-CONFIG] gateway disabled in config');
      return false;
    }

    $apiKey = $gw['api_key'] ?? '';
    $baseUrl = rtrim((string)($gw['base_url'] ?? ''), " \t\n\r\/");
    if ($apiKey === '' || $baseUrl === '') {
      error_log('[WA-CONFIG] api_key or base_url missing in config');
      return false;
    }

    $target = notify_wa_normalize_phone($phone);
    if ($target === null) {
      error_log('[WA-CONFIG] invalid phone provided: ' . var_export($phone, true));
      return false;
    }

    $postFields = [
      'target' => $target,
      'message' => $message,
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_POST => true,
      CURLOPT_POSTFIELDS => $postFields,
      CURLOPT_HTTPHEADER => [
        // Important: header format that worked for your gateway
        'Authorization: ' . $apiKey,
      ],
      CURLOPT_TIMEOUT => 15,
      CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Log attempt for debugging
    $meta = [
      'to' => $target,
      'url' => $baseUrl,
      'http_code' => $code,
      'curl_err' => $err ?: null,
      'payload_preview' => mb_substr(json_encode($postFields), 0, 1000),
      'ts' => date('c'),
    ];
    error_log('[WA-CONFIG] send attempt: ' . json_encode($meta) . ' resp=' . substr((string)$resp, 0, 2000));

    if ($err) {
      error_log('[WA-CONFIG] curl_error: ' . $err);
      return false;
    }

    if ($code < 200 || $code >= 300) {
      error_log('[WA-CONFIG] http_error code=' . $code . ' resp=' . substr((string)$resp, 0, 2000));
      return false;
    }

    // If API returns JSON, try to parse and confirm success (but accept non-JSON 2xx as success)
    $json = json_decode((string)$resp, true);
    if (is_array($json)) {
      // common success indicators
      if (
        (isset($json['status']) && in_array(strtolower((string)$json['status']), ['success','ok','sent'])) ||
        (!empty($json['detail']) && stripos((string)$json['detail'], 'success') !== false) ||
        (!empty($json['id'])) ||
        (isset($json['process']) && in_array(strtolower((string)$json['process']), ['pending','queue','queued','success','sent'], true))
      ) {
        return true;
      }
      // 2xx but unexpected body — log and treat as failure to be safe
      error_log('[WA-CONFIG] unexpected response body: ' . substr((string)$resp, 0, 2000));
      return false;
    }

    // non-JSON but HTTP 2xx — treat as success (matches working behaviour)
    return true;
  }
}