<?php
/**
 * 구글 OAuth 리디렉션 URI (구글 동의 화면에서 돌아오는 곳)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_admin();

$saved = $_SESSION['google_oauth'] ?? null;
unset($_SESSION['google_oauth']);

$state = query('state');
if (!is_array($saved) || empty($saved['state']) || $state === '' || !hash_equals((string) $saved['state'], $state) || time() - (int) $saved['at'] > 900) {
    flash('error', '연결 요청이 만료되었거나 올바르지 않아요. 설정 화면에서 다시 시도해 주세요.');
    redirect('settings.php#drive');
}

$error = query('error');
if ($error !== '') {
    flash('error', $error === 'access_denied' ? '구글 드라이브 연결을 취소했어요.' : '구글 인증 오류: ' . str_cut($error, 100));
    redirect('settings.php#drive');
}

$code = query('code');
if ($code === '') {
    flash('error', '구글에서 인증 코드를 받지 못했어요.');
    redirect('settings.php#drive');
}

try {
    GoogleDrive::instance()->connectWithCode($code);
    flash('success', '구글 드라이브를 연결했어요. 이제 영수증 사진을 올릴 수 있어요.');
} catch (DriveException $e) {
    error_log('[gagyebu] google connect failed: ' . $e->getMessage());
    flash('error', $e->getMessage());
}
redirect('settings.php#drive');
