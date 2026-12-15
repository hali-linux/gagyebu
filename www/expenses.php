<?php
/**
 * 지출 내역 (월별, 날짜별 묶음)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$ym = month_param();
$f = expense_filters();
$rows = expenses_list($ym, $f);
$cats = categories(true);
$catMap = categories_by_id();

$filtered = $f['cat'] || $f['pay'] !== '' || $f['q'] !== '' || $f['rc'] !== '' || $f['d'];
$sum = 0;
$groups = [];
foreach ($rows as $r) {
    $sum += (int) $r['amount'];
    $groups[$r['spent_on']][] = $r;
}

// 월 이동 시 유지할 필터 (날짜 필터는 제외)
$keep = ['cat' => $f['cat'] ?: '', 'pay' => $f['pay'], 'q' => $f['q'], 'rc' => $f['rc']];

page_start('지출 내역', 'expenses', [
    'actions' => '<a class="icon-btn" href="export.php?m=' . h($ym) . '" aria-label="' . h(month_label($ym)) . ' CSV 내려받기" title="CSV 내려받기">' . icon('download') . '</a>',
]);
?>
<div class="page-head">
  <?= month_switcher($ym, 'expenses.php', $keep) ?>
</div>

<form class="filters card card-tight" method="get" action="expenses.php" role="search">
  <input type="hidden" name="m" value="<?= h($ym) ?>">
  <?php if ($f['d']): ?><input type="hidden" name="d" value="<?= (int) $f['d'] ?>"><?php endif; ?>
  <div class="search">
    <?= icon('search') ?>
    <input class="input" type="search" name="q" value="<?= h($f['q']) ?>" placeholder="사용처·메모 검색" aria-label="사용처·메모 검색">
  </div>
  <div class="filter-selects">
    <select class="select<?= $f['cat'] ? ' is-set' : '' ?>" name="cat" data-autosubmit aria-label="카테고리">
      <option value="">카테고리</option>
      <?php foreach ($cats as $c): ?>
        <option value="<?= (int) $c['id'] ?>"<?= $f['cat'] === (int) $c['id'] ? ' selected' : '' ?>><?= h(trim($c['icon'] . ' ' . $c['name'])) ?><?= (int) $c['is_active'] ? '' : ' (숨김)' ?></option>
      <?php endforeach; ?>
    </select>
    <select class="select<?= $f['pay'] !== '' ? ' is-set' : '' ?>" name="pay" data-autosubmit aria-label="결제수단">
      <option value="">결제수단</option>
      <?php foreach (payment_methods() as $k => $label): ?>
        <option value="<?= h($k) ?>"<?= $f['pay'] === $k ? ' selected' : '' ?>><?= h($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="select<?= $f['rc'] !== '' ? ' is-set' : '' ?>" name="rc" data-autosubmit aria-label="영수증">
      <option value="">영수증</option>
      <option value="1"<?= $f['rc'] === '1' ? ' selected' : '' ?>>영수증 있음</option>
      <option value="0"<?= $f['rc'] === '0' ? ' selected' : '' ?>>영수증 없음</option>
    </select>
    <button class="btn btn-ghost" type="submit"><?= icon('search') ?><span>검색</span></button>
  </div>
</form>

<div class="list-summary">
  <div>
    <?php if ($f['d']): ?>
      <a class="tag-chip" href="expenses.php?<?= h(http_build_query(array_merge(array_filter($keep, 'strlen'), ['m' => $ym]))) ?>" aria-label="날짜 필터 해제">
        <?= h(date_label(sprintf('%s-%02d', $ym, $f['d']))) ?> <?= icon('x', 'ic ic-xs') ?>
      </a>
    <?php endif; ?>
    <span class="muted"><?= $filtered ? '검색 결과 ' : '' ?><?= number_format(count($rows)) ?>건</span>
  </div>
  <strong class="list-total">합계 <?= h(won($sum)) ?></strong>
</div>

<?php if (!$rows): ?>
  <section class="card">
    <?php if ($filtered): ?>
      <?= empty_state('조건에 맞는 지출이 없어요', '검색어나 필터를 바꿔 보세요.', '<a class="btn btn-ghost" href="expenses.php?m=' . h($ym) . '">필터 초기화</a>', 'search') ?>
    <?php else: ?>
      <?= empty_state(month_label($ym) . ' 지출 기록이 없어요', '오른쪽 아래 + 버튼으로 기록을 시작해 보세요.', '<a class="btn btn-primary" href="expense.php">' . icon('plus') . '<span>지출 기록하기</span></a>') ?>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="day-groups">
    <?php foreach ($groups as $date => $items):
        $daySum = array_sum(array_map('intval', array_column($items, 'amount'))); ?>
      <section class="day-group" aria-label="<?= h(date_label($date)) ?>">
        <header class="day-head">
          <h2><?= h(date_label($date)) ?><?= $date === date('Y-m-d') ? ' <span class="today-badge">오늘</span>' : '' ?></h2>
          <span><?= h(won($daySum)) ?></span>
        </header>
        <div class="tx-list card card-flush">
          <?php foreach ($items as $e): ?>
            <?= expense_row($e) ?>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
page_end();
