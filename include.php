<?php
// include.php

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

$timeoutDetik = 30 * 60; // 30 menit tidak aktif

if (!empty($_SESSION['user_id'])) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) >$timeoutDetik) {
        session_unset();
        session_destroy();
        header("Location: login.php?timeout=1");
        exit;
    }
    $_SESSION['last_activity'] = time();
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function require_login(string $redirectTo = 'login.php'): void
{
    if (!is_logged_in()) {
        header("Location: {$redirectTo}");
        exit;
    }
}

function require_admin(string $redirectTo = 'beranda.php'): void
{
    require_login();
    if (($_SESSION['role'] ?? '') !== 'Admin') {
        header("Location: {$redirectTo}");
        exit;
    }
}

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}