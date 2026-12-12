<?php
// api/ 의 PHP 가 함께 쓰는 함수. 직접 여는 파일이 아니다.
declare(strict_types=1);

function jsonHeaders(): void
{
    // 경고 문구가 응답에 섞여 서버 경로가 드러나거나 JSON 이 깨지지 않게 한다
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
}

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

// 앞의 이름부터 찾아 처음으로 값이 있는 환경변수를 돌려준다
function env(string ...$names): string
{
    foreach ($names as $name) {
        $value = (string) getenv($name);
        if ($value !== '') {
            return $value;
        }
    }
    return '';
}

// DB_* 가 기본이고, 호스팅이 PostgreSQL 표준 이름(PG*)으로 넣어 주는 경우도 받는다
function db(): PDO
{
    $settings = [
        'DB_HOST' => env('DB_HOST', 'PGHOST'),
        'DB_PORT' => env('DB_PORT', 'PGPORT') ?: '5432',
        'DB_NAME' => env('DB_NAME', 'PGDATABASE'),
        'DB_USER' => env('DB_USER', 'PGUSER'),
    ];
    foreach ($settings as $name => $value) {
        if ($value === '') {
            throw new RuntimeException("환경변수 $name 가 없습니다");
        }
    }
    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $settings['DB_HOST'], $settings['DB_PORT'], $settings['DB_NAME']);
    return new PDO($dsn, $settings['DB_USER'], env('DB_PASSWORD', 'PGPASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
}

// 필요한 표가 아직 없으면 db/schema.sql 을 실행한다 (여러 번 실행해도 안전하다)
function ensureSchema(PDO $pdo, string $table): void
{
    $check = $pdo->prepare('SELECT to_regclass(?)');
    $check->execute([$table]);
    if ($check->fetchColumn() !== null) {
        return;
    }
    $pdo->exec((string) file_get_contents(__DIR__ . '/../db/schema.sql'));
}

// 도배 방지용. 서버 앞에 프록시가 있으면 REMOTE_ADDR 이 모두 같아지므로, 프록시가 붙인 마지막 주소를 쓴다
function visitorHash(string $purpose): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $isPublic = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if (!$isPublic && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim(end($parts));
    }
    return hash_hmac('sha256', $ip, $purpose . ':' . getenv('DB_PASSWORD') . getenv('OPENROUTER_API_KEY'));
}

// JSON 만 받는다. 다른 사이트의 폼에서 몰래 보내는 요청을 막는다.
function readJson(): array
{
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        respond(415, ['error' => 'JSON 형식으로 보내 주세요.']);
    }
    $data = json_decode((string) file_get_contents('php://input', false, null, 0, 10000), true);
    return is_array($data) ? $data : [];
}
