<?php
/**
 * 데이터 조회/저장 (카테고리, 지출, 영수증)
 */
defined('APP_ROOT') || exit;

/* ---------------------------------------------------------------
 * 카테고리
 * ------------------------------------------------------------- */

/** 설치할 때 만들어지는 기본 카테고리 [이름, 아이콘, 색] */
function default_categories(): array
{
    return [
        ['식비', '🍚', '#E8664A'],
        ['카페·간식', '☕', '#A0714F'],
        ['생활용품', '🧴', '#00A88A'],
        ['교통·차량', '🚌', '#257DE0'],
        ['주거·통신', '🏠', '#6A4CE2'],
        ['의료·건강', '💊', '#0AAC23'],
        ['교육', '📚', '#E09A00'],
        ['문화·여가', '🎬', '#E24D8B'],
        ['쇼핑·의류', '🛍️', '#EC4647'],
        ['경조사·선물', '🎁', '#D9822B'],
        ['기타', '📦', '#64748B'],
    ];
}

/** 카테고리 색 견본 */
function category_colors(): array
{
    return [
        '#E8664A' => '코랄',
        '#D9822B' => '오렌지',
        '#E09A00' => '머스터드',
        '#0AAC23' => '그린',
        '#00A88A' => '청록',
        '#257DE0' => '블루',
        '#6A4CE2' => '바이올렛',
        '#E24D8B' => '핑크',
        '#EC4647' => '레드',
        '#A0714F' => '브라운',
        '#64748B' => '슬레이트',
    ];
}

/** 카테고리 아이콘 추천 */
function category_icon_suggestions(): array
{
    return ['🍚', '🍜', '🍺', '☕', '🍰', '🛒', '🧴', '🚌', '🚗', '⛽', '🏠', '📱', '💡', '💊', '🏥', '📚', '✏️', '🎬', '🎮', '✈️', '🛍️', '👕', '💄', '🎁', '🐶', '👶', '💳', '📦'];
}

function categories(bool $withInactive = false): array
{
    static $cache = [];
    $key = $withInactive ? 'all' : 'active';
    if (!isset($cache[$key])) {
        $cache[$key] = db_all('SELECT * FROM categories' . ($withInactive ? '' : ' WHERE is_active = 1') . ' ORDER BY sort_order, id');
    }
    return $cache[$key];
}

/** id => 카테고리 (숨긴 것 포함) */
function categories_by_id(): array
{
    $map = [];
    foreach (categories(true) as $c) {
        $map[(int) $c['id']] = $c;
    }
    return $map;
}

function category_find(int $id): ?array
{
    return db_one('SELECT * FROM categories WHERE id = ?', [$id]);
}

/** 미분류(삭제된 카테고리) 표시용 */
function uncategorized(): array
{
    return ['id' => 0, 'name' => '미분류', 'icon' => '❔', 'color' => '#64748B'];
}

/* ---------------------------------------------------------------
 * 지출
 * ------------------------------------------------------------- */

const EXPENSE_SELECT = 'SELECT e.*, c.name AS cat_name, c.icon AS cat_icon, c.color AS cat_color, u.display_name AS author_name
    FROM expenses e
    LEFT JOIN categories c ON c.id = e.category_id
    LEFT JOIN users u ON u.id = e.created_by';

function expense_find(int $id): ?array
{
    return db_one(EXPENSE_SELECT . ' WHERE e.id = ?', [$id]);
}

/** 지출 행에서 카테고리 정보만 추출 */
function expense_category(array $e): array
{
    if (empty($e['category_id']) || $e['cat_name'] === null) {
        return uncategorized();
    }
    return ['id' => (int) $e['category_id'], 'name' => $e['cat_name'], 'icon' => $e['cat_icon'], 'color' => $e['cat_color']];
}

/** 목록 화면 필터 (GET) */
function expense_filters(): array
{
    $pay = query('pay');
    $rc = query('rc');
    $d = (int) query('d');
    return [
        'cat' => max(0, (int) query('cat')),
        'pay' => array_key_exists($pay, payment_methods()) ? $pay : '',
        'q' => str_cut(query('q'), 50),
        'rc' => in_array($rc, ['1', '0'], true) ? $rc : '',
        'd' => ($d >= 1 && $d <= 31) ? $d : 0,
    ];
}

