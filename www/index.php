<?php
/**
 * 홈 (월간 대시보드)
 */
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$ym = month_param();
$thisMonth = date('Y-m');
$isCurrent = $ym === $thisMonth;
$isFuture = $ym > $thisMonth;
$monthNum = (int) substr($ym, 5, 2);
$dim = days_in_month($ym);
$today = (int) date('j');
$elapsed = $isCurrent ? $today : ($isFuture ? 0 : $dim);

$summary = month_summary($ym);
$total = $summary['total'];
$avg = $elapsed > 0 ? (int) round($total / $elapsed) : 0;

// 지난달과 비교 (이번 달은 같은 날짜까지)
$prevYm = month_shift($ym, -1);
[$pStart, $pEnd] = month_range($prevYm);
if ($isCurrent) {
    $pDays = min($today, days_in_month($prevYm));
    $prevTotal = sum_between($pStart, date('Y-m-d', strtotime($pStart . ' +' . $pDays . ' day')));
    $compareLabel = '지난달 같은 기간보다';
} else {
    $prevTotal = sum_between($pStart, $pEnd);
    $compareLabel = '지난달보다';
}
$delta = $total - $prevTotal;

$budget = (int) setting_get('monthly_budget', '0');
$cats = category_totals($ym);
$byDay = daily_stats($ym);
$daily = array_map(function ($v) { return $v['sum']; }, $byDay); // 막대그래프용 [일 => 합계]

// 일별 지출 카드: 소비 캘린더(기본) / 막대그래프. 고른 방식은 기억해 둡니다.
$dv = query('dv');
if ($dv === 'cal' || $dv === 'chart') {
    $_SESSION['home_daily_view'] = $dv;
} else {
    $dv = ($_SESSION['home_daily_view'] ?? 'cal') === 'chart' ? 'chart' : 'cal';
}
$hasData = $summary['count'] > 0;
$showChart = $dv === 'chart' && $hasData;
$recent = expenses_list($ym, [], 6);
$drive = GoogleDrive::instance();

page_start('홈', 'home');
?>
<div class="page-head">
  <?= month_switcher($ym, 'index.php') ?>
</div>

<?php if (is_admin($user) && (!$drive->isConnected() || $drive->needsReconnect())): ?>
  <a class="banner" href="settings.php#drive">
    <span class="banner-ic"><?= icon('cloud') ?></span>
    <span class="banner-text">
      <strong><?= $drive->needsReconnect() ? '구글 드라이브 연결이 만료되었어요' : '구글 드라이브를 연결해 주세요' ?></strong>
      <small>영수증 사진을 내 구글 드라이브에 안전하게 보관할 수 있어요.</small>
    </span>
    <?= icon('chevron-right') ?>
  </a>
<?php elseif (!is_admin($user) && $drive->needsReconnect()): ?>
  <div class="note note-warning"><?= icon('alert') ?><div>구글 드라이브 연결이 만료되어 영수증을 올릴 수 없어요. 관리자에게 다시 연결을 요청해 주세요.</div></div>
<?php endif; ?>

