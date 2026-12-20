<?php
/**
 * 지출 내역: 목록 보기(날짜별 묶음) / 달력 보기(소비 캘린더)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$ym = month_param();
$f = expense_filters();

// 보기 방식: ?view=list|cal 로 바꾸면 기억해 두고, 다음에도 같은 방식으로 엽니다.
$view = query('view');
if ($view === 'list' || $view === 'cal') {
    $_SESSION['expenses_view'] = $view;
} else {
    $view = ($_SESSION['expenses_view'] ?? 'list') === 'cal' ? 'cal' : 'list';
}
$isCal = $view === 'cal';

// 달력에서 선택한 날 (?day=, 홈 그래프에서 온 ?d= 도 선택으로 받음). 이번 달이면 기본은 오늘.
$selDay = 0;
if ($isCal) {
    $selDay = (int) query('day') ?: $f['d'];
    if ($selDay < 1 || $selDay > days_in_month($ym)) {
        $selDay = $ym === date('Y-m') ? (int) date('j') : 0;
    }
    $f['d'] = 0; // 달력은 한 달 전체를 보여 줍니다
}

$rows = expenses_list($ym, $f);
$cats = categories(true);

$filtered = $f['cat'] || $f['pay'] !== '' || $f['q'] !== '' || $f['rc'] !== '' || $f['d'];
$sum = 0;
$groups = [];
$byDay = [];
foreach ($rows as $r) {
    $amount = (int) $r['amount'];
    $sum += $amount;
    $groups[$r['spent_on']][] = $r;
    $day = (int) substr($r['spent_on'], 8, 2);
    if (!isset($byDay[$day])) {
        $byDay[$day] = ['count' => 0, 'sum' => 0];
    }
    $byDay[$day]['count']++;
    $byDay[$day]['sum'] += $amount;
}

// 월 이동·보기 전환 시 유지할 필터 (날짜는 제외)
$keep = ['cat' => $f['cat'] ?: '', 'pay' => $f['pay'], 'q' => $f['q'], 'rc' => $f['rc']];
$base = array_merge(array_filter($keep, 'strlen'), ['m' => $ym]);
$listHref = 'expenses.php?' . http_build_query(array_merge($base, ['view' => 'list']));
$calDay = $isCal ? $selDay : $f['d'];
$calHref = 'expenses.php?' . http_build_query(array_merge($base, ['view' => 'cal'], $calDay ? ['day' => $calDay] : []));

page_start('지출 내역', 'expenses', [
    'actions' => '<a class="icon-btn" href="export.php?m=' . h($ym) . '" aria-label="' . h(month_label($ym)) . ' CSV 내려받기" title="CSV 내려받기">' . icon('download') . '</a>',
]);
?>
<div class="page-head">
  <?= month_switcher($ym, 'expenses.php', $keep) ?>
</div>

<form class="filters card card-tight" method="get" action="expenses.php" role="search">
  <input type="hidden" name="m" value="<?= h($ym) ?>">
  <?php if ($isCal && $selDay): ?><input type="hidden" name="day" value="<?= (int) $selDay ?>"><?php endif; ?>
  <?php if (!$isCal && $f['d']): ?><input type="hidden" name="d" value="<?= (int) $f['d'] ?>"><?php endif; ?>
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
    <?php if (!$isCal && $f['d']): ?>
      <a class="tag-chip" href="expenses.php?<?= h(http_build_query($base)) ?>" aria-label="날짜 필터 해제">
        <?= h(date_label(sprintf('%s-%02d', $ym, $f['d']))) ?> <?= icon('x', 'ic ic-xs') ?>
      </a>
    <?php endif; ?>
    <span class="muted"><?= $filtered ? '검색 결과 ' : '' ?><?= number_format(count($rows)) ?>건</span>
    <strong class="list-total">합계 <?= h(won($sum)) ?></strong>
  </div>
  <?= view_toggle([[!$isCal, $listHref, 'list', '목록으로 보기'], [$isCal, $calHref, 'calendar', '달력으로 보기']]) ?>
</div>

<?php if ($isCal): ?>
  <div class="cal-layout">
    <section class="card cal-card" aria-label="<?= h(month_label($ym)) ?> 소비 캘린더">
      <?= spend_calendar($ym, $byDay, $selDay, $base) ?>
    </section>

    <div class="cal-panel" data-cal-panel>
      <?php foreach ($groups as $date => $items):
          $d = (int) substr($date, 8, 2); ?>
        <section class="day-group" data-cal-day="<?= $d ?>" aria-label="<?= h(date_label($date)) ?>"<?= $d === $selDay ? '' : ' hidden' ?>>
          <header class="day-head">
            <h2><?= h(date_label($date)) ?><?= $date === date('Y-m-d') ? ' <span class="today-badge">오늘</span>' : '' ?></h2>
            <span><?= (int) $byDay[$d]['count'] ?>건 · <?= h(won($byDay[$d]['sum'])) ?></span>
          </header>
          <div class="tx-list card card-flush">
            <?php foreach ($items as $e): ?>
              <?= expense_row($e) ?>
            <?php endforeach; ?>
          </div>
          <div class="cal-add-row">
            <a class="btn btn-ghost btn-sm" href="expense.php?date=<?= h($date) ?>"><?= icon('plus') ?><span>이 날짜에 기록</span></a>
          </div>
        </section>
      <?php endforeach; ?>

      <?php $emptyDate = $selDay ? sprintf('%s-%02d', $ym, $selDay) : $ym . '-01'; ?>
      <section class="day-group" data-cal-empty<?= ($selDay && !isset($byDay[$selDay])) ? '' : ' hidden' ?>>
        <header class="day-head">
          <h2 data-cal-empty-label><?= h(date_label($emptyDate)) ?></h2>
        </header>
        <div class="card cal-empty-card">
          <p><?= $filtered ? '이 날은 조건에 맞는 지출이 없어요.' : '이 날은 기록된 지출이 없어요.' ?></p>
          <a class="btn btn-ghost btn-sm" data-cal-add href="expense.php?date=<?= h($emptyDate) ?>"><?= icon('plus') ?><span>이 날짜에 기록</span></a>
        </div>
      </section>

      <p class="card cal-hint" data-cal-hint<?= $selDay ? ' hidden' : '' ?>><?= icon('calendar', 'ic ic-sm') ?> 달력에서 날짜를 누르면 그날 지출을 볼 수 있어요.</p>
    </div>
  </div>
<?php elseif (!$rows): ?>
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