function expenses_list(string $ym, array $f, int $limit = 0): array
{
    [$start, $end] = month_range($ym);
    if (!empty($f['d']) && $f['d'] <= days_in_month($ym)) {
        $start = sprintf('%s-%02d', $ym, $f['d']);
        $end = date('Y-m-d', strtotime($start . ' +1 day'));
    }
    $where = ['e.spent_on >= :start', 'e.spent_on < :end'];
    $params = ['start' => $start, 'end' => $end];
    if (!empty($f['cat'])) {
        $where[] = 'e.category_id = :cat';
        $params['cat'] = (int) $f['cat'];
    }
    if (!empty($f['pay'])) {
        $where[] = 'e.payment_method = :pay';
        $params['pay'] = $f['pay'];
    }
    if (isset($f['q']) && $f['q'] !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
        $where[] = '(e.merchant LIKE :q1 OR e.memo LIKE :q2)';
        $params['q1'] = $like;
        $params['q2'] = $like;
    }
    if (($f['rc'] ?? '') === '1') {
        $where[] = 'e.receipt_file_id IS NOT NULL';
    } elseif (($f['rc'] ?? '') === '0') {
        $where[] = 'e.receipt_file_id IS NULL';
    }
    $sql = EXPENSE_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY e.spent_on DESC, e.id DESC';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit;
    }
    return db_all($sql, $params);
}

function sum_between(string $start, string $end): int
{
    return (int) db_value('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE spent_on >= ? AND spent_on < ?', [$start, $end]);
}

/** ['count' => 건수, 'total' => 합계, 'with_receipt' => 영수증 첨부 건수] */
function month_summary(string $ym): array
{
    [$start, $end] = month_range($ym);
    $row = db_one(
        'SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total, COALESCE(MAX(amount), 0) AS max_amount,
                SUM(CASE WHEN receipt_file_id IS NULL THEN 0 ELSE 1 END) AS with_receipt
         FROM expenses WHERE spent_on >= ? AND spent_on < ?',
        [$start, $end]
    );
    return [
        'count' => (int) ($row['cnt'] ?? 0),
        'total' => (int) ($row['total'] ?? 0),
        'max' => (int) ($row['max_amount'] ?? 0),
        'with_receipt' => (int) ($row['with_receipt'] ?? 0),
    ];
}

/** 카테고리별 합계 (큰 순서) */
function category_totals(string $ym): array
{
    [$start, $end] = month_range($ym);
    $rows = db_all(
        'SELECT category_id, SUM(amount) AS total, COUNT(*) AS cnt FROM expenses
         WHERE spent_on >= ? AND spent_on < ? GROUP BY category_id',
        [$start, $end]
    );
    $cats = categories_by_id();
    $out = [];
    foreach ($rows as $r) {
        $cid = (int) $r['category_id'];
        $cat = $cats[$cid] ?? uncategorized();
        $out[] = ['category' => $cat, 'total' => (int) $r['total'], 'count' => (int) $r['cnt']];
    }
    usort($out, function ($a, $b) {
        return $b['total'] <=> $a['total'];
    });
    return $out;
}

/** 날짜별 건수·합계: [일 => ['count' => 건수, 'sum' => 합계]] (날짜 순) */
function daily_stats(string $ym): array
{
    [$start, $end] = month_range($ym);
    // MySQL 8 은 GROUP BY 결과를 정렬해 주지 않으므로 ORDER BY 를 꼭 붙입니다.
    $rows = db_all(
        'SELECT spent_on, COUNT(*) AS cnt, SUM(amount) AS total FROM expenses
         WHERE spent_on >= ? AND spent_on < ? GROUP BY spent_on ORDER BY spent_on',
        [$start, $end]
    );
    $out = [];
    foreach ($rows as $r) {
        $out[(int) substr($r['spent_on'], 8, 2)] = ['count' => (int) $r['cnt'], 'sum' => (int) $r['total']];
    }
    return $out;
}

