<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

requirePost();

$payload = readJsonInput();

$username = trim((string) ($payload['username'] ?? ''));
$email = trim((string) ($payload['email'] ?? ''));
$password = (string) ($payload['password'] ?? '');
$confirmPassword = (string) ($payload['confirmPassword'] ?? '');

if ($username === '' || $email === '' || $password === '' || $confirmPassword === '') {
    jsonResponse(422, [
        'success' => false,
        'message' => 'All fields are required.',
    ]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Enter a valid email address.',
    ]);
}

if ($password !== $confirmPassword) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Passwords do not match.',
    ]);
}

if (strlen($password) < 8) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Password must be at least 8 characters long.',
    ]);
}

$pdo = getDatabaseConnection();

$existingUserQuery = $pdo->prepare(
    'SELECT user_ID FROM user WHERE username = :username OR email = :email LIMIT 1'
);
$existingUserQuery->execute([
    ':username' => $username,
    ':email' => $email,
]);

if ($existingUserQuery->fetch()) {
    jsonResponse(409, [
        'success' => false,
        'message' => 'That username or email is already registered.',
    ]);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

$createUserQuery = $pdo->prepare(
    'INSERT INTO user (username, email, password, role) VALUES (:username, :email, :password, :role)'
);
$createUserQuery->execute([
    ':username' => $username,
    ':email' => $email,
    ':password' => $passwordHash,
    ':role' => 'User',
]);

$userId = (int) $pdo->lastInsertId();

$_SESSION['user'] = [
    'id' => $userId,
    'username' => $username,
    'email' => $email,
    'role' => 'User',
];

jsonResponse(201, [
    'success' => true,
    'message' => 'Account created successfully.',
    'user' => $_SESSION['user'],
]);
