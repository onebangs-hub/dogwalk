<?php
require __DIR__ . '/inc/bootstrap.php';
if (is_post()) { csrf_check(); logout_user(); }
redirect('index.php');
