#!/bin/sh
# 로컬 개발 서버: PostgreSQL 과 PHP 를 켠다. 끝낼 때는 Ctrl+C.
set -e
cd "$(dirname "$0")/.."

PHP=/opt/homebrew/opt/php@8.2/bin/php
PG=/opt/homebrew/opt/postgresql@17/bin
DATA=/opt/homebrew/var/postgresql@17
PORT="${PORT:-8000}"

[ -f .env ] || cp .env.example .env
# 셸 코드로 실행하지 않고 글자 그대로 읽는다. 비밀번호에 $ & 공백 등이 있어도 된다.
while IFS= read -r line || [ -n "$line" ]; do
    case "$line" in
        ''|'#'*) ;;
        *=*) export "$line" ;;
    esac
done < .env
: "${DB_USER:=$(whoami)}"
export DB_USER
export LC_ALL=en_US.UTF-8 # 없으면 macOS 에서 PostgreSQL 이 켜지지 않는다

# 이미 켜져 있지 않을 때만 켜고, 여기서 켠 것만 끝날 때 끈다
if ! "$PG/pg_ctl" -D "$DATA" status >/dev/null 2>&1; then
    "$PG/pg_ctl" -D "$DATA" -l "$DATA/server.log" -w start
    trap '"$PG/pg_ctl" -D "$DATA" -w stop' EXIT
    trap 'exit 0' INT TERM
fi

if ! "$PG/psql" -h "$DB_HOST" -p "$DB_PORT" -d postgres -tAc \
    "SELECT 1 FROM pg_database WHERE datname = '$DB_NAME'" | grep -q 1; then
    "$PG/createdb" -h "$DB_HOST" -p "$DB_PORT" "$DB_NAME"
fi

echo "http://127.0.0.1:$PORT/guestbook.html"
# 여러 작업자를 두어 AI 답글을 기다리는 동안에도 다른 요청을 처리한다
PHP_CLI_SERVER_WORKERS=4 "$PHP" -S "127.0.0.1:$PORT" -t . dev/router.php
