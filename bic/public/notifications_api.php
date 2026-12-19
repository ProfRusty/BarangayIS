<?php
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');
if (!current_user()) { http_response_code(401); echo '{}'; exit; }
session_write_close();   // do not block other requests while polling
echo json_encode(notifications());
