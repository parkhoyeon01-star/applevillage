<?php
// 숙소 예약 API (숙소는 한 곳)
//   GET  → 이미 예약된 날짜와 입력 제한
//   POST {"action": "create", check_in, check_out, guests, name, phone} → 예약하고 예약번호를 돌려준다
//   POST {"action": "lookup", code, phone} → 내 예약 확인
//   POST {"action": "cancel", code, phone} → 내 예약 취소
// 연락처가 주소에 남지 않도록 확인도 POST 로 받는다.
declare(strict_types=1);

require __DIR__ . '/../lib/common.php';
jsonHeaders();

// 아래 네 값은 정해진 것이 없어 임시로 둔 것이다
const MAX_GUESTS = 6;
const MAX_NIGHTS = 14;
const BOOK_AHEAD_DAYS = 180;
const MAX_ACTIVE_PER_PHONE = 3;
const MAX_CREATES_PER_HOUR = 5; // 방문자 한 명이 날짜를 마구 막지 못하게
const CODE_CHARS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // 헷갈리는 0 O 1 I 는 뺀다

function today(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Seoul'));
}

function parseDate(mixed $value): ?DateTimeImmutable
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return null;
    }
    return new DateTimeImmutable($value, new DateTimeZone('Asia/Seoul'));
}

function parsePhone(mixed $value): string
{
    $digits = is_string($value) ? (string) preg_replace('/[\s\-]/', '', $value) : '';
    if (!preg_match('/^0\d{8,10}$/', $digits)) {
        respond(400, ['error' => '연락처를 010-0000-0000 형식으로 적어 주세요.']);
    }
    return $digits;
}

function present(array $row): array
{
    $nights = (new DateTimeImmutable($row['check_in']))->diff(new DateTimeImmutable($row['check_out']))->days;
    return [
        'code' => substr($row['code'], 0, 4) . '-' . substr($row['code'], 4),
        'check_in' => $row['check_in'],
        'check_out' => $row['check_out'],
        'nights' => $nights,
        'guests' => (int) $row['guests'],
        'name' => $row['name'],
        'status' => $row['status'],
        'cancelable' => $row['status'] === 'confirmed' && $row['check_in'] >= today()->format('Y-m-d'),
    ];
}

function create(PDO $pdo, array $data): never
{
    $checkIn = parseDate($data['check_in'] ?? null);
    $checkOut = parseDate($data['check_out'] ?? null);
    if ($checkIn === null || $checkOut === null) {
        respond(400, ['error' => '입실일과 퇴실일을 골라 주세요.']);
    }
    if ($checkIn < today()) {
        respond(400, ['error' => '지난 날짜는 예약할 수 없습니다.']);
    }
    if ($checkIn > today()->modify('+' . BOOK_AHEAD_DAYS . ' days')) {
        respond(400, ['error' => '예약은 ' . BOOK_AHEAD_DAYS . '일 안의 날짜만 받습니다.']);
    }
    if ($checkOut <= $checkIn) {
        respond(400, ['error' => '퇴실일은 입실일 다음 날부터 고를 수 있습니다.']);
    }
    if ($checkIn->diff($checkOut)->days > MAX_NIGHTS) {
        respond(400, ['error' => '한 번에 ' . MAX_NIGHTS . '박까지 예약할 수 있습니다.']);
    }
    $guests = filter_var($data['guests'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_GUESTS]]);
    if ($guests === false) {
        respond(400, ['error' => '인원은 1~' . MAX_GUESTS . '명으로 골라 주세요.']);
    }
    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 30 || preg_match('/[\x00-\x1F]/', $name)) {
        respond(400, ['error' => '이름은 1~30자로 적어 주세요.']);
    }
    $phone = parsePhone($data['phone'] ?? null);
    $visitor = visitorHash('reserve');

    $pdo->beginTransaction();
    // 예약은 한 번에 하나씩 처리해 아래 개수 제한이 동시 요청에도 지켜지게 한다
    $pdo->query("SELECT pg_advisory_xact_lock(hashtext('reservations'))");

    $count = $pdo->prepare("SELECT count(*) FROM reservations WHERE ip_hash = ? AND created_at > now() - interval '1 hour'");
    $count->execute([$visitor]);
    if ((int) $count->fetchColumn() >= MAX_CREATES_PER_HOUR) {
        respond(429, ['error' => '예약 요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.']);
    }
    $count = $pdo->prepare("SELECT count(*) FROM reservations WHERE phone = ? AND status = 'confirmed' AND check_out >= ?");
    $count->execute([$phone, today()->format('Y-m-d')]);
    if ((int) $count->fetchColumn() >= MAX_ACTIVE_PER_PHONE) {
        respond(429, ['error' => '한 연락처로는 ' . MAX_ACTIVE_PER_PHONE . '건까지 예약할 수 있습니다.']);
    }

    $code = '';
    for ($i = 0; $i < 8; $i++) {
        $code .= CODE_CHARS[random_int(0, strlen(CODE_CHARS) - 1)];
    }
    $insert = $pdo->prepare('INSERT INTO reservations (code, check_in, check_out, guests, name, phone, ip_hash)
                             VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING *');
    try {
        $insert->execute([$code, $checkIn->format('Y-m-d'), $checkOut->format('Y-m-d'), $guests, $name, $phone, $visitor]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23P01') { // 날짜 겹침 제약 위반
            respond(409, ['error' => '그 날짜에는 이미 예약이 있습니다. 다른 날짜를 골라 주세요.']);
        }
        throw $e;
    }
    $row = $insert->fetch();
    $pdo->commit();
    respond(201, ['reservation' => present($row)]);
}

