<?php
/**
 * 지출 기록 / 수정 (+ 영수증 사진 업로드)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();
$drive = GoogleDrive::instance();

$id = (int) query('id');
$expense = null;
if ($id > 0) {
    $expense = expense_find($id);
    if (!$expense) {
        abort(404, '지출 기록을 찾을 수 없습니다. 이미 삭제되었을 수 있어요.');
    }
}

$cats = categories();
// 숨긴 카테고리로 기록된 지출을 수정할 때는 그 카테고리도 보여 줌
if ($expense && $expense['category_id'] && !in_array((int) $expense['category_id'], array_map('intval', array_column($cats, 'id')), true)) {
    $hidden = category_find((int) $expense['category_id']);
    if ($hidden) {
        $cats[] = $hidden;
    }
}

$prefDate = query('date');
if ($expense) {
    $form = [
        'amount' => (string) (int) $expense['amount'],
        'spent_on' => $expense['spent_on'],
        'category_id' => (int) $expense['category_id'],
        'merchant' => $expense['merchant'],
        'payment_method' => $expense['payment_method'],
        'memo' => $expense['memo'],
    ];
} else {
    $lastPay = (string) ($_SESSION['last_payment'] ?? 'card');
    $form = [
        'amount' => '',
        'spent_on' => is_valid_date($prefDate) ? $prefDate : date('Y-m-d'),
        'category_id' => 0,
        'merchant' => '',
        'payment_method' => array_key_exists($lastPay, payment_methods()) ? $lastPay : 'card',
        'memo' => '',
    ];
}
$errors = [];
$fileLost = false;

if (is_post()) {
    verify_csrf();
    $form = [
        'amount' => preg_replace('/[^0-9]/', '', input('amount')),
        'spent_on' => input('spent_on'),
        'category_id' => (int) input('category_id'),
        'merchant' => str_cut(input('merchant'), 100),
        'payment_method' => input('payment_method'),
        'memo' => str_cut(input('memo'), 500),
    ];
    $form['amount'] = ltrim((string) $form['amount'], '0');

    if ($form['amount'] === '') {
        $errors['amount'] = '금액을 입력해 주세요.';
    } elseif (strlen($form['amount']) > 10 || (int) $form['amount'] > 9999999999) {
        $errors['amount'] = '금액이 너무 큽니다.';
    }
    if (!is_valid_date($form['spent_on'])) {
        $errors['spent_on'] = '날짜를 확인해 주세요.';
    }
    if (!in_array($form['category_id'], array_map('intval', array_column($cats, 'id')), true)) {
        $errors['category_id'] = '카테고리를 골라 주세요.';
    }
    if (!array_key_exists($form['payment_method'], payment_methods())) {
        $form['payment_method'] = 'etc';
    }

    $upload = receipt_from_request($errors);
    if ($upload && !$drive->isConnected()) {
        $errors['receipt'] = '구글 드라이브가 연결되어 있지 않아 영수증을 올릴 수 없어요. (설정 → 구글 드라이브)';
    }
    $remove = !empty($_POST['remove_receipt']) && $expense && !empty($expense['receipt_file_id']);

    if (!$errors) {
        try {
            $savedId = save_expense($expense, [
                'spent_on' => $form['spent_on'],
                'amount' => (int) $form['amount'],
                'category_id' => $form['category_id'] ?: null,
                'merchant' => $form['merchant'],
                'payment_method' => $form['payment_method'],
                'memo' => $form['memo'],
            ], $upload, $remove, $user);
            $_SESSION['last_payment'] = $form['payment_method'];
            $msg = $expense ? '수정했어요.' : won((int) $form['amount']) . ' 지출을 기록했어요.';
            if ($upload) {
                $msg .= ' 영수증은 구글 드라이브에 저장했어요.';
            }
            flash('success', $msg);
            if (!$expense && !empty($_POST['save_and_new'])) {
                redirect('expense.php?date=' . rawurlencode($form['spent_on']));
            }
            redirect('expenses.php?m=' . substr($form['spent_on'], 0, 7) . '&day=' . (int) substr($form['spent_on'], 8, 2) . '#e' . $savedId);
        } catch (DriveException $e) {
            error_log('[gagyebu] receipt upload failed: ' . $e->getMessage());
            $errors['receipt'] = $e->getMessage();
        }
    }
    $fileLost = $errors && $upload;
}

$merchants = recent_merchants();
$hasReceipt = $expense && !empty($expense['receipt_file_id']);
$isNew = !$expense;
$folderName = trim((string) config('google.folder_name', '가계부 영수증')) ?: '가계부 영수증';

page_start($isNew ? '지출 기록' : '지출 수정', $isNew ? 'add' : 'expenses', ['back' => $isNew ? 'index.php' : 'expenses.php?m=' . substr($form['spent_on'], 0, 7) . '#e' . $id]);
?>
<?php if ($errors): ?>
  <div class="note note-error" role="alert"><?= icon('alert') ?><div>입력 내용을 확인해 주세요.<?= $fileLost ? ' 영수증 파일은 다시 선택해야 해요.' : '' ?></div></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="expense-form" data-busy novalidate>
  <?= csrf_field() ?>
  <div class="form-grid">
    <section class="card form-main">
      <div class="amount-field">
        <label class="label" for="amount">얼마를 썼나요?</label>
        <div class="amount-input<?= isset($errors['amount']) ? ' is-invalid' : '' ?>">
          <input id="amount" name="amount" type="text" inputmode="numeric" autocomplete="off" placeholder="0"
                 value="<?= $form['amount'] !== '' ? h(number_format((int) $form['amount'])) : '' ?>" data-amount required<?= $isNew ? ' autofocus' : '' ?>>
          <span class="amount-unit">원</span>
        </div>
        <p class="amount-hint" data-amount-hint aria-live="polite"></p>
        <div class="quick-amounts" aria-label="금액 빠르게 더하기">
          <?php foreach ([1000 => '+1천', 5000 => '+5천', 10000 => '+1만', 50000 => '+5만', 100000 => '+10만'] as $v => $label): ?>
            <button type="button" class="qa" data-add-amount="<?= $v ?>"><?= $label ?></button>
          <?php endforeach; ?>
          <button type="button" class="qa qa-clear" data-clear-amount aria-label="금액 지우기"><?= icon('x', 'ic ic-xs') ?></button>
        </div>
        <?= field_error($errors, 'amount') ?>
      </div>

      <fieldset class="field">
        <legend class="label">카테고리</legend>
        <?php if (!$cats): ?>
          <p class="muted">사용 중인 카테고리가 없어요. <a class="link" href="categories.php">카테고리 관리</a>에서 추가해 주세요.</p>
        <?php else: ?>
          <div class="cat-grid">
            <?php foreach ($cats as $c): ?>
              <label class="cat-option">
                <input type="radio" name="category_id" value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === (int) $form['category_id'] ? ' checked' : '' ?> required>
                <span class="cat-option-box"><?= category_chip($c) ?><span class="cat-option-name"><?= h($c['name']) ?></span></span>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?= field_error($errors, 'category_id') ?>
      </fieldset>

      <div class="grid-2">
        <div class="field">
          <label class="label" for="spent_on">날짜</label>
          <input class="input" id="spent_on" name="spent_on" type="date" value="<?= h($form['spent_on']) ?>" required max="<?= h(date('Y-m-d', strtotime('+1 year'))) ?>">
          <?= field_error($errors, 'spent_on') ?>
        </div>
        <div class="field">
          <label class="label" for="merchant">사용처</label>
          <input class="input" id="merchant" name="merchant" type="text" value="<?= h($form['merchant']) ?>" maxlength="100" placeholder="예) 이마트, 스타벅스" list="merchant-list" autocomplete="off">
          <datalist id="merchant-list">
            <?php foreach ($merchants as $m): ?><option value="<?= h($m) ?>"></option><?php endforeach; ?>
          </datalist>
        </div>
      </div>

      <fieldset class="field">
        <legend class="label">결제수단</legend>
        <div class="seg" role="radiogroup">
          <?php foreach (payment_methods() as $k => $label): ?>
            <label class="seg-item">
              <input type="radio" name="payment_method" value="<?= h($k) ?>"<?= $form['payment_method'] === $k ? ' checked' : '' ?>>
              <span><?= h($label) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <div class="field">
        <label class="label" for="memo">메모 <small class="muted">(선택)</small></label>
        <textarea class="input textarea" id="memo" name="memo" rows="2" maxlength="500" placeholder="무엇을 샀는지 적어 두면 나중에 찾기 쉬워요"><?= h($form['memo']) ?></textarea>
      </div>
    </section>

    <section class="card form-side" aria-labelledby="receipt-title">
      <div class="card-head">
        <h2 class="card-title" id="receipt-title"><?= icon('receipt', 'ic ic-sm') ?> 영수증</h2>
        <?php if ($drive->isConnected()): ?><span class="badge badge-ok"><?= icon('cloud', 'ic ic-xs') ?> 드라이브 연결됨</span><?php endif; ?>
      </div>

      <?php if ($hasReceipt):
          $rmime = (string) $expense['receipt_mime'];
          $src = 'receipt.php?id=' . (int) $expense['id'] . '&v=' . substr(md5((string) $expense['receipt_file_id']), 0, 8);
          $displayable = in_array($rmime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true); ?>
        <figure class="receipt-current" data-receipt-current>
          <?php if ($displayable): ?>
            <a href="<?= h($src) ?>" target="_blank" rel="noopener" class="receipt-thumb">
              <img src="<?= h($src) ?>" alt="현재 영수증" loading="lazy" decoding="async">
            </a>
          <?php else: ?>
            <a href="<?= h($src) ?>" target="_blank" rel="noopener" class="file-card"><?= icon('file') ?><span><?= h($expense['receipt_name'] ?: '영수증 파일') ?></span></a>
          <?php endif; ?>
          <figcaption>
            <a class="link" href="<?= h($src) ?>" target="_blank" rel="noopener"><?= icon('eye', 'ic ic-xs') ?> 크게 보기</a>
            <a class="link" href="<?= h(GoogleDrive::fileViewUrl((string) $expense['receipt_file_id'])) ?>" target="_blank" rel="noopener"><?= icon('external', 'ic ic-xs') ?> 드라이브에서 열기</a>
            <label class="check check-sm"><input type="checkbox" name="remove_receipt" value="1" data-remove-receipt> 영수증 삭제</label>
          </figcaption>
        </figure>
      <?php endif; ?>

      <?php if ($drive->isConnected()): ?>
        <div class="receipt-box" data-receipt>
          <input class="receipt-input" type="file" id="receipt" name="receipt" accept="image/*,application/pdf" aria-describedby="receipt-help" data-max="<?= (int) effective_upload_limit() ?>">
          <div class="receipt-preview" data-receipt-preview hidden></div>
          <div class="receipt-actions">
            <button type="button" class="btn btn-soft" data-pick="camera"><?= icon('camera') ?><span>사진 찍기</span></button>
            <button type="button" class="btn btn-soft" data-pick="file"><?= icon('image') ?><span>앨범·파일</span></button>
          </div>
          <p class="hint" id="receipt-help" data-receipt-info>
            <?= $hasReceipt ? '새 사진을 고르면 기존 영수증을 교체해요. ' : '' ?>사진은 자동으로 알맞게 줄여서
            구글 드라이브 <strong><?= h($folderName) ?>/<?= h(substr($form['spent_on'], 0, 7)) ?></strong> 폴더에 저장돼요. (최대 <?= h(format_bytes(effective_upload_limit())) ?>)
          </p>
        </div>
      <?php else: ?>
        <div class="note note-info">
          <?= icon('cloud') ?>
          <div>
            구글 드라이브가 연결되지 않아 지금은 영수증을 올릴 수 없어요. 지출은 그대로 기록할 수 있어요.
            <?php if (is_admin($user)): ?><br><a class="link" href="settings.php#drive">구글 드라이브 연결하기</a><?php else: ?><br>관리자에게 연결을 요청해 주세요.<?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
      <?= field_error($errors, 'receipt') ?>

      <?php if ($expense): ?>
        <dl class="meta-list">
          <div><dt>기록</dt><dd><?= h(($expense['author_name'] ?? '알 수 없음') . ' · ' . date('Y.m.d H:i', strtotime($expense['created_at']))) ?></dd></div>
          <?php if ($expense['updated_at'] !== $expense['created_at']): ?>
            <div><dt>수정</dt><dd><?= h(date('Y.m.d H:i', strtotime($expense['updated_at']))) ?></dd></div>
          <?php endif; ?>
        </dl>
      <?php endif; ?>
    </section>
  </div>

  <div class="form-actions">
    <?php if ($isNew): ?>
      <button class="btn btn-ghost btn-lg" type="submit" name="save_and_new" value="1" data-busy-text="저장하는 중…">저장하고 하나 더</button>
    <?php else: ?>
      <a class="btn btn-ghost btn-lg" href="expenses.php?m=<?= h(substr($form['spent_on'], 0, 7)) ?>">취소</a>
    <?php endif; ?>
    <button class="btn btn-primary btn-lg" type="submit" data-busy-text="저장하는 중…"><?= icon('check') ?><span><?= $isNew ? '기록하기' : '저장하기' ?></span></button>
  </div>
</form>

<?php if ($expense): ?>
  <form method="post" action="expense_delete.php" class="danger-zone" data-confirm="이 지출 기록을 삭제할까요?<?= $hasReceipt ? ' 영수증은 구글 드라이브 휴지통으로 이동해요.' : '' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $expense['id'] ?>">
    <button class="btn btn-danger-ghost" type="submit"><?= icon('trash') ?><span>이 기록 삭제</span></button>
  </form>
<?php endif; ?>
<?php
page_end();
