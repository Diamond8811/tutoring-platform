<?php
/* =========================
   Base helpers
   ========================= */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitize(?string $value): string
{
    $value = (string)$value;
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);
    return $value;
}

function redirect(string $path): void
{
    $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
    $path = ltrim($path, '/');
    header("Location: {$base}/{$path}");
    exit;
}

function redirect_raw(string $url): void
{
    header("Location: {$url}");
    exit;
}

/* =========================
   Auth
   ========================= */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function current_user(PDO $pdo): ?array
{
    $uid = current_user_id();
    if (!$uid) return null;

    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$uid]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function is_tutor(?array $user): bool
{
    return $user && ($user['role'] === 'tutor');
}

function is_student(?array $user): bool
{
    return $user && ($user['role'] === 'student');
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Пожалуйста, войдите в аккаунт, чтобы продолжить.');
        redirect('login.php');
    }
}

/* =========================
   Flash
   ========================= */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) return null;
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/* =========================
   CSRF
   ========================= */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '') return false;
    if (empty($_SESSION['csrf_token'])) return false;
    return hash_equals((string)$_SESSION['csrf_token'], $token);
}

function require_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;

    $token = (string)($_POST['csrf_token'] ?? '');
    if (!verify_csrf($token)) {
        set_flash('error', 'Сессия формы устарела или запрос некорректен. Обновите страницу и попробуйте снова.');
        redirect_raw($_SERVER['REQUEST_URI'] ?? 'index.php');
    }
}

/* =========================
   Rating
   ========================= */
function normalize_rating($value): int
{
    $rating = (int)$value;
    if ($rating < 1) $rating = 1;
    if ($rating > 5) $rating = 5;
    return $rating;
}

function render_stars(float $rating, int $max = 5): string
{
    $rounded = round($rating * 2) / 2;

    $html = '<span class="stars" aria-label="Рейтинг: ' . e((string)$rating) . ' из ' . $max . '">';
    for ($i = 1; $i <= $max; $i++) {
        if ($rounded >= $i) $html .= '<i class="fa-solid fa-star"></i>';
        elseif ($rounded >= ($i - 0.5)) $html .= '<i class="fa-solid fa-star-half-stroke"></i>';
        else $html .= '<i class="fa-regular fa-star"></i>';
    }
    $html .= '</span>';
    return $html;
}

function get_tutor_rating_summary(PDO $pdo, int $tutorId): array
{
    $stmt = $pdo->prepare("
        SELECT COALESCE(AVG(rating), 0) AS avg_rating, COUNT(*) AS reviews_count
        FROM reviews
        WHERE tutor_id = ?
    ");
    $stmt->execute([$tutorId]);
    $row = $stmt->fetch();

    return [
        'avg' => isset($row['avg_rating']) ? (float)$row['avg_rating'] : 0.0,
        'count' => isset($row['reviews_count']) ? (int)$row['reviews_count'] : 0,
    ];
}

/* =========================
   Request helpers
   ========================= */
function get_param(string $key, string $default = ''): string
{
    return isset($_GET[$key]) ? sanitize((string)$_GET[$key]) : $default;
}

function post_param(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? sanitize((string)$_POST[$key]) : $default;
}

/* =========================
   Rate limit (login)
   ========================= */
function client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function record_login_attempt(PDO $pdo, string $ip, ?string $email, bool $success): void
{
    $stmt = $pdo->prepare("
        INSERT INTO login_attempts (email, ip, success, attempted_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$email !== '' ? $email : null, $ip, $success ? 1 : 0]);
}

function login_rate_limit_info(PDO $pdo, string $ip): array
{
    $maxFails = 5;
    $windowMin = 10;
    $blockMin = 10;

    $sql = "
      SELECT COUNT(*) AS fails, MAX(attempted_at) AS last_fail_at
      FROM login_attempts
      WHERE ip = ?
        AND success = 0
        AND attempted_at >= (NOW() - INTERVAL {$windowMin} MINUTE)
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ip]);
    $row = $stmt->fetch();

    $fails = (int)($row['fails'] ?? 0);
    $lastFail = $row['last_fail_at'] ? strtotime((string)$row['last_fail_at']) : null;

    if ($fails < $maxFails || !$lastFail) {
        return ['blocked' => false, 'retry_after' => 0];
    }

    $blockUntil = $lastFail + ($blockMin * 60);
    $retry = $blockUntil - time();

    if ($retry > 0) return ['blocked' => true, 'retry_after' => $retry];
    return ['blocked' => false, 'retry_after' => 0];
}