/** 최근에 쓴 사용처 (입력 자동완성) */
function recent_merchants(int $limit = 40): array
{
    $rows = db_all("SELECT merchant FROM expenses WHERE merchant <> '' GROUP BY merchant ORDER BY MAX(id) DESC LIMIT " . (int) $limit);
    return array_column($rows, 'merchant');
}

/* ---------------------------------------------------------------
 * 영수증 업로드 처리
 * ------------------------------------------------------------- */

/** 허용하는 영수증 형식: MIME => 확장자 */
function receipt_mimes(): array
{
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
        'application/pdf' => 'pdf',
    ];
}

/** 파일 내용으로 실제 형식을 판별 (확장자/브라우저 정보는 믿지 않음) */
function detect_mime(string $path): string
{
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($path);
    }
    if ($mime === '' || $mime === 'application/octet-stream') {
        $info = @getimagesize($path);
        if ($info && !empty($info['mime'])) {
            $mime = $info['mime'];
        }
    }
    if ($mime === '' || $mime === 'application/octet-stream') {
        $head = (string) file_get_contents($path, false, null, 0, 16);
        if (strncmp($head, '%PDF-', 5) === 0) {
            $mime = 'application/pdf';
        } elseif (substr($head, 4, 4) === 'ftyp' && in_array(substr($head, 8, 4), ['heic', 'heix', 'hevc', 'heim', 'heis', 'mif1', 'msf1'], true)) {
            $mime = substr($head, 8, 4) === 'mif1' ? 'image/heif' : 'image/heic';
        }
    }
    return $mime;
}

/**
 * $_FILES['receipt'] 검사
 * @return array{tmp:string,mime:string,ext:string,size:int}|null  파일이 없으면 null
 */
function receipt_from_request(array &$errors): ?array
{
    $f = $_FILES['receipt'] ?? null;
    if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
        return null;
    }
    $code = (int) $f['error'];
    if ($code === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $limit = effective_upload_limit();
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        $errors['receipt'] = '파일이 너무 큽니다. ' . format_bytes($limit) . ' 이하로 올려 주세요.';
        return null;
    }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        $errors['receipt'] = '파일 업로드에 실패했습니다. 다시 시도해 주세요. (오류 코드 ' . $code . ')';
        return null;
    }
    $size = (int) filesize($f['tmp_name']);
    if ($size <= 0) {
        $errors['receipt'] = '빈 파일입니다.';
        return null;
    }
    if ($size > $limit) {
        $errors['receipt'] = '파일이 너무 큽니다. ' . format_bytes($limit) . ' 이하로 올려 주세요.';
        return null;
    }
    $mime = detect_mime($f['tmp_name']);
    $allowed = receipt_mimes();
    if (!isset($allowed[$mime])) {
        $errors['receipt'] = '사진(JPG, PNG, WEBP, HEIC) 또는 PDF 파일만 올릴 수 있습니다.';
        return null;
    }
    return ['tmp' => (string) $f['tmp_name'], 'mime' => $mime, 'ext' => $allowed[$mime], 'size' => $size];
}

/** 드라이브에 저장할 파일 이름: 2026-12-15_식비_스타벅스_12000원_#15.jpg */
function receipt_filename(int $id, array $data, string $categoryName, string $ext): string
{
    $parts = [$data['spent_on'], $categoryName];
    $merchant = trim(preg_replace('/[\\\\\/:*?"<>|\r\n\t]+/u', ' ', (string) $data['merchant']));
    if ($merchant !== '') {
        $parts[] = str_cut($merchant, 40);
    }
    $parts[] = $data['amount'] . '원';
    $parts[] = '#' . $id;
    return implode('_', $parts) . '.' . $ext;
}

