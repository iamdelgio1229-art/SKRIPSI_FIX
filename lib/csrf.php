<?php
// Simple CSRF helper
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

function csrf_token(): string {
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

function csrf_field(): string {
  return '<input type="hidden" name="csrf_token" value="'.htmlspecialchars(csrf_token()).'">';
}

function csrf_json_ok(?string $token): bool {
  return hash_equals($_SESSION['csrf_token'] ?? '', $token ?? '');
}

function csrf_validate_or_die(): void {
  $t = $_POST['csrf_token'] ?? '';
  if (!hash_equals($_SESSION['csrf_token'] ?? '', $t)) {
    http_response_code(400);
    echo "Invalid CSRF token";
    exit;
  }
}