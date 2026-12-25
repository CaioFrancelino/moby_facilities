<?php

declare(strict_types=1);

namespace Moby;

use Dotenv\Dotenv;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

require_once __DIR__ . '/email.php';

const FIELD_LIMITS = ['name' => 80, 'surname' => 100, 'email' => 254, 'about' => 150, 'message' => 3000];
const WINDOW_SECONDS = 900;
const PER_IP = 5;
const TOTAL = 100;
const CONFIRMATIONS_PER_ADDRESS = 3;

function contactFields(array $post): ?array
{
    if (($post['website'] ?? '') !== '') {
        return null;
    }

    $data = [];
    foreach (FIELD_LIMITS as $key => $max) {
        $value = $post[$key] ?? null;
        if (!is_string($value) || strlen($value) > 4 * $max || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        if ($key === 'message') {
            $value = str_replace(["\r\n", "\r"], "\n", $value);
            if (preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $value)) {
                return null;
            }
        } elseif (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $value)) {
            return null;
        }
        $value = trim($value);
        if (!preg_match('/\S/u', $value) || mb_strlen($value, 'UTF-8') > $max) {
            return null;
        }
        $data[$key] = $value;
    }

    return filter_var($data['email'], FILTER_VALIDATE_EMAIL) ? $data : null;
}

function requestStatus(array $server): int
{
    if (($server['REQUEST_METHOD'] ?? '') !== 'POST') {
        return 405;
    }
    if ((int) ($server['CONTENT_LENGTH'] ?? 0) > 49152) {
        return 413;
    }
    $type = explode(';', $server['CONTENT_TYPE'] ?? '')[0];
    if (strtolower(trim($type)) !== 'application/x-www-form-urlencoded') {
        return 415;
    }
    if (isset($server['HTTP_SEC_FETCH_SITE']) && $server['HTTP_SEC_FETCH_SITE'] !== 'same-origin') {
        return 403;
    }
    if (isset($server['HTTP_ORIGIN'])) {
        $host = strtolower($server['HTTP_HOST'] ?? '');
        $local = preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/D', $host);
        $origin = strtolower($server['HTTP_ORIGIN']);
        if ($origin !== "https://$host" && !($local && $origin === "http://$host")) {
            return 403;
        }
    }
    return 200;
}

function privateDirectory(): string
{
    $configured = getenv('MOBY_PRIVATE_DIR', true) ?: dirname(__DIR__, 2) . '/moby-private';
    $path = realpath($configured);
    $root = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__));
    if (!$path || !$root || !is_dir($path) || str_starts_with($path . '/', rtrim($root, '/') . '/')) {
        throw new RuntimeException('Diretório privado indisponível.');
    }
    return $path;
}

// Um único arquivo com no máximo TOTAL registros. A trava serializa a reserva
// de vagas antes do SMTP, inclusive quando há vários processos PHP.
function reserveContact(string $directory, string $ip, string $email, int $now): array
{
    $address = inet_pton($ip);
    if ($address === false) {
        throw new RuntimeException('Endereço indisponível.');
    }
    $file = fopen($directory . '/contact-limits.json', 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        throw new RuntimeException('Controle de envio indisponível.');
    }
    try {
        $raw = stream_get_contents($file);
        $state = $raw === '' ? [] : json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        $active = array_values(array_filter(
            $state['events'] ?? [],
            static fn(array $event): bool => $event[0] > $now - WINDOW_SECONDS
        ));
        $salt = $active ? $state['salt'] : bin2hex(random_bytes(16));
        $client = hash_hmac('sha256', $address, $salt);
        $mine = array_values(array_filter($active, static fn(array $event): bool => $event[1] === $client));
        if (count($mine) >= PER_IP || count($active) >= TOTAL) {
            $oldest = count($mine) >= PER_IP ? $mine[0] : $active[0];
            return ['delay' => max(1, $oldest[0] + WINDOW_SECONDS - $now), 'confirm' => false];
        }
        // Limitar cópias para uma caixa sem bloquear pedidos legítimos para a equipe.
        $recipient = hash_hmac('sha256', strtolower($email), $salt);
        $copies = array_filter($active, static fn(array $event): bool => ($event[2] ?? null) === $recipient);
        $confirm = count($copies) < CONFIRMATIONS_PER_ADDRESS;
        $active[] = [$now, $client, $confirm ? $recipient : null];
        $json = json_encode(['salt' => $salt, 'events' => $active], JSON_THROW_ON_ERROR);
        if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $json) !== strlen($json) || !fflush($file)) {
            throw new RuntimeException('Falha ao registrar o limite.');
        }
        return ['delay' => 0, 'confirm' => $confirm];
    } finally {
        fclose($file);
    }
}

