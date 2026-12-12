<?php
// 관리자 API (관리자 1명, 비밀번호는 환경변수 admin_password)
//   GET  → 예약과 방명록 목록 (로그인 필요)
//   POST {"action": "login", password} / {"action": "logout"}
//   POST {"action": "cancel_reservation", id} / {"action": "delete_guestbook", id} (로그인 필요)
declare(strict_types=1);

require __DIR__ . '/../lib/common.php';
jsonHeaders();

const MIN_PASSWORD_LENGTH = 8;
const IDLE_SECONDS = 1800;       // 30분 동안 쓰지 않으면 다시 로그인
const FAIL_WINDOW_SECONDS = 600; // 이 시간 안에
const MAX_FAILS_PER_VISITOR = 5; // 한 사람이 이만큼
const MAX_FAILS_TOTAL = 50;      // 또는 모두 합쳐 이만큼 틀리면 잠시 막는다

function adminPassword(): string
{
    $password = env('admin_password', 'ADMIN_PASSWORD'); // 대문자만 되는 설정 화면 대비
    if (mb_strlen($password) < MIN_PASSWORD_LENGTH) {
        respond(503, ['error' => '관리자 비밀번호가 설정되지 않았습니다. 환경변수 admin_password 를 ' . MIN_PASSWORD_LENGTH . '자 이상으로 설정해 주세요.']);
    }
    return $password;
}

// 비밀번호가 바뀌면 이전 로그인은 무효가 된다
function passwordStamp(): string
{
    return hash_hmac('sha256', adminPassword(), 'admin-session');
}

function startSession(): void
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) IDLE_SECONDS);
    session_name('applevillage_admin');
    session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
    session_start();
}

function isLoggedIn(): bool
{
    $admin = $_SESSION['admin'] ?? null;
    if (!is_array($admin) || time() - $admin['at'] > IDLE_SECONDS || !hash_equals(passwordStamp(), $admin['stamp'])) {
        unset($_SESSION['admin']);
        return false;
    }
    $_SESSION['admin']['at'] = time();
    return true;
}

// settings 표에 "실패 횟수:처음 실패한 시각" 으로 저장한다
function failCount(PDO $pdo, string $key): array
{
    $select = $pdo->prepare('SELECT value FROM settings WHERE key = ?');
    $select->execute([$key]);
    [$count, $since] = array_map('intval', explode(':', (string) ($select->fetchColumn() ?: '0:0')) + [0, 0]);
    return time() - $since > FAIL_WINDOW_SECONDS ? [0, time()] : [$count, $since];
}

function login(PDO $pdo, array $data): never
{
    $password = adminPassword();
    $input = is_string($data['password'] ?? null) ? $data['password'] : '';
    $visitorKey = 'login_fail:' . visitorHash('admin');
    $totalKey = 'login_fail:all';

    $pdo->beginTransaction();
    // 동시에 여러 번 시도해도 횟수를 빠짐없이 세도록 한 번에 하나씩 처리한다
    $pdo->query("SELECT pg_advisory_xact_lock(hashtext('admin-login'))");
    [$mine, $mineSince] = failCount($pdo, $visitorKey);
    [$total, $totalSince] = failCount($pdo, $totalKey);
    if ($mine >= MAX_FAILS_PER_VISITOR || $total >= MAX_FAILS_TOTAL) {
        respond(429, ['error' => '비밀번호를 여러 번 틀렸습니다. 10분 뒤에 다시 시도해 주세요.']);
    }

    if (!hash_equals(hash('sha256', $password), hash('sha256', $input))) {
        $save = $pdo->prepare('INSERT INTO settings (key, value) VALUES (?, ?)
                               ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value');
        $save->execute([$visitorKey, ($mine + 1) . ':' . $mineSince]);
        $save->execute([$totalKey, ($total + 1) . ':' . $totalSince]);
        $pdo->commit();
        respond(401, ['error' => '비밀번호가 맞지 않습니다.']);
    }

    $pdo->prepare('DELETE FROM settings WHERE key = ?')->execute([$visitorKey]);
    $pdo->commit();
    session_regenerate_id(true);
    $_SESSION['admin'] = ['at' => time(), 'stamp' => passwordStamp()];
    respond(200, ['ok' => true]);
}

function lists(PDO $pdo): array
{
    $reservations = $pdo->query(
        "SELECT id, code, check_in, check_out, guests, name, phone, status
         FROM reservations ORDER BY check_in DESC, id DESC LIMIT 200"
    )->fetchAll();
    $guestbook = $pdo->query(
        "SELECT id, nickname, content, ai_reply AS reply,
                to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS created_at
         FROM guestbook ORDER BY id DESC LIMIT 200"
    )->fetchAll();
    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    return ['today' => $today, 'reservations' => $reservations, 'guestbook' => $guestbook];
}

function targetId(array $data): int
{
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        respond(400, ['error' => '대상을 알 수 없습니다.']);
    }
    return $id;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'GET' && $method !== 'POST') {
        header('Allow: GET, POST');
        respond(405, ['error' => '지원하지 않는 요청입니다.']);
    }
    $data = $method === 'POST' ? readJson() : [];
    $action = $data['action'] ?? null;

    adminPassword(); // 설정되지 않았으면 여기서 끝낸다
    startSession();

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        respond(200, ['ok' => true]);
    }
    if ($action !== 'login' && !isLoggedIn()) {
        respond(401, ['error' => '로그인해 주세요.']);
    }

    $pdo = db();
    ensureSchema($pdo, 'settings');

    if ($method === 'GET') {
        respond(200, lists($pdo));
    }

    switch ($action) {
        case 'login':
            login($pdo, $data);
        case 'cancel_reservation':
            $update = $pdo->prepare("UPDATE reservations SET status = 'canceled' WHERE id = ? AND status = 'confirmed'");
            $update->execute([targetId($data)]);
            if ($update->rowCount() === 0) {
                respond(409, ['error' => '이미 취소되었거나 없는 예약입니다.']);
            }
            respond(200, ['ok' => true]);
        case 'delete_guestbook':
            $delete = $pdo->prepare('DELETE FROM guestbook WHERE id = ?');
            $delete->execute([targetId($data)]);
            if ($delete->rowCount() === 0) {
                respond(409, ['error' => '이미 삭제된 글입니다.']);
            }
            respond(200, ['ok' => true]);
        default:
            respond(400, ['error' => '요청을 알 수 없습니다.']);
    }
} catch (Throwable $e) {
    error_log('admin: ' . $e->getMessage());
    respond(500, ['error' => '지금은 처리할 수 없습니다. 잠시 후 다시 시도해 주세요.']);
}
