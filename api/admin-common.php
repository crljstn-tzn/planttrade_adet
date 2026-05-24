<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function requireAdminSession(): array
{
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        jsonResponse(401, [
            'success' => false,
            'authenticated' => false,
            'message' => 'You need to log in first.',
        ]);
    }

    $role = strtolower((string) ($_SESSION['user']['role'] ?? ''));
    if ($role !== 'admin') {
        jsonResponse(403, [
            'success' => false,
            'authenticated' => true,
            'message' => 'Admin access is required.',
        ]);
    }

    return $_SESSION['user'];
}

function formatDisplayDate(?string $value, string $fallback = ''): string
{
    if (!$value) {
        return $fallback;
    }

    try {
        return (new DateTimeImmutable($value))->format('m/d/Y');
    } catch (Throwable $throwable) {
        return $fallback;
    }
}

function formatCompactDate(?string $value, string $fallback = ''): string
{
    if (!$value) {
        return $fallback;
    }

    try {
        return (new DateTimeImmutable($value))->format('m/d/y');
    } catch (Throwable $throwable) {
        return $fallback;
    }
}

function buildUserDisplayName(array $row): string
{
    $firstName = trim((string) ($row['first_Name'] ?? ''));
    $lastName = trim((string) ($row['last_Name'] ?? ''));
    $fullName = trim($firstName . ' ' . $lastName);

    if ($fullName !== '') {
        return $fullName;
    }

    $username = trim((string) ($row['username'] ?? ''));
    if ($username !== '') {
        return $username;
    }

    return trim((string) ($row['email'] ?? 'Customer')) ?: 'Customer';
}

function splitDisplayName(string $name): array
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn ($part) => $part !== ''));

    if ($parts === []) {
        return ['', ''];
    }

    if (count($parts) === 1) {
        return [$parts[0], ''];
    }

    $firstName = array_shift($parts);
    return [$firstName, implode(' ', $parts)];
}

function buildUserAddress(array $row): string
{
    $parts = [
        trim((string) ($row['street'] ?? '')),
        trim((string) ($row['barangay'] ?? '')),
        trim((string) ($row['city'] ?? '')),
        trim((string) ($row['province'] ?? '')),
    ];

    $parts = array_values(array_filter($parts, static fn ($part) => $part !== ''));

    return implode(', ', $parts);
}

function mapDeliveryStatusToLabel(?string $status): string
{
    $normalized = strtolower(trim((string) $status));

    return match ($normalized) {
        'pending' => 'Pending',
        default => 'Completed',
    };
}

function mapLabelToDeliveryStatus(string $status): string
{
    $normalized = strtolower(trim($status));

    return match ($normalized) {
        'pending' => 'pending',
        default => 'delivered',
    };
}

function buildOrderCode(int $orderId, ?string $dateOrdered): string
{
    $datePart = '000000';

    if ($dateOrdered) {
        try {
            $datePart = (new DateTimeImmutable($dateOrdered))->format('mdy');
        } catch (Throwable $throwable) {
            $datePart = '000000';
        }
    }

    return 'PT-' . $datePart . '-' . str_pad((string) $orderId, 2, '0', STR_PAD_LEFT);
}