function mailConfig(string $directory): array
{
    $file = Dotenv::createArrayBacked($directory)->safeLoad();
    $config = [];
    foreach (['MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM', 'MAIL_FROM_NAME', 'MAIL_TO'] as $key) {
        $value = getenv($key, true);
        if ($value === false) {
            $value = $file[$key] ?? '';
        }
        if (trim($value) === '' || preg_match('/[\r\n\x00]/', $value)) {
            throw new RuntimeException('Configuração SMTP incompleta.');
        }
        $config[$key] = $value;
    }
    if (!filter_var($config['MAIL_HOST'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        || !filter_var($config['MAIL_PORT'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]])
        || !filter_var($config['MAIL_FROM'], FILTER_VALIDATE_EMAIL)
        || !filter_var($config['MAIL_TO'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Configuração SMTP inválida.');
    }
    $bcc = getenv('MAIL_BCC', true);
    $bcc = $bcc === false ? ($file['MAIL_BCC'] ?? '') : $bcc;
    if ($bcc !== '') {
        if (!filter_var($bcc, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Configuração de cópia inválida.');
        }
        $config['MAIL_BCC'] = $bcc;
    }
    return $config;
}

function smtpMail(array $config): PHPMailer
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->Host = $config['MAIL_HOST'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['MAIL_USERNAME'];
    $mail->Password = $config['MAIL_PASSWORD'];
    $mail->Port = (int) $config['MAIL_PORT'];
    $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = 10;
    $mail->setFrom($config['MAIL_FROM'], $config['MAIL_FROM_NAME']);
    return $mail;
}

function contactMail(array $data, array $config): PHPMailer
{
    $mail = smtpMail($config);
    $mail->addAddress($config['MAIL_TO']);
    if (!empty($config['MAIL_BCC']) && strcasecmp($config['MAIL_BCC'], $config['MAIL_TO']) !== 0) {
        $mail->addBCC($config['MAIL_BCC']);
    }
    $mail->addReplyTo($data['email'], $data['name'] . ' ' . $data['surname']);
    $mail->Subject = 'Novo contato: ' . $data['about'];
    composeContact($mail, $data, false);
    return $mail;
}

function confirmationMail(array $data, array $config): PHPMailer
{
    $mail = smtpMail($config);
    $mail->addAddress($data['email']);
    $mail->addReplyTo($config['MAIL_TO'], $config['MAIL_FROM_NAME']);
    $mail->addCustomHeader('Auto-Submitted', 'auto-replied');
    $mail->addCustomHeader('X-Auto-Response-Suppress', 'All');
    $mail->Subject = 'Recebemos sua solicitação de orçamento | Moby Facilities';
    composeContact($mail, $data, true);
    return $mail;
}

function deliverContact(array $data, array $config, bool $confirm, callable $send): void
{
    if (!$send(contactMail($data, $config))) {
        throw new RuntimeException('Falha no envio para a equipe.');
    }
    if (!$confirm) {
        return;
    }
    // O pedido já foi aceito pelo SMTP. Uma falha na cópia não deve provocar reenvio.
    try {
        if (!$send(confirmationMail($data, $config))) {
            throw new RuntimeException();
        }
    } catch (\Throwable $error) {
        error_log('Moby: falha na confirmação (' . $error::class . ').');
    }
}
