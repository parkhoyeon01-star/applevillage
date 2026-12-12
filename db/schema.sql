-- 표가 없을 때 api/ 의 PHP 가 이 파일 전체를 실행한다. 여러 번 실행해도 안전해야 한다.

-- 방명록
CREATE TABLE IF NOT EXISTS guestbook (
    id         BIGSERIAL PRIMARY KEY,
    nickname   VARCHAR(20)  NOT NULL CHECK (char_length(nickname) >= 1),
    content    VARCHAR(500) NOT NULL CHECK (char_length(content) >= 1),
    ai_reply   TEXT,
    -- 도배 방지용. IP 주소 자체가 아니라 알아볼 수 없게 바꾼 값을 저장한다.
    ip_hash    CHAR(64)     NOT NULL,
    created_at TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS guestbook_ip_created ON guestbook (ip_hash, created_at DESC);

-- 숙소 예약 (숙소는 한 곳)
CREATE TABLE IF NOT EXISTS reservations (
    id         BIGSERIAL PRIMARY KEY,
    code       CHAR(8)     NOT NULL UNIQUE,   -- 예약번호
    check_in   DATE        NOT NULL,
    check_out  DATE        NOT NULL,
    guests     SMALLINT    NOT NULL CHECK (guests >= 1),
    name       VARCHAR(30) NOT NULL,
    phone      VARCHAR(11) NOT NULL,          -- 숫자만
    status     VARCHAR(10) NOT NULL DEFAULT 'confirmed' CHECK (status IN ('confirmed', 'canceled')),
    ip_hash    CHAR(64)    NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (check_out > check_in),
    -- 확정된 예약끼리는 날짜가 겹칠 수 없다. 퇴실일에 다른 손님이 입실하는 것은 된다.
    CONSTRAINT reservations_no_overlap
        EXCLUDE USING gist (daterange(check_in, check_out) WITH &&) WHERE (status = 'confirmed')
);

-- 설정. 지금은 관리자 로그인 상태와 실패 횟수를 저장한다
CREATE TABLE IF NOT EXISTS settings (
    key   VARCHAR(100) PRIMARY KEY,
    value TEXT         NOT NULL
);
