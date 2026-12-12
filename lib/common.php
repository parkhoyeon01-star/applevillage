<?php
// api/ 의 PHP 가 함께 쓰는 함수. 직접 여는 파일이 아니다.
declare(strict_types=1);

function jsonHeaders(): void
{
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

function db(): PDO
{
    foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER'] as $name) {
        if ((string) getenv($name) === '') {
            throw new RuntimeException("환경변수 $name 가 없습니다");
        }
    }
    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME'));
    return new PDO($dsn, getenv('DB_USER'), (string) getenv('DB_PASSWORD'), [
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
