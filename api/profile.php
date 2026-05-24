<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function requireAuthenticatedUser(): array
{
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        jsonResponse(401, [
            'success' => false,
            'authenticated' => false,
            'message' => 'You need to log in first.',
        ]);
    }

    return $_SESSION['user'];
}

function splitFullName(string $name): array
{
    $trimmed = trim(preg_replace('/\s+/', ' ', $name) ?? '');

    if ($trimmed === '') {
        return ['', ''];
    }

    $parts = explode(' ', $trimmed);
    $firstName = array_shift($parts) ?? '';
    $lastName = trim(implode(' ', $parts));

    return [$firstName, $lastName];
}

function splitAddress(string $address): array
{
    $parts = array_values(array_filter(array_map(
        static fn (string $part): string => trim($part),
        explode(',', $address)
    ), static fn (string $part): bool => $part !== ''));

    return [
        $parts[0] ?? '',
        $parts[1] ?? '',
        $parts[2] ?? '',
        $parts[3] ?? '',
    ];
}

function buildProfilePayload(array $row): array
{
    $name = trim(implode(' ', array_filter([
        (string) ($row['first_Name'] ?? ''),
        (string) ($row['last_Name'] ?? ''),
    ])));

    $address = implode(', ', array_filter([
        trim((string) ($row['street'] ?? '')),
        trim((string) ($row['barangay'] ?? '')),
        trim((string) ($row['city'] ?? '')),
        trim((string) ($row['province'] ?? '')),
    ]));

    return [
        'id' => (int) ($row['user_ID'] ?? 0),
        'username' => (string) ($row['username'] ?? ''),
        'name' => $name,
        'email' => (string) ($row['email'] ?? ''),
        'address' => $address,
        'phone' => trim((string) ($row['phone_number'] ?? '')),
        'role' => (string) ($row['role'] ?? 'User'),
    ];
}

$sessionUser = requireAuthenticatedUser();
$userId = (int) ($sessionUser['id'] ?? 0);
$pdo = getDatabaseConnection();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $profileQuery = $pdo->prepare(
        'SELECT
            u.user_ID,
            u.first_Name,
            u.last_Name,
            u.username,
            u.email,
            u.role,
            u.street,
            u.barangay,
            u.city,
            u.province,
            up.phone_number
         FROM user u
         LEFT JOIN user_phone_num up ON up.user_ID = u.user_ID
         WHERE u.user_ID = :userId
         ORDER BY up.user_Phone_ID DESC
         LIMIT 1'
    );
    $profileQuery->execute([
        ':userId' => $userId,
    ]);

    $profile = $profileQuery->fetch();

    if (!$profile) {
        jsonResponse(404, [
            'success' => false,
            'authenticated' => true,
            'message' => 'Profile not found.',
        ]);
    }

    $_SESSION['user'] = [
        'id' => (int) $profile['user_ID'],
        'username' => (string) $profile['username'],
        'email' => (string) $profile['email'],
        'role' => (string) $profile['role'],
        'name' => buildProfilePayload($profile)['name'],
    ];

    jsonResponse(200, [
        'success' => true,
        'authenticated' => true,
        'profile' => buildProfilePayload($profile),
    ]);
}

requirePost();

$payload = readJsonInput();
$username = trim((string) ($payload['username'] ?? ''));
$name = trim((string) ($payload['name'] ?? ''));
$email = trim((string) ($payload['email'] ?? ''));
$address = trim((string) ($payload['address'] ?? ''));
$phone = trim((string) ($payload['phone'] ?? ''));
$password = (string) ($payload['password'] ?? '');

if ($username === '' || $name === '' || $email === '') {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Username, name, and email are required.',
    ]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Enter a valid email address.',
    ]);
}

if ($password !== '' && strlen($password) < 8) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Password must be at least 8 characters long.',
    ]);
}

$duplicateUserQuery = $pdo->prepare(
    'SELECT user_ID
     FROM user
     WHERE (username = :username OR email = :email) AND user_ID <> :userId
     LIMIT 1'
);
$duplicateUserQuery->execute([
    ':username' => $username,
    ':email' => $email,
    ':userId' => $userId,
]);

