<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function get_db_connection(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_PASS === 'YOUR_IONOS_DB_PASSWORD' || DB_HOST === 'db5000000000.hosting-data.io') {
        throw new RuntimeException('Database credentials have not been configured in config.php.');
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

/**
 * Strictly validates and normalizes (hours, minutes, seconds) on the server:
 * - Rejects booleans, floats, arrays, objects, negative numbers, or non-digit strings.
 * - Enforces cascading rules:
 *   1. If hours >= 24 -> cap hours at 24 and zero out minutes and seconds.
 *   2. Else if seconds > 59 -> zero out minutes and hours (capped at 86,400s).
 *   3. Else if minutes > 59 -> zero out hours (capped at 1,440m / 86,400s total).
 * - Combined total must be strictly between 1 and 86,400 seconds (24 hours).
 */
function sanitize_and_validate_duration($rawHours, $rawMinutes, $rawSeconds): array {
    $parseStrictInt = static function ($val): int {
        if (is_bool($val) || is_array($val) || is_object($val) || $val === null) {
            throw new InvalidArgumentException('Duration fields must be positive whole numbers.');
        }
        if (is_int($val)) {
            if ($val < 0 || $val > 86400) {
                throw new InvalidArgumentException('Duration value out of allowed range.');
            }
            return $val;
        }
        if (is_string($val)) {
            $trimmed = trim($val);
            if (!preg_match('/^[0-9]{1,6}$/', $trimmed)) {
                throw new InvalidArgumentException('Duration fields must contain only digits.');
            }
            $num = (int)$trimmed;
            if ($num < 0 || $num > 86400) {
                throw new InvalidArgumentException('Duration value out of allowed range.');
            }
            return $num;
        }
        throw new InvalidArgumentException('Duration fields must be positive whole numbers.');
    };

    $h = $parseStrictInt($rawHours);
    $m = $parseStrictInt($rawMinutes);
    $s = $parseStrictInt($rawSeconds);

    if ($h > 24) {
        $h = 24;
        $m = 0;
        $s = 0;
    } elseif ($h === 24 && ($m > 0 || $s > 0)) {
        $m = 0;
        $s = 0;
    } elseif ($s > 59) {
        $m = 0;
        $h = 0;
        if ($s > 86400) {
            $s = 86400;
        }
    } elseif ($m > 59) {
        $h = 0;
        if ($m > 1440) {
            $m = 1440;
            $s = 0;
        } elseif (($m * 60 + $s) > 86400) {
            $m = 1440;
            $s = 0;
        }
    }

    $totalSeconds = ($h * 3600) + ($m * 60) + $s;

    if ($totalSeconds < 1) {
        throw new InvalidArgumentException('Total duration must be at least 1 second.');
    }

    if ($totalSeconds > 86400) {
        throw new InvalidArgumentException('Combined duration cannot exceed 24 hours (86,400 seconds).');
    }

    return [
        'hours'         => $h,
        'minutes'       => $m,
        'seconds'       => $s,
        'total_seconds' => $totalSeconds,
    ];
}
