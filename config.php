<?php
// config.php

date_default_timezone_set('Asia/Jakarta');

$host     = '127.0.0.1';
$dbname   = 'smart_lost_found_polmed';$username = 'root';
$password = '';$charset  = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn,$username, $password,$options);
} catch (PDOException $e) {
    die("Koneksi ke database gagal: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}