/**
 * 지출 저장 (+ 영수증 업로드). 드라이브 업로드가 실패하면 지출도 저장하지 않습니다.
 *
 * 드라이브 호출은 DB 트랜잭션 밖에서 합니다. (토큰 갱신·만료 표시처럼 드라이브 쪽에서
 * 저장하는 설정값이 지출 저장 실패와 함께 되돌려지면 안 되기 때문)
 *
 * @param array $data spent_on, amount, category_id, merchant, payment_method, memo
 * @return int 지출 id
 */
function save_expense(?array $existing, array $data, ?array $upload, bool $removeReceipt, array $user): int
{
    $drive = GoogleDrive::instance();
    $oldFile = $existing['receipt_file_id'] ?? null;
    $now = now();
    $fields = [
        $data['spent_on'], (int) $data['amount'], $data['category_id'], $data['merchant'],
        $data['payment_method'], $data['memo'], (int) $user['id'], $now,
    ];

    // 1) 새 지출이면 먼저 행을 만들어 번호(id)를 받습니다. (영수증 파일 이름에 사용)
    $created = false;
    if ($existing) {
        $id = (int) $existing['id'];
    } else {
        $id = db_insert(
            'INSERT INTO expenses (spent_on, amount, category_id, merchant, payment_method, memo, updated_by, updated_at, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array_merge($fields, [(int) $user['id'], $now])
        );
        $created = true;
    }

    // 2) 영수증 업로드
    $file = null;
    $name = null;
    if ($upload) {
        $cat = $data['category_id'] ? category_find((int) $data['category_id']) : null;
        $catName = $cat['name'] ?? '미분류';
        $name = receipt_filename($id, $data, $catName, $upload['ext']);
        $desc = sprintf('가계부 #%d | %s | %s | %s', $id, $data['spent_on'], $catName, won((int) $data['amount']));
        if ($data['memo'] !== '') {
            $desc .= ' | ' . $data['memo'];
        }
        try {
            $file = $drive->uploadReceipt($upload['tmp'], $name, $upload['mime'], substr($data['spent_on'], 0, 7), $desc);
        } catch (Throwable $e) {
            if ($created) {
                db_run('DELETE FROM expenses WHERE id = ?', [$id]);
            }
            throw $e;
        }
    }

    // 3) 지출 내용 + 영수증 정보 저장
    try {
        $receiptSql = '';
        $receiptParams = [];
        if ($file) {
            $receiptSql = ', receipt_file_id = ?, receipt_mime = ?, receipt_name = ?';
            $receiptParams = [(string) $file['id'], $upload['mime'], $name];
        } elseif ($removeReceipt && $oldFile) {
            $receiptSql = ', receipt_file_id = NULL, receipt_mime = NULL, receipt_name = NULL';
        }
        db_run(
            'UPDATE expenses SET spent_on = ?, amount = ?, category_id = ?, merchant = ?, payment_method = ?, memo = ?, updated_by = ?, updated_at = ?'
            . $receiptSql . ' WHERE id = ?',
            array_merge($fields, $receiptParams, [$id])
        );
    } catch (Throwable $e) {
        if ($file) {
            try {
                $drive->trash((string) $file['id']);
            } catch (Throwable $ignored) {
            }
        }
        if ($created) {
            db_run('DELETE FROM expenses WHERE id = ?', [$id]);
        }
        throw $e;
    }

    // 4) 교체/삭제된 이전 영수증은 드라이브 휴지통으로
    if ($oldFile && ($file || $removeReceipt)) {
        try {
            $drive->trash($oldFile);
        } catch (Throwable $e) {
            error_log('[gagyebu] old receipt trash failed: ' . $e->getMessage());
        }
    }
    return $id;
}

/** 지출 삭제. 영수증은 드라이브 휴지통으로 이동. @return bool 영수증 정리 성공 여부 */
function delete_expense(array $expense): bool
{
    db_run('DELETE FROM expenses WHERE id = ?', [$expense['id']]);
    if (!empty($expense['receipt_file_id'])) {
        try {
            GoogleDrive::instance()->trash($expense['receipt_file_id']);
        } catch (Throwable $e) {
            error_log('[gagyebu] receipt trash failed: ' . $e->getMessage());
            return false;
        }
    }
    return true;
}
