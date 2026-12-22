<?php

// Mock API. It logs every request, then answers based on the requested path. The path starts with the original host

$url = $_SERVER['REQUEST_URI'];
$path = parse_url($url, PHP_URL_PATH);

file_put_contents(getenv('PINMETO_TEST_LOG'), json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'url' => ltrim($url, '/'),
    'content_type' => explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0],
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? '',
    'body' => file_get_contents('php://input'),
    'form' => $_POST,
    'files' => array_map(static fn(array $file): array => [
        'name' => $file['name'],
        'type' => $file['type'],
        'hash' => $file['error'] === UPLOAD_ERR_OK ? md5_file($file['tmp_name']) : null,
    ], $_FILES),
])."\n", FILE_APPEND);

header('Content-Type: application/json');

if(str_ends_with($path, '/oauth/token')) {
    $app_id = $_SERVER['PHP_AUTH_USER'] ?? '';

    if($app_id === 'bad-app') {
        http_response_code(400);
        echo '{"code":400,"error":"invalid_client","error_description":"Client credentials are invalid"}';
    } elseif($app_id === 'limited-app') {
        http_response_code(429);
        header('X-RateLimit-Reset: 1796634922');
        echo '"Rate limit exceeded"';
    } else {
        echo json_encode([
            'token_type' => 'bearer',
            'access_token' => 'token-'.$app_id,
            'expires_in' => $app_id === 'short-app' ? 30 : 3600,
        ]);
    }
} elseif(preg_match('~/status-(\d+)$~', $path, $matches)) {
    http_response_code((int)$matches[1]);
    header('X-RateLimit-Reset: 1796634922');
    echo '{"message":"Status '.$matches[1].'"}';
} elseif(str_ends_with($path, '/invalid')) {
    echo '<html></html>';
} elseif(str_ends_with($path, '/empty')) {
    // No content
} elseif(str_ends_with($path, '/v4/account/locations') && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $page = (int)($_GET['page'] ?? 1);

    echo json_encode([
        'data' => $page > 3 ? [] : [['storeId' => $page.'a'], ['storeId' => $page.'b']],
        'paging' => ['totalPages' => 3, 'totalItems' => 6],
    ]);
} else {
    echo '{"ok":true}';
}
