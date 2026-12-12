# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 작업 규칙

- 사용자가 요청한 것만 한다. 요청하지 않은 파일 생성, 구현, 커밋, 푸시를 하지 않는다.
- 사용자에게는 한국어로 답한다.

## 현재 상태

'사과마을'은 연습용으로 만드는 가상의 마을 사이트다. 2026-12-12 기준으로 **첫 화면(`index.html`)만 구현되어 있고**, 방명록·예약·관리자 화면과 PHP·DB는 아직 없다. 리멤버 디자인도 적용 전이다. 저장소는 https://github.com/parkhoyeon01-star/applevillage.git 이다.

## 먼저 읽을 문서

- `PRD.md`: 요구사항의 기준. `(제안)` 표시 항목과 '확인할 것'은 사용자가 확정하지 않은 내용이다.
- `remember.md`: 적용할 '리멤버' 디자인. 사용자가 적용을 요청할 때 쓴다.
- `첫화면-layers/CLAUDE.md`: 첫 화면 레이어의 처음 지침. 지금 동작과 다른 부분은 `PRD.md` 5.0이 우선한다. 같은 폴더의 `index.html`은 레이어 확인용이며 홈페이지 코드가 아니다.

## 명령

빌드·린트·테스트 도구는 없다. 2026-12-12 기준 이 컴퓨터에는 `php`와 `psql`이 설치되어 있지 않다.

정적 파일 미리보기 (PHP는 실행되지 않는다):

```bash
python3 -m http.server 8000
```

## 첫 화면 구조 (`index.html`)

외부 라이브러리 없이 한 파일에 CSS와 스크립트를 담았다.

- `.stage`(화면 2개 높이) > `.hero`(sticky) > `.camera`(스크롤 확대) > `.scene`(3:2, cover) 순으로 감싼다. 레이어는 모두 `.scene` 안에서 정렬한다.
- 레이어 순서: 하늘, 마을, 능선 덮개, 앞바다, 잔물결 canvas, 창문, 커서 효과 canvas
- 커서 효과는 커서 주변의 레이어를 `composite()`에서 다시 합쳐 그린다. **레이어를 추가·변경하거나 CSS 효과를 걸면 `composite()`에도 반영해야** 커서 주변만 다르게 보이지 않는다.
- 능선 덮개의 마스크는 CSS의 SVG data URI이며, 스크립트가 그 값을 읽어 같이 쓴다. 다각형은 `02-land.webp`의 능선을 따른 좌표다.
- 파일을 직접 열어도 동작해야 하므로 canvas에서 `getImageData`를 쓰지 않는다 (`file://`에서는 오류가 난다).

## 전체 구조 (계획)

PHP + PostgreSQL로 만들어 cafe24 AI space에 배포한다. 프레임워크나 빌드 단계는 요구사항에 없다.

- 화면: 첫 화면, `guestbook.html`, `reserve.html`, `admin.html`
- 서버: `api/` 안의 PHP 3개. 데이터베이스 접속과 OpenRouter 호출은 여기에서만 한다.
- DB 표: `guestbook`, `reservations`, `settings`
- AI 안내원 '사과'가 방명록 글에 답한다. 기본 모델과 대체 모델 목록은 `PRD.md` 10번에 있다.
- 숙소는 한 곳이다(오션뷰, 강아지 동반 마당). 예약 화면에 숙소 선택이 없다.
- 회원가입·방문자 로그인·결제는 없다. 예약 확인·취소는 예약번호와 연락처로 한다.
- 비밀값은 환경변수에만 둔다: `OPENROUTER_API_KEY`, `admin_password`(소문자), `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`

## 디자인 적용 시

`remember.md`는 색·서체·간격 토큰(상단 frontmatter)과 사용 원칙(`Do's and Don'ts`)으로 되어 있다. 무채색 바탕에 오렌지는 강조에만 쓰고 버튼 기본 채움은 검정이다. 가져올 것은 시각 언어뿐이며, 리멤버의 채용 서비스 문구나 흐름은 옮기지 않는다.

## 자료

`홍보용 이미지/`의 PNG는 장당 2~3MB이고 파일명에 한글과 공백이 있다. 원본은 그대로 두고, 웹에서는 영문 파일명의 축소본을 쓰는 것이 안전하다.
