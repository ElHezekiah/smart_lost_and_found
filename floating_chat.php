<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
if ($currentPage === 'login.php') {
    return;
}

$isChatLoggedIn = function_exists('is_logged_in') ? is_logged_in() : !empty($_SESSION['user_id']);
$chatHref = $isChatLoggedIn ? 'chat.php' : 'login.php';
?>
<a href="<?= e($chatHref) ?>"
   title="<?= $isChatLoggedIn ? 'Buka Pesan & Chat' : 'Login untuk Membuka Chat' ?>"
   aria-label="Chat"
   class="fixed bottom-20 right-5 z-40 w-11 h-11 rounded-full bg-slate-900 hover:bg-blue-600 text-white shadow-md border border-slate-700/40 flex items-center justify-center text-base transition hover:scale-105">
    <span>💬</span>
</a>