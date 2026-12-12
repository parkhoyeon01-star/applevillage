<?php
// 로컬 개발 서버 전용. .env 같은 숨김 파일과 개발용 폴더는 내보내지 않는다.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#(^|/)\.#', $path) || preg_match('#^/+(dev|db|lib)(/|$)#i', $path)) {
    http_response_code(404);
    exit;
}
return false; // 나머지는 PHP 내장 서버가 그대로 처리한다