// 예약번호와 연락처가 모두 맞아야 한다. 어느 쪽이 틀렸는지는 알려 주지 않는다.
function find(PDO $pdo, array $data): array
{
    $code = is_string($data['code'] ?? null) ? strtoupper((string) preg_replace('/[\s\-]/', '', $data['code'])) : '';
    $phone = parsePhone($data['phone'] ?? null);
    $select = $pdo->prepare('SELECT * FROM reservations WHERE code = ? AND phone = ?');
    $select->execute([strlen($code) === 8 ? $code : '', $phone]);
    $row = $select->fetch();
    if ($row === false) {
        respond(404, ['error' => '예약번호와 연락처가 맞는 예약이 없습니다.']);
    }
    return $row;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $pdo = db();
        ensureSchema($pdo, 'reservations');
        $booked = $pdo->prepare("SELECT check_in, check_out FROM reservations
                                 WHERE status = 'confirmed' AND check_out > ? ORDER BY check_in");
        $booked->execute([today()->format('Y-m-d')]);
        respond(200, [
            'today' => today()->format('Y-m-d'),
            'last_check_in' => today()->modify('+' . BOOK_AHEAD_DAYS . ' days')->format('Y-m-d'),
            'max_guests' => MAX_GUESTS,
            'max_nights' => MAX_NIGHTS,
            'booked' => $booked->fetchAll(), // 날짜만. 이름·연락처는 내보내지 않는다
        ]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        respond(405, ['error' => '지원하지 않는 요청입니다.']);
    }

    $data = readJson();
    $pdo = db();
    ensureSchema($pdo, 'reservations');

    switch ($data['action'] ?? null) {
        case 'create':
            create($pdo, $data);
        case 'lookup':
            respond(200, ['reservation' => present(find($pdo, $data))]);
        case 'cancel':
            $row = find($pdo, $data);
            if (!present($row)['cancelable']) {
                respond(409, ['error' => $row['status'] === 'canceled' ? '이미 취소된 예약입니다.' : '입실일이 지난 예약은 취소할 수 없습니다.']);
            }
            $pdo->prepare("UPDATE reservations SET status = 'canceled' WHERE id = ?")->execute([$row['id']]);
            $row['status'] = 'canceled';
            respond(200, ['reservation' => present($row)]);
        default:
            respond(400, ['error' => '요청을 알 수 없습니다.']);
    }
} catch (Throwable $e) {
    error_log('reserve: ' . $e->getMessage());
    respond(500, ['error' => '지금은 예약을 처리할 수 없습니다. 잠시 후 다시 시도해 주세요.']);
}
