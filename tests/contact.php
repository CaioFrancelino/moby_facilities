<?php

declare(strict_types=1);

use function Moby\{contactFields, contactMail, mailConfig, privateDirectory, requestStatus, retryAfter};
use PHPMailer\PHPMailer\PHPMailer;

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/contact.php';

$checks = 0;
function check(bool $ok, string $description): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException("Falha: $description");
    }
    $checks++;
}

$request = [
    'REQUEST_METHOD' => 'POST',
    'HTTP_HOST' => 'www.example.com',
    'HTTP_ORIGIN' => 'https://www.example.com',
    'HTTP_SEC_FETCH_SITE' => 'same-origin',
    'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8',
];
check(requestStatus($request) === 200, 'formulário do próprio site');
foreach ([
    ['REQUEST_METHOD', 'GET', 405],
    ['CONTENT_LENGTH', '49153', 413],
    ['CONTENT_TYPE', 'application/json', 415],
    ['HTTP_SEC_FETCH_SITE', 'cross-site', 403],
    ['HTTP_ORIGIN', 'https://other.example.com', 403],
] as [$key, $value, $expected]) {
    check(requestStatus([$key => $value] + $request) === $expected, $key);
}

$fields = [
    'name' => ' João ', 'surname' => "D'Ávila", 'email' => 'Contato+teste@example.com',
    'about' => 'Preço & horário', 'message' => "Olá!\r\nSala <A> & B",
];
$clean = contactFields($fields);
check($clean['name'] === 'João' && $clean['message'] === "Olá!\nSala <A> & B", 'acentos e quebras de linha');
foreach (Moby\FIELD_LIMITS as $field => $limit) {
    check(contactFields(array_diff_key($fields, [$field => 1])) === null, "$field obrigatório");
    foreach ([' ', [], str_repeat('é', $limit + 1), "\xff"] as $value) {
        check(contactFields([$field => $value] + $fields) === null, "$field inválido");
    }
}
foreach (['about' => "A\r\nB", 'name' => "Ana\nMaria", 'email' => 'sem-arroba', 'website' => 'preenchido'] as $key => $value) {
    check(contactFields([$key => $value] + $fields) === null, $key);
}

umask(0077);
$dir = sys_get_temp_dir() . '/moby-test-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
try {
    $_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
    putenv('MOBY_PRIVATE_DIR=' . __DIR__);
    try {
        privateDirectory();
        check(false, 'configuração dentro da raiz pública');
    } catch (RuntimeException $error) {
        check($error->getMessage() === 'Diretório privado indisponível.', 'rejeita diretório público');
    }
    putenv('MOBY_PRIVATE_DIR=' . $dir);
    check(privateDirectory() === realpath($dir), 'diretório externo');
    $config = [
        'MAIL_HOST' => 'smtp.example.com', 'MAIL_PORT' => '587', 'MAIL_USERNAME' => 'teste',
        'MAIL_PASSWORD' => bin2hex(random_bytes(8)), 'MAIL_FROM' => 'site@example.com',
        'MAIL_FROM_NAME' => 'Moby', 'MAIL_TO' => 'equipe@example.com',
    ];
    foreach ($config as $key => $value) {
        putenv($key);
        file_put_contents($dir . '/.env', "$key=$value\n", FILE_APPEND);
    }
    $mail = contactMail($clean, mailConfig($dir));
    check($mail->SMTPSecure === PHPMailer::ENCRYPTION_STARTTLS && $mail->SMTPAuth, 'SMTP autenticado com STARTTLS');
    check($mail->preSend(), 'composição MIME local');
    check($mail->CharSet === 'utf-8' && str_contains($mail->Body, '&lt;A&gt; &amp; B'), 'HTML e UTF-8');
    check(str_contains($mail->AltBody, 'Sala <A> & B'), 'texto alternativo');
    check($mail->getToAddresses() === [['equipe@example.com', '']], 'destino fixo');
    check(array_values($mail->getReplyToAddresses())[0][0] === $clean['email'], 'resposta ao visitante');
    putenv('MAIL_PORT=465');
    check(contactMail($clean, mailConfig($dir))->SMTPSecure === PHPMailer::ENCRYPTION_SMTPS, 'TLS implícito');
    putenv('MAIL_PASSWORD=');
    try {
        mailConfig($dir);
        check(false, 'senha vazia');
    } catch (RuntimeException $error) {
        check($error->getMessage() === 'Configuração SMTP incompleta.', 'falha sem senha');
    }

    for ($i = 0; $i < Moby\PER_IP; $i++) {
        check(retryAfter($dir, '192.0.2.1', 1000) === 0, 'reserva de envio');
    }
    check(retryAfter($dir, '192.0.2.1', 1010) === Moby\WINDOW_SECONDS - 10, 'limite por endereço');
    check(retryAfter($dir, '2001:db8::1', 1010) === 0, 'outro visitante');
    check(!str_contains(file_get_contents($dir . '/contact-limits.json'), '192.0.2.1'), 'sem IP em texto puro');
    for ($i = 2; $i <= Moby\TOTAL - Moby\PER_IP; $i++) {
        check(retryAfter($dir, "192.0.2.$i", 1010) === 0, 'reserva global');
    }
    check(retryAfter($dir, '192.0.2.250', 1011) > 0, 'limite global');
    check(retryAfter($dir, '192.0.2.1', 1000 + Moby\WINDOW_SECONDS) === 0, 'expiração das reservas');
} finally {
    foreach (['.env', 'contact-limits.json'] as $name) {
        if (is_file("$dir/$name")) {
            unlink("$dir/$name");
        }
    }
    rmdir($dir);
}
echo "$checks verificações concluídas sem envio SMTP.\n";
