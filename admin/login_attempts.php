<?php
$pageTitle = 'Логи входа';
require_once __DIR__ . '/includes/header.php';

$q = get_param('q', '');
$page = (int)get_param('page', '1'); if ($page < 1) $page = 1;

$limit = 30;
$offset = ($page - 1) * $limit;

$where = [];
$params = [];

if ($q !== '') {
  $where[] = "(ip LIKE ? OR email LIKE ?)";
  $like = '%' . $q . '%';
  $params[] = $like; $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $limit));

$stmt = $pdo->prepare("
  SELECT id, email, ip, success, attempted_at
  FROM login_attempts
  $whereSql
  ORDER BY attempted_at DESC
  LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

function qp(array $extra = []): string {
  $q = $_GET;
  foreach ($extra as $k => $v) $q[$k] = $v;
  return http_build_query($q);
}
?>

<section class="section" style="padding-top:18px;">
  <div class="grid" style="gap:18px;">
    <div class="card padded no-hover">
      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div>
          <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Логи входа</h1>
          <div class="tiny" style="margin-top:6px;">История попыток авторизации (rate limit)</div>
        </div>
        <span class="badge badge-primary"><i class="fa-solid fa-shield"></i> <?= (int)$total ?></span>
      </div>

      <div style="height:14px;"></div>

      <form class="form" method="get" action="">
        <div>
          <label class="label">Поиск (IP или email)</label>
          <input class="input" name="q" value="<?= e($q) ?>" placeholder="например: ::1 или demo.ru">
        </div>

        <div class="form-actions" style="justify-content:space-between;">
          <a class="btn btn-sm btn-outline" href="<?= $base ?>/admin/login_attempts.php"><i class="fa-solid fa-rotate-left"></i> Сброс</a>
          <button class="btn btn-sm btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Найти</button>
        </div>
      </form>
    </div>

    <div class="card padded no-hover admin-table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>ID</th><th>Email</th><th>IP</th><th>Успех</th><th>Дата</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td>#<?= (int)$r['id'] ?></td>
            <td><?= e($r['email'] ?? '—') ?></td>
            <td><?= e($r['ip']) ?></td>
            <td>
              <?= ((int)$r['success'] === 1)
                ? '<span class="badge badge-success">OK</span>'
                : '<span class="badge badge-danger">FAIL</span>' ?>
            </td>
            <td class="tiny"><?= e(date('d.m.Y H:i:s', strtotime((string)$r['attempted_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <hr class="soft">

      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div class="tiny">Страница <b><?= (int)$page ?></b> из <b><?= (int)$totalPages ?></b></div>
        <div class="flex" style="flex-wrap:wrap;">
          <a class="btn btn-sm btn-outline <?= $page<=1?'disabled':'' ?>" href="<?= $page<=1?'#':($base.'/admin/login_attempts.php?'.qp(['page'=>$page-1])) ?>" onclick="<?= $page<=1?'return false;':'' ?>">Назад</a>
          <a class="btn btn-sm btn-outline <?= $page>=$totalPages?'disabled':'' ?>" href="<?= $page>=$totalPages?'#':($base.'/admin/login_attempts.php?'.qp(['page'=>$page+1])) ?>" onclick="<?= $page>=$totalPages?'return false;':'' ?>">Вперёд</a>
        </div>
      </div>
      <style>.btn.disabled{opacity:.55;pointer-events:none;}</style>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>