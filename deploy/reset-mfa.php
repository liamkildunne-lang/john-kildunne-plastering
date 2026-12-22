<?php
declare(strict_types=1);
/**
 * Emergency CLI recovery script to disable MFA and revoke trusted devices.
 * Usage:
 *   sudo -u www-data php /var/www/johnkildunneplastering.co.uk/deploy/reset-mfa.php
 *   sudo -u www-data php /var/www/johnkildunneplastering.co.uk/deploy/reset-mfa.php Johnkildunne@gmail.com
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
require_once __DIR__ . '/../app/bootstrap.php';

$email = trim((string)($argv[1] ?? ''));
if ($email !== '') {
    $row = q('SELECT id, email FROM admins WHERE LOWER(email) = LOWER(?)', [$email])->fetch();
    if (!$row) {
        fwrite(STDERR, "No admin found for {$email}\n");
        exit(1);
    }
    q("UPDATE admins SET mfa_enabled = 0, mfa_secret = '', mfa_provider = '', mfa_recovery_json = '[]', mfa_enabled_at = NULL WHERE id = ?", [$row['id']]);
    q('DELETE FROM mfa_trusted_devices WHERE admin_id = ?', [$row['id']]);
    echo "MFA disabled and trusted devices cleared for {$row['email']}.\n";
} else {
    q("UPDATE admins SET mfa_enabled = 0, mfa_secret = '', mfa_provider = '', mfa_recovery_json = '[]', mfa_enabled_at = NULL");
    q('DELETE FROM mfa_trusted_devices');
    echo "MFA disabled and trusted devices cleared for all admin accounts.\n";
}
