
<?php

http_response_code(418);

header('Content-Type: application/json');

echo json_encode([
    'message' => 'Raw PHP status test',
    'status' => http_response_code()
]);