if ($duplicateUserQuery->fetch()) {
    jsonResponse(409, [
        'success' => false,
        'message' => 'That username or email is already in use.',
    ]);
}

[$firstName, $lastName] = splitFullName($name);
[$street, $barangay, $city, $province] = splitAddress($address);

$updateFields = [
    'first_Name = :firstName',
    'last_Name = :lastName',
    'username = :username',
    'email = :email',
    'street = :street',
    'barangay = :barangay',
    'city = :city',
    'province = :province',
];
$updateValues = [
    ':firstName' => $firstName,
    ':lastName' => $lastName,
    ':username' => $username,
    ':email' => $email,
    ':street' => $street !== '' ? $street : null,
    ':barangay' => $barangay !== '' ? $barangay : null,
    ':city' => $city !== '' ? $city : null,
    ':province' => $province !== '' ? $province : null,
    ':userId' => $userId,
];

if ($password !== '') {
    $updateFields[] = 'password = :password';
    $updateValues[':password'] = password_hash($password, PASSWORD_DEFAULT);
}

$updateProfileQuery = $pdo->prepare(
    'UPDATE user SET ' . implode(', ', $updateFields) . ' WHERE user_ID = :userId'
);
$updateProfileQuery->execute($updateValues);

$phoneQuery = $pdo->prepare(
    'SELECT user_Phone_ID FROM user_phone_num WHERE user_ID = :userId ORDER BY user_Phone_ID DESC LIMIT 1'
);
$phoneQuery->execute([
    ':userId' => $userId,
]);
$existingPhone = $phoneQuery->fetch();

if ($phone === '') {
    $deletePhoneQuery = $pdo->prepare('DELETE FROM user_phone_num WHERE user_ID = :userId');
    $deletePhoneQuery->execute([
        ':userId' => $userId,
    ]);
} elseif ($existingPhone) {
    $updatePhoneQuery = $pdo->prepare(
        'UPDATE user_phone_num
         SET phone_number = :phoneNumber
         WHERE user_Phone_ID = :phoneId'
    );
    $updatePhoneQuery->execute([
        ':phoneNumber' => $phone,
        ':phoneId' => (int) $existingPhone['user_Phone_ID'],
    ]);
} else {
    $insertPhoneQuery = $pdo->prepare(
        'INSERT INTO user_phone_num (user_ID, phone_number, service_provider)
         VALUES (:userId, :phoneNumber, :serviceProvider)'
    );
    $insertPhoneQuery->execute([
        ':userId' => $userId,
        ':phoneNumber' => $phone,
        ':serviceProvider' => null,
    ]);
}

$profileQuery = $pdo->prepare(
    'SELECT
        u.user_ID,
        u.first_Name,
        u.last_Name,
        u.username,
        u.email,
        u.role,
        u.street,
        u.barangay,
        u.city,
        u.province,
        up.phone_number
     FROM user u
     LEFT JOIN user_phone_num up ON up.user_ID = u.user_ID
     WHERE u.user_ID = :userId
     ORDER BY up.user_Phone_ID DESC
     LIMIT 1'
);
$profileQuery->execute([
    ':userId' => $userId,
]);
$updatedProfile = $profileQuery->fetch();

if (!$updatedProfile) {
    jsonResponse(500, [
        'success' => false,
        'message' => 'Profile updated, but the refreshed profile could not be loaded.',
    ]);
}

$profilePayload = buildProfilePayload($updatedProfile);

$_SESSION['user'] = [
    'id' => $profilePayload['id'],
    'username' => $profilePayload['username'],
    'email' => $profilePayload['email'],
    'role' => $profilePayload['role'],
    'name' => $profilePayload['name'],
];

jsonResponse(200, [
    'success' => true,
    'message' => 'Profile updated successfully.',
    'authenticated' => true,
    'profile' => $profilePayload,
]);