<div class="dash-top">
  <section class="hero" aria-labelledby="hero-label">
    <p class="hero-label" id="hero-label"><?= $monthNum ?>월 지출<?= $isCurrent ? ' · 오늘까지' : '' ?></p>
    <p class="hero-value"><?= number_format($total) ?><span class="unit">원</span></p>

    <?php if (!$isFuture && ($total > 0 || $prevTotal > 0)): ?>
      <?php if ($prevTotal === 0): ?>
        <p class="delta delta-flat"><?= icon('info', 'ic ic-xs') ?><span>지난달 기록이 없어 비교할 수 없어요</span></p>
      <?php elseif ($delta > 0): ?>
        <p class="delta delta-up"><?= icon('arrow-up', 'ic ic-xs') ?><span><?= $compareLabel ?> <strong><?= won($delta) ?></strong> 더 썼어요</span></p>
      <?php elseif ($delta < 0): ?>
        <p class="delta delta-down"><?= icon('arrow-down', 'ic ic-xs') ?><span><?= $compareLabel ?> <strong><?= won(-$delta) ?></strong> 덜 썼어요</span></p>
      <?php else: ?>
        <p class="delta delta-flat"><?= icon('check', 'ic ic-xs') ?><span><?= $compareLabel ?> 똑같이 썼어요</span></p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($budget > 0):
        $used = $total / $budget * 100;
        $state = $used >= 100 ? 'over' : ($used >= 80 ? 'warn' : 'ok');
        $remain = $budget - $total;
        $daysLeft = $isCurrent ? $dim - $today + 1 : 0; ?>
      <div class="budget">
        <div class="budget-row">
          <span>예산 <?= won($budget) ?></span>
          <span class="budget-pct"><?= round($used) ?>% 사용</span>
        </div>
        <div class="meter meter-<?= $state ?>" role="meter" aria-valuemin="0" aria-valuemax="<?= $budget ?>" aria-valuenow="<?= min($total, $budget) ?>" aria-label="예산 사용률 <?= round($used) ?>%">
          <span class="meter-fill <?= style_class('width:' . pct($used)) ?>"></span>
        </div>
        <p class="budget-note budget-<?= $state ?>">
          <?php if ($state === 'over'): ?>
            <?= icon('alert', 'ic ic-xs') ?><span>예산을 <strong><?= won(-$remain) ?></strong> 넘었어요</span>
          <?php elseif ($state === 'warn'): ?>
            <?= icon('alert', 'ic ic-xs') ?><span>예산의 80%를 넘었어요 · 남은 예산 <strong><?= won($remain) ?></strong></span>
          <?php else: ?>
            <?= icon('check', 'ic ic-xs') ?><span>남은 예산 <strong><?= won($remain) ?></strong><?php if ($daysLeft > 0): ?> · 하루 <?= won((int) floor($remain / $daysLeft)) ?>씩 쓸 수 있어요<?php endif; ?></span>
          <?php endif; ?>
        </p>
      </div>
    <?php elseif (is_admin($user)): ?>
      <a class="hero-link" href="settings.php#budget">월 예산 정하기 <?= icon('chevron-right', 'ic ic-xs') ?></a>
    <?php endif; ?>
  </section>

  <div class="kpis">
    <div class="tile">
      <p class="tile-label">일평균</p>
      <p class="tile-value"><?= $elapsed > 0 ? won($avg) : '-' ?></p>
      <p class="tile-sub"><?= $elapsed > 0 ? $elapsed . '일 기준' : '아직 시작 전' ?></p>
    </div>
    <div class="tile">
      <p class="tile-label">지출 건수</p>
      <p class="tile-value"><?= number_format($summary['count']) ?>건</p>
      <p class="tile-sub"><?= $summary['max'] > 0 ? '최대 ' . won($summary['max']) : '기록 없음' ?></p>
    </div>
    <div class="tile">
      <p class="tile-label">영수증 첨부</p>
      <p class="tile-value"><?= number_format($summary['with_receipt']) ?><small>/<?= number_format($summary['count']) ?></small></p>
      <p class="tile-sub"><?= $summary['count'] > 0 ? round($summary['with_receipt'] / $summary['count'] * 100) . '% 첨부' : '-' ?></p>
    </div>
  </div>
</div>

