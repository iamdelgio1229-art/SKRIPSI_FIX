<?php
require_once __DIR__ . '/db.php';

session_name((require __DIR__ . '/../config/config.php')['app']['session_name']);
session_start();

function login(string $phone, string $password): bool {
  $pdo = get_pdo();
  $stmt = $pdo->prepare("SELECT * FROM users WHERE phone = ? AND is_active = 1 LIMIT 1");
  $stmt->execute([$phone]);
  $u = $stmt->fetch();
  if (!$u) return false;
  if (!password_verify($password, $u['password_hash'])) return false;
  $_SESSION['user'] = [
    'id' => $u['id'],
    'name' => $u['name'],
    'role' => $u['role'],
    'phone' => $u['phone']
  ];
  return true;
}

function require_login() {
  if (empty($_SESSION['user'])) {
    header('Location: /index.php');
    exit;
  }
}

function require_role(array $roles) {
  require_login();
  if (!in_array($_SESSION['user']['role'], $roles, true)) {
    http_response_code(403);
    echo "Forbidden";
    exit;
  }
}

function current_user() {
  return $_SESSION['user'] ?? null;
}

function logout() {
  $_SESSION = [];
  session_destroy();
}