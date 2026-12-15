<?php
/**
 * CSV 내보내기 (엑셀에서 바로 열 수 있도록 UTF-8 BOM 포함)
 *   export.php?m=2026-12   한 달
 *   export.php?m=all       전체
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$m = query('m');
if ($m === 'all') {
    $rows = db_all(EXPENSE_SELECT . ' ORDER BY e.spent_on, e.id');
    $filename = 'gagyebu-all-' . date('Ymd') . '.csv';
} else {
    $ym = is_valid_month($m) ? $m : date('Y-m');
    $rows = array_reverse(expenses_list($ym, []));
    $filename = 'gagyebu-' . $ym . '.csv';
}

/** 엑셀 수식 주입(CSV injection) 방지 */
function csv_cell($value): string
{
    $value = (string) $value;
    if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
        $value = "'" . $value;
    }
    return $value;
}

header_remove('Pragma');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: private, no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['날짜', '요일', '카테고리', '사용처', '결제수단', '금액', '메모', '영수증', '기록한 사람'], ',', '"', '\\');
foreach ($rows as $e) {
    $cat = expense_category($e);
    fputcsv($out, [
        $e['spent_on'],
        weekday_ko($e['spent_on']),
        csv_cell($cat['name']),
        csv_cell($e['merchant']),
        payment_label((string) $e['payment_method']),
        (int) $e['amount'],
        csv_cell($e['memo']),
        $e['receipt_file_id'] ? GoogleDrive::fileViewUrl((string) $e['receipt_file_id']) : '',
        csv_cell((string) ($e['author_name'] ?? '')),
    ], ',', '"', '\\');
}
fclose($out);
