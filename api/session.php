<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    jsonResponse(200, [
        'authenticated' => false,
        'user' => null,
    ]);
}

jsonResponse(200, [
    'authenticated' => true,
    'user' => $_SESSION['user'],
]);
