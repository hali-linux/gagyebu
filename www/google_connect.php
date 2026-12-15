<?php
/**
 * 구글 드라이브 연결 시작 / 연결 해제 (관리자, POST)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_admin();
verify_csrf();

$drive = GoogleDrive::instance();
if (!$drive->isConfigured()) {
    flash('error', 'config.php 에 구글 OAuth 클라이언트 정보와 app_key 를 먼저 입력해 주세요.');
    redirect('settings.php#drive');
}

$action = input('action');
if ($action === 'disconnect') {
    $drive->disconnect();
    flash('success', '구글 드라이브 연결을 해제했어요.');
    redirect('settings.php#drive');
}

if ($action !== 'connect') {
    abort(400, '알 수 없는 요청입니다.');
}

// CSRF 방지용 state 값을 세션에 저장하고 구글 동의 화면으로 이동
$state = random_token(24);
$_SESSION['google_oauth'] = ['state' => $state, 'at' => time()];
header('Location: ' . $drive->authUrl($state), true, 303);
exit;
