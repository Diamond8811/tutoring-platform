<?php
// api/messages_send.php — AJAX отправка сообщения (JSON)

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../functions.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
  exit;
}

require_login();

$me = current_user($pdo);
$myId = (int)$me['id'];

$csrf = (string)($_POST['csrf_token'] ?? '');
if (!verify_csrf($csrf)) {
  http_response_code(403);
  echo json_encode(['ok' => false, 'error' => 'CSRF token invalid']);
  exit;
}

$with = (int)($_POST['with'] ?? 0);
$body = trim((string)($_POST['body'] ?? ''));

if ($with <= 0 || $with === $myId) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Некорректный получатель']);
  exit;
}
if ($body === '') {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Введите текст сообщения']);
  exit;
}
if (mb_strlen($body) > 2000) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Сообщение слишком длинное']);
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

$ins = $pdo->prepare("
  INSERT INTO messages (sender_id, receiver_id, body, is_read, sent_at)
  VALUES (?, ?, ?, 0, NOW())
");
$ins->execute([$myId, $with, $body]);
$id = (int)$pdo->lastInsertId();

$get = $pdo->prepare("
  SELECT id, sender_id, receiver_id, body, is_read, sent_at
  FROM messages
  WHERE id = ?
  LIMIT 1
");
$get->execute([$id]);
$msg = $get->fetch();

echo json_encode([
  'ok' => true,
  'message' => [
    'id' => (int)$msg['id'],
    'sender_id' => (int)$msg['sender_id'],
    'receiver_id' => (int)$msg['receiver_id'],
    'body' => (string)$msg['body'],
    'is_read' => (int)$msg['is_read'],
    'sent_at' => (string)$msg['sent_at'],
    'time_label' => date('d.m H:i', strtotime((string)$msg['sent_at']))
  ]
]);