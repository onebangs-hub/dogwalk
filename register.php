<?php
/** 로그인 없이 기기마다 계정을 쓰므로 회원가입 · 아이디/비밀번호 찾기는 쓰지 않는다. 예전 주소로 오면 첫 화면으로 보낸다 */
require __DIR__ . '/inc/bootstrap.php';
redirect('index.php');
