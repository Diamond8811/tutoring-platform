<?php
// api/messages_poll.php — AJAX получение новых сообщений (JSON)

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../functions.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
  exit;
}

require_login();

$me = current_user($pdo);
$myId = (int)$me['id'];

$with = (int)($_GET['with'] ?? 0);
$afterId = (int)($_GET['after_id'] ?? 0);

if ($with <= 0 || $with === $myId) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Некорректный диалог']);
  exit;
}

// существует ли пользователь
$chk = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
$chk->execute([$with]);
if (!$chk->fetch()) {
  http_response_code(404);
  echo json_encode(['ok' => false, 'error' => 'Пользователь не найден']);
  exit;
}

// помечаем входящие как прочитанные
$mark = $pdo->prepare("
  UPDATE messages
  SET is_read = 1
  WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
");
$mark->execute([$with, $myId]);

// новые сообщения после after_id
$stmt = $pdo->prepare("
  SELECT id, sender_id, receiver_id, body, is_read, sent_at
  FROM messages
  WHERE (
      (sender_id = ? AND receiver_id = ?)
      OR
      (sender_id = ? AND receiver_id = ?)
    )
    AND id > ?
  ORDER BY id ASC
  LIMIT 100
");
$stmt->execute([$myId, $with, $with, $myId, $afterId]);
$rows = $stmt->fetchAll();

$out = [];
foreach ($rows as $m) {
  $out[] = [
    'id' => (int)$m['id'],
    'sender_id' => (int)$m['sender_id'],
    'receiver_id' => (int)$m['receiver_id'],
    'body' => (string)$m['body'],
    'is_read' => (int)$m['is_read'],
    'sent_at' => (string)$m['sent_at'],
    'time_label' => date('d.m H:i', strtotime((string)$m['sent_at']))
  ];
}

echo json_encode([
  'ok' => true,
  'messages' => $out,
  'server_time' => date('Y-m-d H:i:s')
]);