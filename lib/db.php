<?php
function get_pdo(): PDO
{
  static $pdo = null;
  if ($pdo) return $pdo;

  $config = require __DIR__ . '/../config/config.php';
  $dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $config['db']['host'],
    $config['db']['port'],
    $config['db']['name'],
    $config['db']['charset']
  );
  $pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  date_default_timezone_set($config['app']['timezone'] ?? 'UTC');
  return $pdo;
}
