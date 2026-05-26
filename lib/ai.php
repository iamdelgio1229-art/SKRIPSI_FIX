<?php
// Simple AI config helper
require_once __DIR__ . '/db.php';

function get_ai_config(): array {
  $cfg = require __DIR__ . '/../config/config.php';
  return $cfg['ai'] ?? [];
}

function is_ai_enabled(): bool {
  $ai = get_ai_config();
  return !empty($ai['enabled']);
}

function get_ai_provider(): string {
  $ai = get_ai_config();
  return $ai['provider'] ?? '';
}

function get_ai_provider_config(string $prov): array {
  $ai = get_ai_config();
  return $ai['providers'][$prov] ?? [];
}

// Convenience: check if the named provider is enabled
function is_provider_enabled(string $prov): bool {
  $p = get_ai_provider_config($prov);
  return !empty($p['enabled']);
}

?>
