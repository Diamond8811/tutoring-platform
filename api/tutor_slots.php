<?php
// /api/tutor_slots.php — ближайшие слоты репетитора по расписанию (JSON)

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../functions.php';

header('Content-Type: application/json; charset=utf-8');

$tutorId = (int)($_GET['tutor_id'] ?? 0);
$days = (int)($_GET['days'] ?? 14);
$duration = (int)($_GET['duration'] ?? 60); // длительность занятия (мин)
$step = (int)($_GET['step'] ?? 60);         // шаг слотов (мин)
$maxSlots = (int)($_GET['max'] ?? 30);

if ($tutorId <= 0) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Invalid tutor_id']);
  exit;
}
if ($days < 1 || $days > 30) $days = 14;
if ($duration < 30 || $duration > 180) $duration = 60;
if ($step < 15 || $step > 180) $step = 60;
if ($maxSlots < 5 || $maxSlots > 100) $maxSlots = 30;

// проверим, что tutor существует
$chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'tutor' LIMIT 1");
$chk->execute([$tutorId]);
if (!$chk->fetch()) {
  http_response_code(404);
  echo json_encode(['ok' => false, 'error' => 'Tutor not found']);
  exit;
}

// если расписания нет — слотов не показываем (чтобы не “выдумывать”)
$availability = get_tutor_availability($pdo, $tutorId);
if (!$availability) {
  echo json_encode(['ok' => true, 'slots' => [], 'note' => 'no_availability']);
  exit;
}

// диапазон дат
$now = new DateTimeImmutable('now');
$startDate = $now->setTime(0, 0, 0);
$endDate = $startDate->modify('+' . $days . ' day')->setTime(23, 59, 59);

// подтянем подтверждённые занятия, чтобы исключить конфликты
$busyStmt = $pdo->prepare("
  SELECT requested_datetime
  FROM lesson_requests
  WHERE tutor_id = ?
    AND status = 'approved'
    AND requested_datetime BETWEEN ? AND ?
");
$busyStmt->execute([
  $tutorId,
  $startDate->format('Y-m-d H:i:s'),
  $endDate->format('Y-m-d H:i:s'),
]);
$busyRows = $busyStmt->fetchAll();

$busySet = [];
foreach ($busyRows as $r) {
  $busySet[(string)$r['requested_datetime']] = true;
}

// сгруппируем availability по weekday
$byWeekday = [];
foreach ($availability as $a) {
  $w = (int)$a['weekday'];
  if (!isset($byWeekday[$w])) $byWeekday[$w] = [];
  $byWeekday[$w][] = [
    'start' => (string)$a['start_time'], // HH:MM:SS
    'end' => (string)$a['end_time'],
  ];
}

// helper
$weekdayFull = [1=>'Понедельник',2=>'Вторник',3=>'Среда',4=>'Четверг',5=>'Пятница',6=>'Суббота',7=>'Воскресенье'];

$groups = [];
$slotsCount = 0;

// минимальная “фора” от текущего времени, чтобы не показывать слоты “через 5 минут”
$minLeadMinutes = 60;
$minTime = $now->modify('+' . $minLeadMinutes . ' minutes');

for ($i = 0; $i < $days; $i++) {
  if ($slotsCount >= $maxSlots) break;

  $date = $startDate->modify('+' . $i . ' day');
  $weekday = (int)$date->format('N');

  if (empty($byWeekday[$weekday])) continue;

  $dateKey = $date->format('Y-m-d');
  $items = [];

  foreach ($byWeekday[$weekday] as $interval) {
    $start = new DateTimeImmutable($dateKey . ' ' . $interval['start']);
    $end = new DateTimeImmutable($dateKey . ' ' . $interval['end']);

    // последний возможный старт с учётом duration
    $lastStart = $end->modify('-' . $duration . ' minutes');
    if ($start > $lastStart) continue;

    for ($t = $start; $t <= $lastStart; $t = $t->modify('+' . $step . ' minutes')) {
      if ($slotsCount >= $maxSlots) break;

      // не показываем прошлое/слишком близко
      if ($t < $minTime) continue;

      $dtSql = $t->format('Y-m-d H:i:s');
      if (isset($busySet[$dtSql])) continue;

      $items[] = [
        'value' => $t->format('Y-m-d\TH:i'), // для datetime-local
        'label' => $t->format('H:i'),
      ];
      $slotsCount++;
    }
    if ($slotsCount >= $maxSlots) break;
  }

  if ($items) {
    $groups[] = [
      'date' => $dateKey,
      'weekday' => $weekday,
      'weekday_label' => $weekdayFull[$weekday] ?? (string)$weekday,
      'items' => $items
    ];
  }
}

echo json_encode([
  'ok' => true,
  'tutor_id' => $tutorId,
  'days' => $days,
  'duration' => $duration,
  'step' => $step,
  'slots' => $groups
], JSON_UNESCAPED_UNICODE);