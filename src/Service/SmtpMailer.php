<?php
declare(strict_types=1);

namespace Sowi\Service;

use Sowi\App;

/**
 * Direct STARTTLS SMTP relay client, used for this site's own sender identity.
 *
 * The Jackisa hub keeps the shared transport for every other system; this is an
 * optional per-site override. NotificationService falls back to the hub when a
 * send here fails, so a relay outage degrades instead of dropping mail.
 */
final class SmtpMailer
{
    public static function enabled(): bool
    {
        $app = App::instance();
        return (string) $app->config('mail.transport', 'smtp') !== 'hub'
            && (string) $app->config('mail.smtp.host', '') !== ''
            && (string) $app->config('mail.smtp.password', '') !== '';
    }

    /**
     * @param  array<int,string> $to
     * @return array{ok:bool,error:?string,data:array<string,mixed>}
     */
    public static function send(array $to, string $subject, string $html, ?string $replyTo = null): array
    {
        $app = App::instance();
        $host = (string) $app->config('mail.smtp.host');
        $port = (int) $app->config('mail.smtp.port', 587);
        $user = (string) $app->config('mail.smtp.username', 'apikey');
        $pass = (string) $app->config('mail.smtp.password', '');
        $fromAddress = self::clean((string) $app->config('mail.smtp.from_address', ''));
        $fromName = self::clean((string) $app->config('mail.smtp.from_name', 'SOWI Home Care'));
        $timeout = max(5, (int) $app->config('mail.smtp.timeout', 15));

        $recipients = [];
        foreach ($to as $address) {
            $address = self::clean((string) $address);
            if (filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $recipients[] = $address;
            }
        }
        if (!$recipients) {
            return self::fail('no valid recipient');
        }
        if ($fromAddress === '') {
            return self::fail('mail.smtp.from_address is not configured');
        }

        $implicitTls = in_array(strtolower((string) $app->config('mail.smtp.encryption', 'starttls')), ['tls', 'ssl'], true);
        $fp = @stream_socket_client(($implicitTls ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, $timeout);
        if (!$fp) {
            return self::fail(sprintf('connect %s:%d failed: %s (%d)', $host, $port, $errstr, $errno));
        }
        stream_set_timeout($fp, $timeout);

        try {
            self::expect($fp, [220]);
            self::expect($fp, [250], 'EHLO ' . self::heloName());
            if (!$implicitTls) {
                self::expect($fp, [220], 'STARTTLS');
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('TLS handshake failed');
                }
                self::expect($fp, [250], 'EHLO ' . self::heloName());
            }
            self::expect($fp, [334], 'AUTH LOGIN');
            self::expect($fp, [334], base64_encode($user));
            self::expect($fp, [235], base64_encode($pass));
            self::expect($fp, [250], 'MAIL FROM:<' . $fromAddress . '>');
            foreach ($recipients as $rcpt) {
                self::expect($fp, [250, 251], 'RCPT TO:<' . $rcpt . '>');
            }
            self::expect($fp, [354], 'DATA');
            $messageId = bin2hex(random_bytes(12)) . '@' . self::heloName();
            $final = self::expect($fp, [250], self::message($fromAddress, $fromName, $recipients, $subject, $html, $replyTo, $messageId));
            @fwrite($fp, "QUIT\r\n");
        } catch (\Throwable $e) {
            @fclose($fp);
            return self::fail($e->getMessage());
        }
        @fclose($fp);

        // Prefer the relay's queue id; fall back to our Message-ID so a send can
        // always be traced in the relay's logs.
        $id = preg_match('/queued as\s+(\S+)/i', $final, $m) ? $m[1] : $messageId;
        return ['ok' => true, 'error' => null, 'data' => ['provider_id' => $id, 'transport' => 'smtp']];
    }

    /** @param array<int,int> $codes */
    private static function expect($fp, array $codes, ?string $command = null): string
    {
        if ($command !== null) {
            if (@fwrite($fp, $command . "\r\n") === false) {
                throw new \RuntimeException('write failed');
            }
        }
        $response = '';
        while (($line = fgets($fp, 2048)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ($response === '') {
            throw new \RuntimeException('no response from relay' . ($command ? ' to ' . strtok($command, ' ') : ''));
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException(trim(substr($response, 0, 200)));
        }
        return $response;
    }

    /** @param array<int,string> $recipients */
    private static function message(string $from, string $fromName, array $recipients, string $subject, string $html, ?string $replyTo, string $messageId): string
    {
        $subject = self::clean($subject);
        if (preg_match('/[^\x20-\x7E]/', $subject)) {
            $subject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
        }
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeName($fromName) . ' <' . $from . '>',
            'To: ' . implode(', ', $recipients),
            'Subject: ' . $subject,
            'Reply-To: ' . self::clean($replyTo ?: $from),
            'Message-ID: <' . $messageId . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: SOWIHomeCare',
        ];
        $body = chunk_split(base64_encode($html), 76, "\r\n");
        return implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.";
    }

    private static function encodeName(string $name): string
    {
        if (preg_match('/[^\x20-\x7E]/', $name)) {
            return mb_encode_mimeheader($name, 'UTF-8', 'B');
        }
        return '"' . str_replace('"', '', $name) . '"';
    }

    private static function heloName(): string
    {
        $base = (string) App::instance()->config('app.base_url', 'localhost');
        $host = (string) (parse_url($base, PHP_URL_HOST) ?: 'localhost');
        return $host !== '' ? $host : 'localhost';
    }

    private static function clean(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    /** @return array{ok:bool,error:?string,data:array<string,mixed>} */
    private static function fail(string $error): array
    {
        App::instance()->log('error', 'smtp send failed', ['error' => $error]);
        return ['ok' => false, 'error' => $error, 'data' => ['transport' => 'smtp']];
    }
}
