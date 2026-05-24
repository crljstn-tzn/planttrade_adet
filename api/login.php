<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

requirePost();

$payload = readJsonInput();

$identifier = trim((string) ($payload['email'] ?? $payload['identifier'] ?? ''));
$password = (string) ($payload['password'] ?? '');

if ($identifier === '' || $password === '') {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Email or username and password are required.',
    ]);
}

$pdo = getDatabaseConnection();

$userQuery = $pdo->prepare(
    'SELECT user_ID, username, email, password, role
     FROM user
     WHERE email = :identifier OR username = :identifier
     LIMIT 1'
);
$userQuery->execute([
    ':identifier' => $identifier,
]);

$user = $userQuery->fetch();

if (!$user || !password_verify($password, (string) $user['password'])) {
    jsonResponse(401, [
        'success' => false,
        'message' => 'Invalid email, username, or password.',
    ]);
}

$_SESSION['user'] = [
    'id' => (int) $user['user_ID'],
    'username' => (string) $user['username'],
    'email' => (string) $user['email'],
    'role' => (string) $user['role'],
];

jsonResponse(200, [
    'success' => true,
    'message' => 'Login successful.',
    'user' => $_SESSION['user'],
]);
