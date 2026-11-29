<?php

$request = \Illuminate\Http\Request::create(
    '/api/guest/solutions',
    'GET',
    [],
    [],
    [],
    ['HTTP_ACCEPT' => 'application/json']
);

$response = app()->handle($request);
$data = json_decode($response->getContent(), true);

$forbidden = ['is_active', 'created_at', 'updated_at'];
$found = [];

if (is_array($data)) {
    foreach ($data as $index => $solution) {
        if (is_array($solution)) {
            $leaked = array_intersect($forbidden, array_keys($solution));

            if (!empty($leaked)) {
                $found[$index] = array_values($leaked);
            }
        }
    }
}

dump([
    'status' => $response->getStatusCode(),
    'content_type' => $response->headers->get('Content-Type'),
    'jumlah_solusi' => is_array($data) ? count($data) : null,
    'field_terlarang_ditemukan' => $found,
]);