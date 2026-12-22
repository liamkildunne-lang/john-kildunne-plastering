<?php
declare(strict_types=1);

/**
 * Zero-dependency SMTP mailer (SSL 465 or STARTTLS 587, AUTH LOGIN).
 * Settings saved in Admin -> Settings -> Email override app/config.php.
 * If SMTP password isn't configured yet, emails are safely written to data/mail.log.
 */
function mail_config(): array
{
    $base = cfg('mail', []);
    $host = trim(get_setting('smtp_host', ''));
    $port = (int)get_setting('smtp_port', (string)($base['smtp_port'] ?? 465));
    $secure = get_setting('smtp_secure', (string)($base['smtp_secure'] ?? 'ssl'));
    $user = trim(get_setting('smtp_user', ''));
    $pass = get_setting('smtp_pass', '');
    $fromName = trim(get_setting('smtp_from_name', (string)($base['from_name'] ?? 'John Kildunne Plastering')));
    $bizEmail = trim(get_setting('email', (string)($base['from_email'] ?? 'Johnkildunne@gmail.com')));

    return [
        'from_email'  => $user !== '' ? $user : ($base['from_email'] ?? $bizEmail),
        'from_name'   => $fromName !== '' ? $fromName : 'John Kildunne Plastering',
        'reply_to'    => $bizEmail !== '' ? $bizEmail : ($base['reply_to'] ?? ''),
        'smtp_host'   => $host !== '' ? $host : ($base['smtp_host'] ?? 'smtp.gmail.com'),
        'smtp_port'   => $port > 0 ? $port : 465,
        'smtp_secure' => in_array($secure, ['ssl', 'tls'], true) ? $secure : 'ssl',
        'smtp_user'   => $user !== '' ? $user : ($base['smtp_user'] ?? ''),
        'smtp_pass'   => $pass !== '' ? $pass : ($base['smtp_pass'] ?? ''),
        'log_only'    => !empty($base['log_only']),
    ];
}

function send_mail(string $to, string $subject, string $text, string $html, ?string $replyTo = null, ?string $cc = null): array
{
    $m = mail_config();
    $logFile = dirname((string)cfg('db_path', APP_ROOT . '/data/plastering.sqlite')) . '/mail.log';
    $log = function (string $line) use ($logFile): void {
        @file_put_contents($logFile, '[' . date('c') . "] $line\n", FILE_APPEND);
    };

    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $log("SKIPPED invalid recipient='$to' subject=$subject");
        return ['ok' => false, 'mode' => 'error', 'message' => 'Invalid recipient email address.'];
    }

    $cleanHeader = fn(string $v): string => str_replace(["\r", "\n"], '', $v);
    $boundary = 'jkp_' . bin2hex(random_bytes(12));
    $fromName = mb_encode_mimeheader($m['from_name'], 'UTF-8', 'Q');
    $reply = $replyTo ?: $m['reply_to'];

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $fromName . ' <' . $cleanHeader($m['from_email']) . '>',
        'To: <' . $cleanHeader($to) . '>',
    ];
    if ($cc && filter_var($cc, FILTER_VALIDATE_EMAIL) && strcasecmp($cc, $to) !== 0) {
        $headers[] = 'Cc: <' . $cleanHeader($cc) . '>';
    }
    if ($reply && filter_var($reply, FILTER_VALIDATE_EMAIL) && strcasecmp($reply, $to) !== 0) {
        $headers[] = 'Reply-To: <' . $cleanHeader($reply) . '>';
    }
    $domain = substr((string)strrchr($m['from_email'], '@'), 1) ?: 'johnkildunneplastering.co.uk';
    $headers[] = 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'Q');
    $headers[] = 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>';
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

    $body = "--$boundary\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--$boundary\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$boundary--\r\n";

    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;

    if ($m['log_only'] || trim($m['smtp_pass']) === '' || $m['smtp_pass'] === 'CHANGE-ME') {
        $log("LOG_ONLY to=$to" . ($cc ? " cc=$cc" : '') . " subject=$subject\n$text\n---");
        return [
            'ok' => true,
            'mode' => 'logged',
            'message' => 'Saved to mail log (connect SMTP in Settings → Email to send live emails).',
        ];
    }

    $rcpts = [$to];
    if ($cc && filter_var($cc, FILTER_VALIDATE_EMAIL) && strcasecmp($cc, $to) !== 0) {
        $rcpts[] = $cc;
    }

    try {
        smtp_send($m, $rcpts, $message);
        $log("SENT to=$to" . ($cc ? " cc=$cc" : '') . " subject=$subject");
        return ['ok' => true, 'mode' => 'sent', 'message' => 'Email sent successfully.'];
    } catch (Throwable $e) {
        $log("FAILED to=$to subject=$subject: " . $e->getMessage());
        return ['ok' => false, 'mode' => 'error', 'message' => $e->getMessage()];
    }
}

function smtp_send(array $m, array $rcpts, string $message): void
{
    $host = $m['smtp_host'];
    $port = (int)$m['smtp_port'];
    $secure = $m['smtp_secure'] ?? 'ssl';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port";
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("Connect $remote failed: $errstr ($errno)");
    stream_set_timeout($fp, 20);

    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (?string $c, array $ok) use ($fp, $read): string {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $read();
        $code = (int)substr($r, 0, 3);
        if (!in_array($code, $ok, true)) {
            $shown = ($c && str_starts_with($c, 'AUTH')) ? 'AUTH' : $c;
            throw new RuntimeException("SMTP '$shown' got: " . trim($r));
        }
        return $r;
    };

    $me = parse_url(base_url(), PHP_URL_HOST) ?: 'localhost';
    $cmd(null, [220]);
    $cmd("EHLO $me", [250]);
    if ($secure === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
            throw new RuntimeException('STARTTLS handshake failed');
        }
        $cmd("EHLO $me", [250]);
    }
    $cmd('AUTH LOGIN', [334]);
    try {
        $cmd(base64_encode($m['smtp_user']), [334]);
        $cmd(base64_encode($m['smtp_pass']), [235]);
    } catch (RuntimeException $e) {
        throw new RuntimeException('SMTP authentication failed — check email & App Password.');
    }
    $cmd("MAIL FROM:<{$m['from_email']}>", [250]);
    foreach ($rcpts as $r) {
        $cmd("RCPT TO:<$r>", [250, 251]);
    }
    $cmd('DATA', [354]);
    $data = preg_replace('/^\./m', '..', $message);
    $cmd($data . "\r\n.", [250]);
    $cmd('QUIT', [221]);
    fclose($fp);
}
