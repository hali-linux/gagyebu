<?php
/**
 * 영수증 보기 (구글 드라이브 → 로그인한 사용자에게만 전달)
 *
 * 영수증 파일은 드라이브에서 비공개로 유지되고, 이 페이지가 로그인 여부를 확인한 뒤 대신 내려받아 보여 줍니다.
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$expense = expense_find((int) query('id'));
if (!$expense || empty($expense['receipt_file_id'])) {
    abort(404, '영수증이 없습니다.');
}

$mimes = receipt_mimes();
$mime = (string) $expense['receipt_mime'];
if (!isset($mimes[$mime])) {
    $mime = 'application/octet-stream';
}

try {
    $file = GoogleDrive::instance()->download((string) $expense['receipt_file_id']);
} catch (DriveNotFoundException $e) {
    abort(404, $e->getMessage());
} catch (DriveException $e) {
    render_error_page(503, '영수증을 불러오지 못했어요', $e->getMessage());
}

$ext = $mimes[$mime] ?? 'bin';
$name = (string) ($expense['receipt_name'] ?: ('receipt-' . (int) $expense['id'] . '.' . $ext));
$disposition = query('download') === '1' ? 'attachment' : 'inline';

header_remove('Pragma');
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($file['body']));
header('Cache-Control: private, max-age=86400');
header('Content-Disposition: ' . $disposition . '; filename="receipt-' . (int) $expense['id'] . '.' . $ext . '"; filename*=UTF-8\'\'' . rawurlencode($name));
if (strpos($mime, 'image/') === 0) {
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
}
echo $file['body'];
