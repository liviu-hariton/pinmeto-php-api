<?php

// Mock API. It logs every request, then answers based on the requested path

$path = $_SERVER['REQUEST_URI'];

file_put_contents(getenv('PINMETO_TEST_LOG'), json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $path,
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? '',
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? '',
    'body' => file_get_contents('php://input'),
])."\n", FILE_APPEND);

header('Content-Type: application/json');

if(str_ends_with($path, '/oauth/token')) {
    $app_id = $_SERVER['PHP_AUTH_USER'] ?? '';

    if($app_id === 'bad-app') {
        http_response_code(401);
        echo '{"error":"invalid_client"}';
    } else {
        echo json_encode([
            'access_token' => 'token-'.$app_id,
            'expires_in' => $app_id === 'short-app' ? 30 : 3600,
        ]);
    }
} elseif(str_ends_with($path, '/missing')) {
    http_response_code(404);
    echo '{"error":"not found"}';
} else {
    echo '{"ok":true}';
}