function cleanup_login_attempts(PDO $pdo): void
{
    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 7 DAY)");
}

/* ============================================================
   booking/reviews/status history/availability
   ============================================================ */
function can_student_review_tutor(PDO $pdo, int $studentId, int $tutorId): bool
{
    $stmt = $pdo->prepare("
      SELECT 1
      FROM lesson_requests
      WHERE tutor_id = ?
        AND student_id = ?
        AND status IN ('approved','completed')
      LIMIT 1
    ");
    $stmt->execute([$tutorId, $studentId]);
    return (bool)$stmt->fetch();
}

function tutor_has_time_conflict(PDO $pdo, int $tutorId, string $requestedDatetime, int $excludeRequestId = 0): bool
{
    $sql = "
      SELECT 1
      FROM lesson_requests
      WHERE tutor_id = ?
        AND requested_datetime = ?
        AND status = 'approved'
    ";
    $params = [$tutorId, $requestedDatetime];

    if ($excludeRequestId > 0) {
        $sql .= " AND id <> ?";
        $params[] = $excludeRequestId;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (bool)$stmt->fetch();
}

function tutor_has_availability(PDO $pdo, int $tutorId): bool
{
    $stmt = $pdo->prepare("SELECT 1 FROM tutor_availability WHERE tutor_id = ? LIMIT 1");
    $stmt->execute([$tutorId]);
    return (bool)$stmt->fetch();
}

function is_within_tutor_availability(PDO $pdo, int $tutorId, DateTime $dt): bool
{
    $weekday = (int)$dt->format('N');       // 1..7
    $time = $dt->format('H:i:s');

    $stmt = $pdo->prepare("
      SELECT 1
      FROM tutor_availability
      WHERE tutor_id = ?
        AND weekday = ?
        AND ? >= start_time
        AND ? < end_time
      LIMIT 1
    ");
    $stmt->execute([$tutorId, $weekday, $time, $time]);
    return (bool)$stmt->fetch();
}

function get_tutor_availability(PDO $pdo, int $tutorId): array
{
    $stmt = $pdo->prepare("
      SELECT id, weekday, start_time, end_time
      FROM tutor_availability
      WHERE tutor_id = ?
      ORDER BY weekday ASC, start_time ASC
    ");
    $stmt->execute([$tutorId]);
    return $stmt->fetchAll() ?: [];
}

function weekday_label(int $n): string
{
    $map = [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];
    return $map[$n] ?? (string)$n;
}

function add_request_status_history(
    PDO $pdo,
    int $requestId,
    ?string $oldStatus,
    string $newStatus,
    ?int $changedBy,
    ?string $note = null
): void {
    $stmt = $pdo->prepare("
      INSERT INTO lesson_request_status_history (request_id, old_status, new_status, changed_by, note, changed_at)
      VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$requestId, $oldStatus, $newStatus, $changedBy, $note]);
}

/* ============================================================
   ADMIN
   ============================================================ */
function is_admin(PDO $pdo, ?int $userId): bool
{
    if (!$userId) return false;

    $stmt = $pdo->prepare("SELECT 1 FROM admins WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)$userId]);
    return (bool)$stmt->fetch();
}

function require_admin(PDO $pdo): void
{
    require_login();
    $uid = current_user_id();
    if (!is_admin($pdo, $uid)) {
        set_flash('warning', 'Доступ запрещён.');
        redirect('index.php');
    }
}