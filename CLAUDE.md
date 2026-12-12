# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 작업 규칙

- 사용자가 요청한 것만 한다. 요청하지 않은 파일 생성, 구현, 커밋, 푸시를 하지 않는다.
- 사용자에게는 한국어로 답한다. 터미널이나 설정 파일을 다루는 일은 한 단계씩 쉽게 설명한다.
- `.env`의 값(API 키, 관리자 비밀번호)은 출력하지 않는다. 확인이 필요하면 길이나 형식만 본다.

## 현재 상태

'사과마을'은 연습용으로 만드는 가상의 마을 사이트다. 2026-12-12 기준으로 첫 화면, 방명록, 숙소 예약, 관리자 화면이 구현되어 있다. 방명록·예약·관리자 화면에는 리멤버 디자인을 적용했고, Vercel 배포 준비는 했지만 배포는 아직이다. 저장소는 https://github.com/parkhoyeon01-star/applevillage.git 이다.

## 먼저 읽을 문서

- `PRD.md`: 요구사항과 구현 상태의 기준. `(제안)`·`(임시값)`과 '확인할 것'은 사용자가 확정하지 않은 내용이다.
- `remember.md`: '리멤버' 디자인 원본. `style.css`가 이것을 따른다.
- `첫화면-layers/CLAUDE.md`: 첫 화면 레이어의 처음 지침. 지금 동작과 다른 부분은 `PRD.md` 5.0이 우선한다. 같은 폴더의 `index.html`은 레이어 확인용이며 홈페이지 코드가 아니다.

## 명령

빌드 단계와 자동 테스트는 없다.

로컬 서버 (PostgreSQL + PHP, 끝낼 때 Ctrl+C):

```bash
./dev/start.sh
```

PHP 문법 검사:

```bash
/opt/homebrew/opt/php@8.2/bin/php -l api/reserve.php
```

- 주소는 `http://127.0.0.1:8000/`이다. `PORT=8001 ./dev/start.sh`로 바꿀 수 있다.
- `start.sh`는 `.env`를 켤 때 한 번 읽는다. 값을 바꾸면 서버를 다시 켠다.
- PHP와 PostgreSQL은 Homebrew로 설치했고 `PATH`에는 없다. PostgreSQL을 직접 켤 때는 `LC_ALL=en_US.UTF-8`이 필요하다.

## 구조

PHP + PostgreSQL (배포는 Vercel 컨테이너). 프레임워크와 외부 라이브러리가 없고, 화면마다 HTML 한 파일에 스크립트를 담고, 방명록·예약·관리자 화면의 스타일은 `style.css` 하나를 함께 쓴다. 첫 화면만 스타일을 `index.html` 안에 둔다.

- 화면마다 `api/`의 PHP가 하나씩 대응한다: `guestbook`, `reserve`, `admin`. 데이터베이스 접속과 OpenRouter 호출은 서버에서만 한다.
- 공통 함수(DB 접속, JSON 응답, 입력 읽기, 방문자 구분)는 `lib/common.php`에 있다.
- `db/schema.sql`은 필요한 표가 없을 때 API가 **파일 전체를** 실행한다. 그래서 모든 문장은 여러 번 실행해도 안전해야 한다. 이미 있는 표의 열을 바꾸는 것은 반영되지 않으므로 별도의 `ALTER` 문이 필요하다.
- 예약 날짜 겹침은 PHP가 아니라 DB의 제외 제약(`reservations_no_overlap`)이 막는다.
- POST는 `application/json`만 받는다(다른 사이트의 폼 전송 차단). 손님이 쓴 값은 화면에 `textContent`로만 넣는다.
- 방명록은 글을 먼저 저장한 뒤 AI를 호출한다. AI가 실패해도 글은 남는다.
- 관리자 로그인 상태는 `settings` 표에 저장하고 쿠키에는 임의의 토큰만 둔다.

## 첫 화면 구조 (`index.html`)

- `.stage`(화면 2개 높이) > `.hero`(sticky) > `.camera`(스크롤 확대, 처음 나타날 때 페이드) > `.scene`(3:2, cover). 이름·소개(`.intro`)와 메뉴(`.menu`)는 `.camera` 밖에 있어 움직이지 않는다.
- 레이어는 두 묶음이다. `.far`(하늘)와 `.village`(마을, 능선 덮개, 앞바다, 잔물결 canvas, 창문). `.village` 안의 레이어는 함께 움직여야 정렬이 유지된다.
- 한 요소에 여러 움직임이 겹치므로 속성을 나눠 쓴다. 등장 애니메이션은 `translate`·`scale`, 마우스 움직임은 `.village`·`.far`의 `transform`이다. 하늘 이동은 `.sky`의 `transform`이다.
- `.village`는 가장자리에 빈틈이 생기지 않도록 2% 크게 둔다. 마우스 이동 폭을 늘리면 이 여유도 확인한다.
- 능선 덮개의 마스크는 CSS의 SVG data URI이며, 다각형은 `02-land.webp`의 능선을 따른 좌표다.
- 파일을 직접 열어도 동작해야 하므로 canvas에서 `getImageData`를 쓰지 않는다 (`file://`에서는 오류가 난다).

## 커밋

git 작성자가 설정되어 있지 않다. 사용자는 GitHub 비공개 주소를 골랐으므로 git 설정은 바꾸지 않고 커밋할 때만 지정한다.

```bash
git -c user.name="parkhoyeon01-star" -c user.email="parkhoyeon01-star@users.noreply.github.com" commit
```

## 배포 (Vercel, 아직 하지 않음)

`PRD.md` 11번과 16번을 먼저 읽는다.

- `Dockerfile.vercel`이 PHP 8.3 + Apache 컨테이너를 만든다. 로컬에는 Docker가 없어 이미지를 빌드해 본 적이 없다.
- 컨테이너에는 `.dockerignore`에 없는 파일이 모두 들어가고 웹 루트에 놓인다. 루트의 `.htaccess`가 문서·스크립트·`lib/`·`db/`·숨김 파일을 막는다. 서버에서만 써야 하는 파일을 새로 만들면 규칙에 걸리는지 확인한다. 로컬 개발 서버는 `.htaccess`를 읽지 않고 `dev/router.php`를 쓴다.
- 서버는 수시로 새로 만들어진다. 파일이나 PHP 파일 세션에 상태를 두지 않고 DB에 둔다.
- DB는 외부 PostgreSQL이다. 풀러를 통해 붙으므로 연결에 상태를 남기는 기능(세션 잠금, `SET`, 이름 있는 prepared statement)을 쓰지 않는다. 트랜잭션 잠금(`pg_advisory_xact_lock`)은 된다.

## 디자인

`remember.md`는 색·서체·간격 토큰(상단 frontmatter)과 사용 원칙(`Do's and Don'ts`)으로 되어 있다. 무채색 바탕에 오렌지는 강조에만 쓰고 버튼 기본 채움은 검정이다. 가져올 것은 시각 언어뿐이며, 리멤버의 채용 서비스 문구나 흐름은 옮기지 않는다. 색과 모서리 값은 `style.css`의 `:root`에 있고, 어두운 화면 값은 그 아래 `prefers-color-scheme` 블록에 있다. 첫 화면의 명조체는 사용자가 고른 것이라 그대로 둔다.
