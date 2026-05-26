<?php
$pageTitle = 'Дашборд';
require_once __DIR__ . '/includes/header.php';

// KPI
$stats = [];
$stats['users_total'] = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$stats['tutors'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='tutor'")->fetchColumn();
$stats['students'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetchColumn();
$stats['blocked'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_active=0")->fetchColumn();

$stats['reviews'] = (int)$pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
$stats['messages'] = (int)$pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn();
$stats['requests_total'] = (int)$pdo->query("SELECT COUNT(*) FROM lesson_requests")->fetchColumn();
$stats['requests_pending'] = (int)$pdo->query("SELECT COUNT(*) FROM lesson_requests WHERE status='pending'")->fetchColumn();

// Последние pending заявки
$pending = $pdo->query("
  SELECT
    lr.id, lr.requested_datetime, lr.created_at,
    t.full_name AS tutor_name,
    s.full_name AS student_name
  FROM lesson_requests lr
  INNER JOIN users t ON t.id = lr.tutor_id
  INNER JOIN users s ON s.id = lr.student_id
  WHERE lr.status='pending'
  ORDER BY lr.created_at DESC
  LIMIT 8
")->fetchAll();
?>

<section class="section" style="padding-top:18px;">
  <div class="grid" style="gap:18px;">
    <div class="card padded no-hover">
      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div>
          <h1 style="margin:0; font-size:1.55rem; letter-spacing:-0.2px;">Дашборд</h1>
          <div class="tiny" style="margin-top:6px;">Ключевые показатели платформы</div>
        </div>
        <span class="badge badge-primary"><i class="fa-solid fa-chart-simple"></i> KPI</span>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="kpi"><div class="t">Пользователей</div><div class="v"><?= $stats['users_total'] ?></div><div class="tiny">Всего</div></div>
      <div class="kpi"><div class="t">Репетиторов</div><div class="v"><?= $stats['tutors'] ?></div><div class="tiny">role=tutor</div></div>
      <div class="kpi"><div class="t">Учеников</div><div class="v"><?= $stats['students'] ?></div><div class="tiny">role=student</div></div>

      <div class="kpi"><div class="t">Заявок</div><div class="v"><?= $stats['requests_total'] ?></div><div class="tiny">Всего</div></div>
      <div class="kpi"><div class="t">Pending заявок</div><div class="v"><?= $stats['requests_pending'] ?></div><div class="tiny">Ожидают решения</div></div>
      <div class="kpi"><div class="t">Заблокировано</div><div class="v"><?= $stats['blocked'] ?></div><div class="tiny">is_active=0</div></div>

      <div class="kpi"><div class="t">Отзывы</div><div class="v"><?= $stats['reviews'] ?></div><div class="tiny">Всего</div></div>
      <div class="kpi"><div class="t">Сообщения</div><div class="v"><?= $stats['messages'] ?></div><div class="tiny">Всего</div></div>
      <div class="kpi"><div class="t">Активность</div><div class="v"><?= ($stats['reviews'] + $stats['messages']) ?></div><div class="tiny">Отзывы + Сообщения</div></div>
    </div>

    <div class="card padded no-hover">
      <div class="flex justify-between align-center" style="flex-wrap:wrap;">
        <div>
          <h2 style="margin:0; font-size:1.2rem; letter-spacing:-0.2px;">Последние pending заявки</h2>
          <div class="tiny" style="margin-top:6px;">Мониторинг “ожидающих”</div>
        </div>
        <a class="btn btn-sm btn-outline" href="<?= $base ?>/admin/requests.php?status=pending"><i class="fa-solid fa-filter"></i> Все pending</a>
      </div>

      <div style="height:12px;"></div>

      <?php if (!$pending): ?>
        <div class="card soft padded no-hover" style="border-radius:18px;">
          <div class="tiny">Pending заявок нет.</div>
        </div>
      <?php else: ?>
        <div class="admin-table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>ID</th><th>Ученик</th><th>Репетитор</th><th>Дата</th><th style="text-align:right;">История</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($pending as $r): ?>
              <tr>
                <td>#<?= (int)$r['id'] ?></td>
                <td><?= e($r['student_name']) ?></td>
                <td><?= e($r['tutor_name']) ?></td>
                <td><?= e(date('d.m.Y H:i', strtotime((string)$r['requested_datetime']))) ?></td>
                <td style="text-align:right;">
                  <a class="btn btn-sm btn-outline" href="<?= $base ?>/request_detail.php?id=<?= (int)$r['id'] ?>">
                    <i class="fa-solid fa-timeline"></i> Открыть
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>