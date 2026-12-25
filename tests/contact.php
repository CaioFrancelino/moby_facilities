<?php

declare(strict_types=1);

use function Moby\{contactFields, contactMail, mailConfig, privateDirectory, requestStatus, reserveContact};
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
    putenv('MAIL_BCC');
    $mail = contactMail($clean, mailConfig($dir));
    check($mail->SMTPSecure === PHPMailer::ENCRYPTION_STARTTLS && $mail->SMTPAuth, 'SMTP autenticado com STARTTLS');
    check($mail->preSend(), 'composição MIME local');
    check($mail->CharSet === 'utf-8' && str_contains($mail->Body, '&lt;A&gt; &amp; B'), 'HTML e UTF-8');
    check(str_contains($mail->AltBody, 'Sala <A> & B'), 'texto alternativo');
    check($mail->getToAddresses() === [['equipe@example.com', '']], 'destino fixo');
    check(array_values($mail->getReplyToAddresses())[0][0] === $clean['email'], 'resposta ao visitante');
    $sent = [];
    Moby\deliverContact($clean, $config, true, static function ($message) use (&$sent) {
        $sent[] = $message;
        return $message->preSend();
    });
    check(count($sent) === 2 && $sent[0]->getToAddresses() === $mail->getToAddresses(), 'equipe primeiro');
    $copy = $sent[1];
    check($copy->getToAddresses() === [[$clean['email'], '']], 'confirmação individual');
    check(array_values($copy->getReplyToAddresses()) === [['equipe@example.com', 'Moby']], 'resposta à equipe');
    check(str_contains($copy->Body, 'Olá, João!') && str_contains($copy->Body, 'Obrigado'), 'agradecimento');
    check(str_contains($copy->getSentMIMEMessage(), 'Auto-Submitted: auto-replied'), 'resposta automática');
    foreach ($sent as $message) {
        $mime = $message->getSentMIMEMessage();
        check($message->From === $config['MAIL_FROM'] && !$message->getCcAddresses() && !$message->getBccAddresses(), 'remetente e isolamento');
        check(str_contains($message->Body, 'src="https://mobyfacilities.com.br/assets/img/Logos/moby_logo_horizontal.png"'), 'logo pública via HTTPS');
        check($message->getAttachments() === [] && !preg_match('/^(Content-ID|Content-Disposition):|^Content-Type: image\//mi', $mime), 'sem anexos nem imagens MIME');
        check(str_contains($message->Body, 'prefers-color-scheme: dark') && str_contains($message->Body, 'alt="Moby Facilities"'), 'modo escuro e texto alternativo');
        check(str_contains($message->Body, 'Preço &amp; horário') && str_contains($message->Body, "Olá!<br>\nSala &lt;A&gt; &amp; B"), 'escape e linhas');
        check(str_contains($message->AltBody, $clean['message']) && str_contains($mime, 'text/plain'), 'cópia em texto puro');
    }
    file_put_contents($dir . '/.env', "MAIL_BCC=privado@example.net\n", FILE_APPEND);
    $withCopy = mailConfig($dir);
    $internal = contactMail($clean, $withCopy);
    check($internal->getBccAddresses() === [['privado@example.net', '']], 'cópia oculta da equipe');
    check($internal->getToAddresses() === $mail->getToAddresses() && !$internal->getCcAddresses(), 'destinatário visível preservado');
    check($internal->getReplyToAddresses() === $mail->getReplyToAddresses(), 'resposta da cópia ao solicitante');
    check($internal->preSend() && !str_contains($internal->getSentMIMEMessage(), 'privado@example.net'), 'endereço oculto no MIME');
    $receipt = Moby\confirmationMail($clean, $withCopy);
    check(!$receipt->getBccAddresses() && !$receipt->getCcAddresses() && $receipt->getToAddresses() === $copy->getToAddresses(), 'confirmação sem cópias');
    check(!contactMail($clean, ['MAIL_BCC' => 'EQUIPE@example.com'] + $config)->getBccAddresses(), 'sem duplicar equipe');
    putenv("MAIL_BCC=teste@example.net\r\nCc: outro@example.net");
    try {
        mailConfig($dir);
        check(false, 'cópia inválida');
    } catch (RuntimeException $error) {
        check($error->getMessage() === 'Configuração de cópia inválida.', 'rejeita cabeçalhos no endereço');
    }
    putenv('MAIL_BCC');
    $attempts = 0;
    $fail = static function ($message) use (&$attempts) {
        $attempts++;
        return false;
    };
    try {
        Moby\deliverContact($clean, $config, true, $fail);
        check(false, 'erro da equipe deve interromper o envio');
    } catch (RuntimeException $error) {
        check($attempts === 1, 'não confirma se o primeiro envio falhar');
    }
    $attempts = 0;
    $mock = static function ($message) use (&$attempts) {
        return ++$attempts === 1;
    };
    Moby\deliverContact($clean, $config, false, $mock);
    check($attempts === 1, 'sem confirmação acima do limite');
    $attempts = 0;
    $log = ini_set('error_log', "$dir/test.log");
    try {
        Moby\deliverContact($clean, $config, true, $mock);
        check($attempts === 2 && str_contains(file_get_contents("$dir/test.log"), 'falha na confirmação'), 'falha da cópia registrada sem repetir o pedido');
    } finally {
        ini_set('error_log', $log);
    }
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
        $reservation = reserveContact($dir, '192.0.2.1', $clean['email'], 1000);
        check($reservation['delay'] === 0, 'reserva de envio');
        check($reservation['confirm'] === ($i < Moby\CONFIRMATIONS_PER_ADDRESS), 'limite de confirmações');
    }
    check(reserveContact($dir, '192.0.2.1', $clean['email'], 1010)['delay'] === Moby\WINDOW_SECONDS - 10, 'limite por endereço');
    $reservation = reserveContact($dir, '2001:db8::1', strtolower($clean['email']), 1010);
    check($reservation === ['delay' => 0, 'confirm' => false], 'limite da caixa mesmo com outro IP');
    check(!str_contains(file_get_contents($dir . '/contact-limits.json'), 'example.com'), 'sem e-mail em texto puro');
    check(!str_contains(file_get_contents($dir . '/contact-limits.json'), '192.0.2.1'), 'sem IP em texto puro');
    for ($i = 2; $i <= Moby\TOTAL - Moby\PER_IP; $i++) {
        check(reserveContact($dir, "192.0.2.$i", $clean['email'], 1010)['delay'] === 0, 'reserva global');
    }
    check(reserveContact($dir, '192.0.2.250', $clean['email'], 1011)['delay'] > 0, 'limite global');
    check(reserveContact($dir, '192.0.2.1', $clean['email'], 1000 + Moby\WINDOW_SECONDS)['delay'] === 0, 'expiração das reservas');
} finally {
    foreach (['.env', 'contact-limits.json', 'test.log'] as $name) {
        if (is_file("$dir/$name")) {
            unlink("$dir/$name");
        }
    }
    rmdir($dir);
}
echo "$checks verificações concluídas sem envio SMTP.\n";
