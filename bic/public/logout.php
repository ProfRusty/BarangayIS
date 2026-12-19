<?php
require __DIR__ . '/../includes/bootstrap.php';
if (current_user()) audit('logout', 'users', current_user()['id']);
$_SESSION = []; session_destroy();
header('Location: ' . url('login.php'));
