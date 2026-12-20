<?php
/**
 * 지출 삭제 (POST)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();
verify_csrf();

$expense = expense_find((int) input('id'));
if (!$expense) {
    abort(404, '지출 기록을 찾을 수 없습니다. 이미 삭제되었을 수 있어요.');
}

$cleaned = delete_expense($expense);
flash($cleaned ? 'success' : 'warning', $cleaned
    ? '삭제했어요.'
    : '기록은 삭제했지만 구글 드라이브의 영수증 파일은 정리하지 못했어요. 드라이브에서 직접 지워 주세요.');
redirect('expenses.php?m=' . substr($expense['spent_on'], 0, 7) . '&day=' . (int) substr($expense['spent_on'], 8, 2));
