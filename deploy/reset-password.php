<?php
declare(strict_types=1);
/**
 * Emergency password reset via SSH:
 *   sudo -u www-data php /var/www/johnkildunneplastering.co.uk/deploy/reset-password.php "NewStrongPassword"
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
$newPass = $argv[1] ?? '';
if (strlen($newPass) < 8) {
    exit("Usage: php deploy/reset-password.php \"NewPassword8CharsMin\"\n");
}
require __DIR__ . '/../app/bootstrap.php';
$email = get_setting('email', 'Johnkildunne@gmail.com');
$hash = password_hash($newPass, PASSWORD_DEFAULT);
$existing = q('SELECT id FROM admins LIMIT 1')->fetch();
if ($existing) {
    q('UPDATE admins SET password_hash = ? WHERE id = ?', [$hash, $existing['id']]);
    echo "Password updated for admin ID {$existing['id']}.\n";
} else {
    q('INSERT INTO admins (email, name, password_hash, created_at) VALUES (?, ?, ?, ?)', [$email, 'John Kildunne', $hash, date('c')]);
    echo "Created admin account for $email.\n";
}
