<?php

declare(strict_types=1);

require dirname(__DIR__) . '/api/bootstrap.php';

$pdo = getDatabaseConnection();

$username = 'admin';
$email = 'admin@gmail.com';
$passwordHash = password_hash('abcABC123!@#', PASSWORD_DEFAULT);
$role = 'Admin';

$existingUserQuery = $pdo->prepare(
    'SELECT user_ID FROM user WHERE username = :username OR email = :email ORDER BY user_ID ASC LIMIT 1'
);
$existingUserQuery->execute([
    ':username' => $username,
    ':email' => $email,
]);

$existingUserId = (int) ($existingUserQuery->fetchColumn() ?: 0);

if ($existingUserId > 0) {
    $updateUserQuery = $pdo->prepare(
        'UPDATE user
         SET username = :username,
             email = :email,
             password = :password,
             role = :role
         WHERE user_ID = :userId'
    );
    $updateUserQuery->execute([
        ':username' => $username,
        ':email' => $email,
        ':password' => $passwordHash,
        ':role' => $role,
        ':userId' => $existingUserId,
    ]);

    echo "Updated admin account (user_ID {$existingUserId})." . PHP_EOL;
    exit(0);
}

$createUserQuery = $pdo->prepare(
    'INSERT INTO user (username, email, password, role) VALUES (:username, :email, :password, :role)'
);
$createUserQuery->execute([
    ':username' => $username,
    ':email' => $email,
    ':password' => $passwordHash,
    ':role' => $role,
]);

$userId = (int) $pdo->lastInsertId();

echo "Created admin account (user_ID {$userId})." . PHP_EOL;
