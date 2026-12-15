<?php
require __DIR__ . '/app/bootstrap.php';

// 로그아웃은 CSRF 토큰이 있는 POST 로만 처리 (다른 사이트가 강제로 로그아웃시키지 못하게)
if (!is_post()) {
    redirect('index.php');
}
verify_csrf();
logout_user();

session_boot_after_logout();
redirect('login.php');

function session_boot_after_logout(): void
{
    // 로그아웃 안내 메시지를 위해 새 세션을 엽니다.
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    flash('info', '로그아웃했습니다.');
}
