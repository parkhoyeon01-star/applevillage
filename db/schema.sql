-- 방명록. api/guestbook.php 가 표가 없을 때 이 파일을 실행한다.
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