<?php ob_start(); ?>
  <section class="card card-cal" id="daily" aria-labelledby="daily-title">
    <div class="card-head">
      <h2 class="card-title" id="daily-title"><?= $showChart ? '일별 지출' : '소비 캘린더' ?></h2>
      <?php if ($hasData): ?>
        <?= view_toggle([
            [!$showChart, 'index.php?m=' . $ym . '&dv=cal#daily', 'calendar', '달력으로 보기'],
            [$showChart, 'index.php?m=' . $ym . '&dv=chart#daily', 'chart', '막대그래프로 보기'],
        ], '일별 지출 보기 방식') ?>
      <?php endif; ?>
    </div>
    <?php if (!$showChart): ?>
    <?= spend_calendar($ym, $byDay, 0, ['m' => $ym]) ?>
    <?php else: ?>
    <?php
    [$top, $step] = chart_ticks(max($daily ?: [0]));
    ?>
    <div class="daychart">
      <div class="dc-plot">
        <?php for ($t = $step; $t <= $top; $t += $step): ?>
          <div class="dc-grid <?= style_class('bottom:' . pct($t / $top * 100)) ?>"><span><?= h(won_compact($t)) ?></span></div>
        <?php endfor; ?>
        <?php if ($avg > 0): ?>
          <div class="dc-avg <?= style_class('bottom:' . pct($avg / $top * 100)) ?>"><span>일평균 <?= h(won_compact($avg)) ?></span></div>
        <?php endif; ?>
        <div class="dc-cols">
          <?php for ($d = 1; $d <= $dim; $d++):
              $date = sprintf('%s-%02d', $ym, $d);
              $amount = $daily[$d] ?? 0;
              $future = $isFuture || ($isCurrent && $d > $today);
              if ($future): ?>
              <span class="dc-col is-future"></span>
            <?php else:
              $label = date_label($date); ?>
              <a class="dc-col<?= ($isCurrent && $d === $today) ? ' is-today' : '' ?>" href="expenses.php?m=<?= h($ym) ?>&amp;d=<?= $d ?>"
                 data-tip-value="<?= h(won($amount)) ?>" data-tip-label="<?= h($label) ?>" aria-label="<?= h($label . ' ' . won($amount)) ?>">
                <?php if ($amount > 0): ?><span class="dc-bar <?= style_class('height:' . pct($amount / $top * 100)) ?>"></span><?php endif; ?>
              </a>
            <?php endif; endfor; ?>
        </div>
      </div>
      <div class="dc-x" aria-hidden="true">
        <?php for ($d = 1; $d <= $dim; $d++): ?>
          <span<?= ($isCurrent && $d === $today) ? ' class="is-today"' : '' ?>><?= in_array($d, [1, 5, 10, 15, 20, 25, $dim], true) && !($d === 30 && $dim === 31) ? $d : '' ?></span>
        <?php endfor; ?>
      </div>
    </div>
    <details class="table-view">
      <summary>표로 보기</summary>
      <table class="table">
        <thead><tr><th scope="col">날짜</th><th scope="col" class="num">금액</th></tr></thead>
        <tbody>
          <?php foreach ($daily as $d => $amount): ?>
            <tr><td><?= h(date_label(sprintf('%s-%02d', $ym, $d))) ?></td><td class="num"><?= h(won($amount)) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </details>
    <?php endif; ?>
  </section>
<?php $dailyCard = ob_get_clean(); ?>

<?php if ($summary['count'] === 0): ?>
  <section class="card">
    <?= empty_state(
        $monthNum . '월에는 아직 지출 기록이 없어요',
        '영수증 사진과 함께 첫 지출을 기록해 보세요.',
        '<a class="btn btn-primary" href="expense.php' . ($isCurrent ? '' : '?date=' . h($ym) . '-01') . '">' . icon('plus') . '<span>지출 기록하기</span></a>'
    ) ?>
  </section>
  <?= $dailyCard ?>
<?php else: ?>
<div class="dash-grid">
  <?= $dailyCard ?>

  <section class="card" aria-labelledby="cat-title">
    <div class="card-head">
      <h2 class="card-title" id="cat-title">카테고리별 지출</h2>
      <span class="card-meta"><?= count($cats) ?>개 카테고리</span>
    </div>
    <ul class="rank">
      <?php $maxCat = $cats[0]['total'] ?? 1;
      foreach ($cats as $row):
          $c = $row['category'];
          $share = $total > 0 ? $row['total'] / $total * 100 : 0; ?>
        <li>
          <a class="rank-row" href="expenses.php?m=<?= h($ym) ?>&amp;cat=<?= (int) $c['id'] ?>"
             data-tip-value="<?= h(won($row['total'])) ?>" data-tip-label="<?= h($c['name'] . ' · ' . $row['count'] . '건 · ' . round($share, 1) . '%') ?>">
            <?= category_chip($c) ?>
            <span class="rank-main">
              <span class="rank-top">
                <span class="rank-name"><?= h($c['name']) ?> <small><?= round($share) ?>%</small></span>
                <span class="rank-amt"><?= h(won($row['total'])) ?></span>
              </span>
              <span class="rank-track"><span class="rank-bar <?= style_class('width:' . pct($row['total'] / max(1, $maxCat) * 100)) ?>"></span></span>
            </span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>

<section class="card" aria-labelledby="recent-title">
  <div class="card-head">
    <h2 class="card-title" id="recent-title">최근 지출</h2>
    <a class="link" href="expenses.php?m=<?= h($ym) ?>">전체 보기 <?= icon('chevron-right', 'ic ic-xs') ?></a>
  </div>
  <div class="tx-list">
    <?php foreach ($recent as $e): ?>
      <?= expense_row($e, true) ?>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php
page_end();
