<?php
declare(strict_types=1);

// Minimal SMTP client for the contact form. Replaces mail(): the host accepted those
// messages but never delivered them, and mail() still reported success.

/**
 * Logs in to the mail server and hands over one message.
 *
 * @param array{server: string, user: string, password: string} $config server as "ssl://host:465"
 * @param string $message headers and body with CRLF line ends; no line may start with a dot
 * @throws RuntimeException if the server does not accept the message
 */
function smtp_send(array $config, string $from, string $to, string $message): void {
    $socket = @stream_socket_client($config['server'], $code, $error, 10);
    if ($socket === false) {
        throw new RuntimeException("no connection: $error");
    }
    stream_set_timeout($socket, 15);

    // Sends a command and checks the status of the reply. $step names it in errors,
    // so that neither the password nor the message ends up in a log.
    $send = function (?string $command, string $expected, string $step) use ($socket): void {
        if ($command !== null) {
            fwrite($socket, $command . "\r\n");
        }
        do {
            $line = (string) fgets($socket, 1024);
        } while (isset($line[3]) && $line[3] === '-'); // "250-" continues, "250 " ends
        if (!str_starts_with($line, $expected)) {
            throw new RuntimeException("$step: " . ($line === '' ? 'no reply' : trim($line)));
        }
    };

    try {
        $send(null, '220', 'greeting');
        $send('EHLO makumo.de', '250', 'EHLO');
        $send('AUTH LOGIN', '334', 'AUTH');
        $send(base64_encode($config['user']), '334', 'user');
        $send(base64_encode($config['password']), '235', 'login');
        $send("MAIL FROM:<$from>", '250', 'sender');
        $send("RCPT TO:<$to>", '25', 'recipient');
        $send('DATA', '354', 'DATA');
        $send(rtrim($message) . "\r\n.", '250', 'message');
        fwrite($socket, "QUIT\r\n"); // the message is accepted, the reply no longer matters
    } finally {
        fclose($socket);
    }
}
